# Storia degli sviluppi

Questo file racconta come è cresciuto il programma. Ogni versione rilasciata è un commit con il tag `vNN`: con `git show vNN` si vedono le modifiche esatte.

> Le versioni da v1 a v77 sono state ricostruite dai pacchetti di aggiornamento conservati. Mancano v3 e v30–v41 come pacchetti singoli: il loro contenuto è compreso nel pacchetto completo (tag `v41-completo`). Per le versioni prima della v64 la descrizione dettagliata non è stata conservata: valgono la tabella qui sotto e la storia dello schema del database.

## Versioni recenti in dettaglio

### v371 — 12/12/2026 — Documenti a pagine, anag_dati leggero

- lib/docpagine.php (nuovo): `docp_pagina` (filtri q, cat, sub, ori, scad, og; ordinamento; pagine da 200; tutti = 1 per l'esportazione; conteggi, opzioni dei filtri ed etichette solo degli oggetti presenti); `AN_ART_SOLO_SCHEDA`.
- api.php: rotte `documenti_pagina`, `documenti_oggetti`; `anag_dati` con `parte=fornitori` (senza articoli) e `art=<id>` (scheda completa), elenco degli articoli senza i campi della scheda.
- assets/app.js: gestione documentale a pagine (`dcCarica`, `dcParam`, `dcEtichette`, `dcOggettiTutti`); `arScheda`/`arApri`; `anagCarica(parte)`.

### v370 — 12/12/2026 — fornitori_tipi, archivio, liste dei tipi di documento (schema 227)

- lib/riorganizza.php: `rev_370` (tabella `fornitori_tipi` con PK composta e chiavi esterne, copia dalla lista, DROP fornitori.tipi solo se tutti i valori sono validi); `rev_370_archivio` (arc_cartelle.padre_id NULL per la radice, colonna generata `padre_k` per l'unicità del nome, chiave esterna autoreferenziale).
- api.php (salvataggio e dati dei fornitori, ricerca per tipo), lib/ia_pernotti.php, aggiorna.php (fornitori_crea), lib/integrita.php (usi dei tipi, controllo dei codici in md_tipi con `INT_MD_PREDISPOSTI`), lib/archivio.php (`padre_id <=> ?`).

### v369 — 12/12/2026 — Campi obsoleti, immatricolazione, orfani (schema 226)

- lib/riorganizza.php: `rev_369` (DROP COLUMN solo se vuota: gas_movimenti.ore_motore, str_accordi_quadro.baw_mezzi, str_attuativi.baw_mezzi, mezzi.anno_acquisto; doc_categorie.tipo_vecchio_id; mezzi.immatricolazione VARCHAR → DATE con conversione e testo non convertibile nelle note; CHECK ck_mezzi_imm su anno_imm = YEAR(immatricolazione)).
- lib/squadre.php e api.php: campo immatricolazione di tipo data; anno_imm ricavato dalla data al salvataggio e all'importazione; tolto anno_acquisto dai campi.
- lib/integrita.php: `INT_ALLEGATI_RIF`, `INT_CONTATTI_RIF`; controlli degli orfani di allegati, contatti e costi e dei tipi di allegato senza regola.

### v368 — 12/12/2026 — Revisione: indici doppi e codice morto (schema 225)

- lib/riorganizza.php: `rev_368` toglie 8 indici prefisso di un altro indice della stessa tabella (solo se quello che li copre esiste).
- Tolte le funzioni mai chiamate: anag_div_ids, sg_proietta, om_confronta_righe, man_admin, al_alloggi_oggi, ore_valore_cella, fp_prezzo, as_radice, age_elemento, apl_attivo, flusso_doc_ruolo, descrizione_giust, tb_dipendente, cp_evento, cp_ambito_unico; in app.js fiDomScrivi, mzNome, pgObPill.

### v367 — 12/12/2026 — Articoli simili e sostituzioni (schema 224)

- lib/artsimili.php (nuovo): `as_367` (tabelle `art_sostituzioni` con unicità della sostituzione attiva per articolo tramite colonna generata, `art_sostituzioni_righe`, `art_simili_esclusi`); `AS_REGOLE` per ogni colonna con chiave esterna verso `articoli` (letta da information_schema); `as_simili` (firma: parole, numeri, codici, caratteristiche distintive; gruppi a stella senza catene); `as_sostituisci` (simulazione in transazione annullata, savepoint per i conflitti di unicità, movimenti `art_sost`); `as_annulla` (ripristino verificato riga per riga); `as_mappa`, `as_espandi`, `as_proposta_rimappa`; `as_registro`; rotte `as_*`.
- Lettura sull'articolo tenuto: `fp_noti`, `fp_ultimi`, `fp_storico`, `fp_ricostruito`, prezzi e acquisti in `anag_dati`; `mag_movimenti` porta la merce sull'articolo tenuto; `md_proposta` propone l'articolo tenuto; `prji_articoli` non rimette in uso; `art_salva` non rimette in uso.
- lib/integrita.php: tabelle collegate senza regola, articoli sostituiti in uso, giacenza su articoli sostituiti.
- assets/app.js: riquadro «Articoli simili» (identificatori `sim*`: `as*` era già dell'assistenza remota); «In uso» negli articoli.

### v366 — 12/12/2026 — Note di Project (schema 223)

- lib/artweb.php: `aw_366` (migrazione: `aw_note_project` copia `magart.NOTE` da `prj_rec` in `articoli.note` dove è vuoto, poi riclassificazione delle classi automatiche); `aw_note_ripetute`; `aw_classe_auto` divisa in `aw_classe_testo` (descrizione, poi nota se non ripetuta); esclusioni di norme, profilati, cespiti e certificati; `aw_cerca` con la nota nel prompt e i suoi codici; `aw_dati.noteRipetute`; anteprima con la nota.
- lib/prjimporta.php: nota di Project negli articoli nuovi e in quelli con la nota vuota.
- assets/app.js: nota sotto la descrizione nell'anteprima; elenco delle note ripetute.

### v365 — 12/12/2026 — Anteprima della ricerca in rete

- lib/artweb.php: rotta `aw_anteprima` (classifica e restituisce `aw_prossimi`); `aw_cerca` accetta `articoloId` e salta gli articoli già cercati o segnati generici a mano; `aw_prossimi('codice')` esclude i generici manuali e arriva a 2000.
- assets/app.js: «Mostra gli articoli», elenco con «Togli», «Avvia la ricerca su questi N».

### v364 — 12/12/2026 — Classe degli articoli, proposte, schede sul fornitore (schema 222)

- lib/artweb.php: `aw_364` (tabelle `art_web_classe`, `art_web_proposte`; ENUM `allegati.tipo` + `artf_tecnica`, `artf_sicurezza`, `aw_doc`); `aw_marche` (impostazione `aw_marche_<az>`); `aw_classe_auto` e `aw_classifica`; `aw_prossimi('mov')` solo identificabili; prompt e verifiche di schede e codici fornitore; `aw_allegato_pdf`, `aw_proposta_applica`.
- api.php: rotte `aw_classe`, `aw_marche`, `aw_proposta`, documento `aw_doc`; `art_salva` aggiorna `articoli_fornitori` mantenendo gli id e rifiuta di togliere righe con schede; permessi degli allegati `artf_*`; cancellazione dell'articolo con le schede dei fornitori.
- lib/core.php: `ACQ_ALLEGATI` e `STR_ALLEGATI`; schema 222. lib/riorganizza.php: migrazione e mappa azienda dei nuovi tipi. lib/ricevimento.php: scheda di sicurezza anche dal fornitore. lib/integrita.php: usi dell'articolo.
- assets/app.js: proposte, classe a mano, marche, schede per fornitore nell'editor dell'articolo.

### v363 — 12/12/2026 — Ricerca in rete sui più movimentati

- lib/artweb.php:
  - `aw_movimentati` (righe dell'anno di `forn_prezzi_project` e `md_righe`, articoli con `movimenta` e `inventario`, esclusi i tipi SER e ALT);
  - `aw_prossimi` con il gruppo;
  - `aw_cerca` anche senza codice (al massimo «probabile»).
- assets/app.js: scelta del gruppo ed elenco dei 100.

### v362 — 12/12/2026 — Ricerca in rete degli articoli (schema 221)

- lib/artweb.php (nuovo):
  - `aw_362` (tabella `art_web`: esito con CHECK, marca, codice, pagina, foto, controlli, motivo, chiamata IA, costo, indizio);
  - `aw_codici`, `aw_prossimi`, `aw_scarica` (solo indirizzi pubblici, limite di dimensione), `aw_foto_pagina` (og:image o foto citata nella pagina);
  - `aw_cerca` (IA con la ricerca web, controlli del programma; indizio validato con `ind_valida` se certo, altrimenti da validare);
  - rotte `aw_dati` e `aw_cerca`.
- lib/ia.php: punto `art_web`. assets/app.js: riquadro `awApri` e `awRender` nella pagina degli indizi.

### v361 — 12/12/2026 — Portali: disponibilità nelle RdA, giro, foto, abbinamenti certi (schema 220)

- lib/portali.php:
  - `por_361` (`forn_portale_prezzi.foto_url`);
  - `por_righe_info` (codice del portale delle righe: abbinamento o nota della ricerca);
  - `por_giro` (cron: articoli abbinati più vecchi della cache, parametro `por_giro_codici`, contesto `APP_CTX`);
  - `por_url_pubblico` (solo http e https verso indirizzi pubblici: niente reti private o riservate) e `por_foto_articoli` (foto come indizio validato dell'articolo, fonte «articolo», codice e fornitore, al massimo 5 MB, solo JPEG, PNG o WEBP);
  - `por_abbina_certi` (catalogo in memoria; con `tutti` aggiunge il collegamento al fornitore);
  - `por_prezzi` con `$forza`; rotta `por_rda`.
- api.php: `portale` nelle righe di `rda_dettaglio`. aggiorna.php: azione `por_abbina_certi` (prima l'elenco, poi l'applicazione). lib/cron.php: `portali`. assets/app.js: riga e pulsante nella RdA.
- In produzione: abbinamenti applicati (25); integrità 110.

### v360 — 12/12/2026 — Correzione della pagina dei portali

- assets/app.js: `porSalvaBox`, chiamato anche da «Prova il collegamento» prima di `por_prova`. Nessuna modifica al database.

### v359 — 12/12/2026 — Portali dei fornitori (schema 219)

- lib/portali.php (nuovo):
  - `por_359`:
    - tabelle `forn_portali` (CHECK su tipo, JSON e limiti; password cifrata con `posta_cifra`), `forn_catalogo` (unico per portale e codice), `forn_portale_prezzi` (cache), `forn_prezzi_portale` (storico per articolo, fornitore e giorno), `forn_portali_chiamate`;
    - portale Maurelli spento per le aziende con il fornitore;
    - voce di menu `acqportali`.
  - Classe `PorSessione` (curl con i cookie in memoria, login Basic su `access/login`, `access/profile`, `config/loadtab`, `material/supplyCatalog-csv`, `material/availability`; limite al minuto; registro).
  - Funzioni `por_carica_csv` (Windows-1252 → UTF-8, date gg/mm/aa, sostituzione per marca), `por_prezzi`, `por_proposte`.
  - Rotte `por_*`, con i permessi sulle anagrafiche d'acquisto (`acq_funzione`) e sulle RdA per la ricerca.
- lib/fornprezzi.php: fonte `POR` nella vista `v_forn_prezzi`. lib/integrita.php: 2 controlli. assets/app.js: pagina `porApri`, ricerca `porCercaDlg` nella RdA (🏷️). index.html: pagina e voci di menu (Strade e Facility).
- Provato in locale:
  - CSV di prova con l'intestazione vera (3 righe, 1 senza prezzo);
  - ricerca, proposta di abbinamento dal codice del costruttore, abbinamento e doppio abbinamento rifiutato;
  - collegamento spento rifiutato;
  - password cifrata nel database e mai restituita.
- Il collegamento vero si prova in produzione: da qui l'indirizzo del portale non è raggiungibile.

### v358 — 12/12/2026 — Mezzi in manutenzione e solleciti (schema 218)

- lib/officina.php `off_358`:
  - tabelle `off_solleciti` (passo con CHECK, livello 1–3, giorni, canale, attivo), `off_sollecito_ruoli`, `off_solleciti_invii` (unico per ordine, passo, livello e riferimento);
  - valori di partenza `OFF_SOLL_BASE`;
  - voce di menu `strmanut`.
- Funzioni in lib/officina.php:
  - `off_soll_cfg`, `off_distanza`, `off_gg`;
  - `off_manutenzione` (posizione da `rec_mezzi`, luogo atteso, esito, passi in attesa: ritiro dalla data prevista, RdA dagli eventi, ordine dalla RdA autorizzata senza OF; livello dovuto);
  - `off_solleciti` (giro giornaliero con l'azienda nel contesto `APP_CTX` per il cron, notifiche `#strmanut`, email se il canale è email).
- Rotte `off_manut` (GET) e `off_soll_salva`; un solo ordine aperto per mezzo in `off_odl_salva`.
- lib/cron.php: `officina`. lib/parametri.php: `off_prova_km` (5), `off_gps_ore` (24). lib/integrita.php: solleciti a un ruolo che non esiste, mezzi con più ordini aperti.
- assets/app.js: `mnApri`, `mnRender`, `mnMappa` (Leaflet già in uso). index.html: pagina e voce di menu.
- Provato in locale:
  - officina interna coerente (posizione del localizzatore a 30 m);
  - mezzo con la posizione vecchia, mezzo senza localizzatore;
  - preavviso del ritiro (livello 1), ritardo di 11 giorni (livello 2), autorizzazione ferma da 5 giorni (livello 2);
  - giro dei solleciti da riga di comando: 15 avvisi, al secondo giro 0;
  - mappa e configurazione salvate.

### v357 — 12/12/2026 — Consegna, ritiro e collaudo dell'officina esterna, app 1.37.0 (schema 217)

- lib/officina.php `off_357`:
  - tabelle `off_controlli` (foto | dotazione, obbligatoria, ordine, attiva), `off_passaggi` (estensione del genere `passaggio_off`, codice CRM, con le CHECK su tipo, esito, autista e carburante), `off_pass_dotazioni`, `off_pass_foto` (allegato → voce);
  - `allegati.tipo` + `off_pass`, `off_firma`;
  - `ck_offl_fonte` + `collaudo`;
  - voci di partenza;
  - permesso `app_off_consegne`.
- Funzioni nuove in lib/officina.php:
  - `off_controlli`, `off_passaggi_validi`, `off_in_garanzia`;
  - `off_pass_scrivi` (regole di sequenza, foto obbligatorie, dotazioni, firma, lettura con l'ora vera, posizione del telefono, posizione del mezzo da `rec_mezzi`);
  - `off_pass_annulla` (anche la lettura), `off_pass_elenco`;
  - `off_ricambi_esterna`, `off_ricambi_esterna_consegna` (RO dal magazzino della sede al mezzo, `rda_id` e `origine_riga_id` verso la RdA);
  - `off_app_pass` (uuid in `app_invii`, tipo `off_pass`).
- Modifiche in lib/officina.php:
  - `off_lettura_doc` con l'istante;
  - fase da `passaggi`;
  - chiusura e annullamento con i controlli;
  - anagrafica `controllo`;
  - `off_app_dati` con le consegne e le voci.
- lib/riorganizza.php genere `passaggio_off`. api.php:
  - rotte `off_pass_salva`, `off_pass_annulla`, `off_ricambi_esterna`;
  - permessi degli allegati `off_pass` e `off_firma` (sola lettura con `str_officina`);
  - niente LP per le RdA dell'officina esterna.
- lib/app.php `app_off_pass` (POST), `app_off_dati` anche con la sola funzione consegne. lib/core.php: funzione `app_off_consegne`, `STR_ALLEGATI`. lib/parametri.php: `off_collaudo_obbligatorio`. lib/integrita.php: 5 controlli e gli usi di `off_controlli`. lib/vincoli.php, lib/funzdiv.php.
- assets/app.js: `odlPassHtml`, `odlPassForm`, `odlPassInvia`, ricambi all'officina, voci nella pagina del tempario. app/app.js 1.37.0: `ocVista`, `ocForm`, coda `offpass`; app.css; sw.js igsa-app-30.
- Provato in locale:
  - carico di 10 ricambi, RdA verificata senza LP, OF, RO dei 2 ricambi (giacenza 8, righe evase);
  - consegna senza foto rifiutata, ritiro prima della consegna rifiutato, km più bassi rifiutati;
  - chiusura bloccata senza ritiro e senza collaudo;
  - collaudo non superato, annullamenti in ordine, collaudo superato, chiusura;
  - consegna dall'app (5 foto con la voce, firma, 4 dotazioni, posizione, lettura).
- Integrità invariata (110).

### v356 — 12/12/2026 — Officina esterna con la RdA collegata all'ordine di lavoro (schema 216)

- lib/officina.php:
  - `off_356`:
    - `rda.odl_id` (FK `off_odl`);
    - tabella `off_rda_righe (riga_id → md_righe ON DELETE CASCADE, lavorazione_id → off_lavorazioni)`;
    - `rda_offerte.ore` (CHECK > 0);
    - vista `v_rda` rifatta;
    - flusso `officina_esterna` proposto per le divisioni stradali;
    - permesso `rda` M al capo officina.
  - `FLUSSO_OFFICINA_ESTERNA_BASE`, `off_flusso_esterna_proposta`.
  - Funzioni della RdA esterna: `off_rda_flusso_tipo`, `off_rda_lavorazioni`, `off_tempario_rif` (standard, ore interne n/media/min/max, preventivi esterni autorizzati escluso il documento stesso, riferimento), `off_scost`, `off_rda_scostamenti`.
  - `off_odl_rda` (crea o riallinea in bozza la RdA dalle lavorazioni previste, tenendo i ricambi), `off_odl_acquisti`, `off_of_controlla`.
  - Fase dell'ordine (`off_odl_fase`) da RdA e OF; endpoint `off_odl_rda`; blocchi su annullamento, chiusura e cambio officina.
- api.php:
  - `rda_flusso($div, $tipo)`, con il tipo dalla RdA in tutte le chiamate (dettaglio, azioni, salvataggio, messaggi, elenco);
  - `inserisci`: le lavorazioni hanno `qta_disp = 0`, e la verifica si salta senza ricambi;
  - `verifica`: le lavorazioni sono forzate a 0;
  - `invia_autorizzazione`: servono le ore dell'offerta scelta, e gli scostamenti vanno nella nota;
  - `rda_offerte_salva`: ore solo sulle righe di lavorazione;
  - dettaglio con `officina`, `lavorazioneId`, `tempario`, `oreScelta`;
  - `rda_salva_dati` passa l'id delle righe (righe stabili);
  - corretto `$u` sovrascritto in `rda_dettaglio` (v256);
  - `acc_flusso` con la proposta `officina_esterna`.
- lib/motore_doc.php:
  - `md_proposta`: l'OF da una RdA d'officina ha destinazione `mezzo` (il mezzo dell'ordine), non riservata;
  - `md_conferma` chiama `off_of_controlla`.
- lib/integrita.php: 5 controlli «Officina», più `off_lavorazioni` referenziata da `off_rda_righe`. lib/parametri.php: `off_preventivo_soglia` (20). lib/docaz.php: etichetta del flusso.
- assets/app.js:
  - `odlEsternaHtml` (preventivi e ordini nella scheda);
  - fasi nuove;
  - link RdA ↔ ordine di lavoro;
  - `rdaTempHtml` e `rdaOreHtml` (ore per officina nel confronto delle offerte).
- index.html: flusso «Officina esterna» in Flussi autorizzativi.
- Provato in locale, dall'ordine di lavoro all'OF confermato:
  - RdA con 2 lavorazioni e 1 ricambio, riallineata in bozza;
  - verifica del solo ricambio, offerte di 2 officine con le ore;
  - autorizzazione con lo scostamento +100% nella nota;
  - OF sul mezzo;
  - OF a un'altra officina rifiutato, poi accettato dopo il cambio dell'officina nell'ordine;
  - annullamento bloccato;
  - inserimento delle ore dalla pagina.
- Integrità invariata (110).

### v355 — 12/12/2026 — Officina nell'app 1.36.0, pagina del tempario (schema 215)

- lib/officina.php: `off_int_scrivi` (logica dell'intervento unica per gestionale e app, transazione solo se non già aperta), `off_355` (permessi `app_officina`, meccanico «solo app», voce di menu `strtempario`), `off_app_utente` (sede del dipendente), `off_app_dati`, `off_app_int` (uuid in `app_invii` tipo «prestazione», così `app_foto` lega le foto all'intervento).
- lib/app.php: `app_off_dati`, `app_off_int` (POST). lib/core.php: funzione `app_officina`, permessi proposti. lib/funzdiv.php. api.php: file e foto degli interventi con il permesso `str_officina`.
- app/app.js 1.36.0: `offVista`, `offOdl`, `offInt`, coda «intervento» inviata prima delle foto; app/sw.js cache igsa-app-29. assets/app.js: `tmpApri` (pagina tempario), foto nella scheda dell'intervento.
- Provato in locale: login dall'app come meccanico, elenco della sede, intervento con ore, lavorazione a budget, ricambio, km e foto (ore in rilevazione sul cantiere dell'officina, documento RO, giacenza scesa, foto nell'intervento, lettura «intervento»).

### v354 — 12/12/2026 — Ricambi, budget ore, giacenze mai negative (schema 214)

- lib/presenze.php `mag_controlla_negativi` (chiamata da `mag_movimenti` prima di scrivere: variazione per luogo e articolo tra movimenti vecchi e nuovi del documento, solo articoli `movimenta = 1`, solo dove scende); lib/motore_doc.php: `md_conferma` e `md_annulla` in transazione se non c'è già, causale `USO_OFF` e tipo `RO`; lib/parametri.php `mag_no_negativo`, `off_budget_soglia`, `off_tempario_min`.
- lib/officina.php `off_354` (tabelle, tipo e causale per le aziende esistenti, motivi di partenza), `off_ore_proposte`, `off_budget` (consumo calcolato dagli interventi), `off_ricambi_documento`; `off_int_salva` con i ricambi e le ore obbligatorie con il budget, `off_int_elimina` annulla il documento RO, `off_odl_salva` con il budget, `off_odl_stato` «pronto» con i motivi, `off_ricambi`, motivi in `off_anag`.
- lib/integrita.php «Giacenze sotto zero». assets/app.js: budget nel modulo e nella scheda dell'ordine, motivi al passaggio a «pronto», ricambi nell'intervento con la ricerca, motivi nella pagina Officina.
- Provato in locale: budget senza ore, ore delle lavorazioni obbligatorie, giacenza insufficiente (nulla scritto), intervento con ricambi (documento RO evaso, movimento dal magazzino a consumo), modifica delle quantità, «pronto» senza e con motivo, eliminazione (ricambi tornati, RO annullato), elenco con ore e budget, interfaccia.

### v353 — 12/12/2026 — Ordini di lavoro e interventi d'officina (schema 213)

- lib/riorganizza.php: generi `odl_officina` (ODO, `off_odl`) e `intervento` (INT, `str_prestazioni` genere officina, senza estensione stradale).
- lib/officina.php `off_353`: tabelle, cause e lavorazioni di partenza (`OFF_CAUSE_BASE`, `OFF_LAVORAZIONI_BASE`), cantieri delle officine con `cant_scrivi` e centri di costo (`OFF_CENTRI_SEDI`), voce di menu `strodl`. API `off_api2`: `off_odl_dati`, `off_odl_elenco`, `off_odl`, `off_odl_salva` (storico del ritiro, anomalie, lettura di accettazione), `off_odl_stato` (passaggi ammessi, eventi, anomalie risolte alla chiusura), `off_int`, `off_int_salva` (righe del personale → `ore_prestazione_scrivi`, lavorazioni, lettura, controllo di versione), `off_int_elimina`, `off_anomalie`, `off_anag`, `off_anag_salva`. `off_lettura_doc`, `off_area_ok`, `off_odl_fase` (fase calcolata). `off_officina_salva`: cantiere (stessa posizione dell'officina) e centro di costo.
- api.php: elenco e spostamento delle prestazioni solo `genere = 'strada'`; `str_prestazione_visibile` rifiuta gli interventi.
- lib/integrita.php: 6 controlli «Officina» (sede dell'ordine, intervento senza ordine, cantiere dell'intervento, anomalie di un altro mezzo, officina senza cantiere, posizione del cantiere).
- assets/app.js, index.html: pagina `strodl` (`odlApri`, elenco, scheda, modulo dell'ordine, modulo dell'intervento), cause e lavorazioni nella pagina Officina (`offAnagCarica`).
- Provato in locale: ordine con anomalia e lettura, spostamento del ritiro senza e con motivo, intervento con ore non coerenti, km più bassi, intervento valido (ore in rilevazione sul cantiere dell'officina), modifica con versione, prestazione stradale sull'intervento rifiutata, passaggi di stato non ammessi, chiusura (anomalia risolta), riapertura con motivo, eliminazione dell'intervento, cause e lavorazioni, controlli di integrità; interfaccia completa.

### v352 — 12/12/2026 — Prestazione comune a stradale e officina (schema 212)

- lib/prestazioni.php `pr_352`: colonne stradali spostate da `str_prestazioni` a `str_prest_strade` con la definizione presa da SHOW CREATE TABLE, chiavi esterne (stessa regola) e CHECK ricreati, copia con controllo dei conteggi e di ogni colonna (`<=>`), poi DROP; `str_prestazioni.genere` con CHECK; `pr_strada()`.
- lib/riorganizza.php: `DOC_GENERI['prestazione']['est']`, `gen_scrivi` divide i campi tra prestazione ed estensione (`gen_colonne_est`, `gen_est_scrivi`, riga creata con il documento), `riorg_vista_genere` con LEFT JOIN dell'estensione.
- api.php: autostrada, progressive, SIV e meteo scritti con `pr_strada`.
- lib/integrita.php: «Prestazioni d'officina con dati stradali», «Prestazioni stradali senza i dati stradali».
- Provato in locale: vista identica prima e dopo (tutte le colonne, tutte le righe), creazione, modifica con controllo di versione, SIV, autostrada e progressive, furgone, meteo (errore di rete registrato), ore nel registro, elenco, eliminazione (estensione tolta con la prestazione).

### v351 — 12/12/2026 — Titolo di possesso in un solo posto (schema 211)

- lib/officina.php `off_351`: `conv_proprieta` (testo, titolo letto dal testo con `OFF_TESTO_TITOLO`, titolo di Project al momento, congruenza, REN, revisione, manutenzioni, note), aggiornamento dei mezzi, `manutenzioni_utilizzatore` sui titoli dai testi, DROP di `mezzi.proprieta`; `conv_gas_titolo` e DROP di `mezzi_gasolio.titolo_possesso`; DROP di `off_mezzi.garanzia_fino` se vuota. `off_frase`, `OFF_SQL_TITOLO`. `off_mezzo`: garanzia dalla scadenza dei documenti di tipo `garanzia`; `off_titolo_salva` con `manutenzioni`.
- lib/squadre.php: campi `ren_noleggi`, `revisione_sospesa`, `revisione_sospesa_motivo` (tipo `c`: sì/no), tolto `proprieta`. api.php `str_risorsa_salva`: motivo obbligatorio con la sospensione. `gas_dati`, `gas_mezzo_salva`, lib/gasolio.php `gas_accise`: titolo da Project. lib/mezzidoc.php e `str_mz_dati`/`str_mz`: `proprieta` = titolo di Project, `revisioneSospesa`. `str_eventi_scadenze_mz` e lib/docaz_proc.php: revisione sospesa esclusa.
- lib/integrita.php: «Mezzi con il titolo di possesso di Project diverso da quello del vecchio testo», «Garanzia fino al nei dati d'officina».
- assets/app.js: campo sì/no, «rev sospesa» nell'elenco, nella scheda documenti e nel riepilogo; titolo in sola lettura nel registro gasolio; casella «Manutenzioni a carico di IGSA» sui titoli.
- Provato in locale: conversione dei 419 testi, motivo obbligatorio, accise e registro gasolio, scadenze, controlli di integrità. In produzione: integrità 110 (106 + i 4 mezzi da verificare in Project).

### v350 — 12/12/2026 — Officina, fase 1 (schema 210)

- lib/officina.php (nuovo): `off_tabelle` (schema 210: `off_officine`, `off_mezzi`, `off_letture`, `mezzi_classi.proprietario_azienda_id/_fornitore_id/_per_mezzo`, `uk_mag_idaz`, `uk_mezzi_idaz`, officine interne e magazzini sulle aree «OFFICINA RAVENNA/ALFONSINE», voce di menu, ruoli `capo_officina` e `meccanico`); `off_proprietario`; `off_sequenza_errore` (letture crescenti, ripartenza dalla lettura «sostituzione», niente due letture alla stessa ora); API `off_dati`, `off_officina_salva`, `off_officina_elimina`, `off_titolo_salva`, `off_mezzo`, `off_mezzo_salva`, `off_lettura_salva` (blocco del mezzo con `FOR UPDATE`), `off_lettura_annulla`.
- Vincoli: officina interna = magazzino senza coordinate proprie, esterna = fornitore (CHECK `ck_off_rif`); chiavi composte (id, azienda) per magazzino, fornitore e mezzo; nessuna cascata.
- lib/core.php: funzione `str_officina`, permessi proposti (titolare M, acquisti/magazzino/capo cantiere L, capo officina M, meccanico L), `VERSIONE_WEB` v350. lib/parametri.php: `off_raggio`. lib/funzdiv.php, lib/vincoli.php (`creato_da` ed etichette), lib/riorganizza.php.
- lib/integrita.php: controlli «Officina» (proprietario sul mezzo senza titolo «per mezzo», garanzia presso officina interna o di altra azienda, proprietario di altra azienda, officina interna con magazzino senza area); `usi_record` salta le tabelle che non esistono (str_bt).
- assets/app.js, index.html: pagina `strofficine` (`offApri`, `offRender`, `offEdRender`), sezione Officina nella scheda del mezzo (`offMezzoCarica`, `offMezzoRender`).
- Provato in locale: posizioni, officina esterna, proprietario sui titoli, garanzia, letture (più bassa, in mezzo, sostituzione senza note, futuro, stessa ora), annullamenti, eliminazioni bloccate, controlli di integrità.


- lib/totp.php: TOTP RFC 6238 (HMAC-SHA1, 30 s, 6 cifre, finestra ±1 passo, passo usato salvato contro il riuso), segreto in `utenti.totp_segreto` cifrato con `posta_cifra`, `totp_attivo_dal`, `totp_passo`; `utenti_codici_emergenza` (hash SHA-256, uso singolo); impostazione `totp_obbligo` (no/admin/tutti); `totp_richiesto`, `totp_iscrizione_avvia/conferma`, `totp_accesso`.
- api.php: `login` (chi ha l'app abbinata riceve `otp` tipo `app`; chi deve abbinarla non salta per il dispositivo ricordato), `verifica_otp` (dopo il codice via email avvia l'abbinamento), `verifica_totp`, `totp_attiva` (codici di emergenza nella risposta di `completa_login`, nuovo parametro `$extra`), `totp_azzera`, `totp_cfg`; elenco utenti con `totp`, `totpObbligo`. Manutenzione: i nuovi passi dell'accesso sono esenti e rifiutano chi non è amministratore durante il blocco.
- assets/app.js: richiesta del codice dell'app, abbinamento con QR (`qrcode.min.js`) e chiave da inserire a mano, codici di emergenza (copia, stampa, conferma), selettore dell'obbligo e «Azzera codice da app» in Utenti e accessi.
- aggiorna.php `accesso_stato` (sola lettura): due fattori attivi, obbligo, utenti con l'app abbinata, ultime azioni di accesso.
- Provato in locale: vettori di prova della RFC 6238, abbinamento, codice errato, accesso con l'app, riuso rifiutato, codice di emergenza, azzeramento.

### v348 — 11/12/2026 — Pulizia delle bozze doppie

- lib/odoomig.php fase `pulizia`: anche le registrazioni in bozza con riferimento o origine «Project …» non presenti in `odoo_mig_rif` (mov/fat) si tolgono.

### v347 — 11/12/2026 — Una fase della migrazione alla volta

- lib/odoomig.php `om_esegui`: blocco `GET_LOCK('igsa_om_esegui')` (una fase per volta), `ignore_user_abort` (la fase finisce e registra in `odoo_mig_rif` anche se il chiamante si disconnette).

### v346 — 11/12/2026 — IBAN dei contatti secondo la versione di Odoo

- lib/odoomig.php: `om_campo_iban` (`acc_number` fino a Odoo 18, `account_number` dopo); ripiego senza codice fiscale anche per i messaggi di Odoo in inglese («fiscal code»); controllo del database con il modello `res.partner.bank`.

### v345 — 11/12/2026 — Archiviazione dei giornali non più portati

- lib/odoomig.php fase `giornali`: per i registri «ignora» con giornale nel registro della migrazione, archiviazione (`active = false`) solo se nato dalla migrazione (`odoo_mig_rif` tipo `giornale_creato`, `om_rif_creati`) e senza registrazioni; il riferimento si toglie. La creazione dei giornali segna `giornale_creato`.
- aggiorna.php `om_esegui`: `salva` (decisioni, con autore), `decisioni` (sola lettura), `rif_creato` (segna i giornali creati prima della v345).

### v344 — 11/12/2026 — Tipi di conto del database di destinazione

- lib/odoomig.php: `om_tipi_target` (selezione di `account.account.account_type` letta dal database), `OM_TIPI_RIPIEGO` nelle proposte di `om_conti`, `om_salva` valida il tipo sul database, `om_dati.tipiConto` con i soli tipi del database.

### v343 — 11/12/2026 — Giornali della migrazione parametrizzati

- lib/odoomig.php: `om_giornali` (giornali del database di destinazione), `om_registri` con proposte dai giornali presenti per tipo e codice, giornali di servizio `_PN` e `_APE` (`OM_GIORNALI_SERVIZIO`) nelle decisioni dei registri; `om_giornale_servizio`; `movimenti` e quadrature usano i giornali scelti (prima `MISC`/`APE` fissi); `om_somme_conti` per `read_group` di Odoo 17-18 e 19+. `om_salva` valida le decisioni dei registri (codice da 1 a 5 caratteri, usa/crea/ignora; i giornali di servizio non si possono ignorare). `om_dati` tipo registro con `giornali`.
- assets/app.js: scheda Registri IVA con scelta del giornale (usa un giornale del database, crea con codice/nome/tipo, non si porta) e avviso «non trovato in questo database».

### v342 — 11/12/2026 — Manutenzione e utenti connessi (schema 208, app 1.35.0)

- lib/manutenzione.php: tabelle `man_finestre` (avviso_dal, inizio, fine_prevista, messaggio, stato programmata/chiusa/annullata; «in corso» si ricava dall'ora, nessuno stato doppio), `man_coinvolti` (connesso/tentativo, email_il; FK senza cancellazione), `sessioni_web` (attività del gestionale, una scrittura al minuto per sessione). `man_controlla` a ogni richiesta: intestazione `X-Manutenzione` e, nel blocco, disconnessione e 503 per chi non è amministratore generale (anche in «Agisci come» conta l'utente vero). `man_api`: `man_stato` (leggero, senza accesso), `man_dati`, `man_avvia`, `man_chiudi` (email con `invia_email`).
- api.php: login e codice OTP rifiutati nel blocco (tentativo annotato), logout annotato come connesso, `sessione_web_togli`. lib/app.php: 503 nel blocco (anche `app_accedi`), `app_stato.manutenzione`.
- assets/app.js: `manAvviso` / `manTic` (riquadro con conto alla rovescia, scarto dell'orologio dal server), `manBlocca` (10 secondi, logout), `manPagina`, `manControlla` ogni 30 s; vista `manutenzione`. Collegamento Odoo: `odDemoRender` (②) e `omCfgRender` (③) in Impostazioni.
- app/app.js 1.35.0: 503 di manutenzione come assenza di rete (coda), fascia `manApp`. sw.js cache igsa-app-28.
- aggiorna.php `odoo_esplora` con `mig`: errore leggibile se mancano i dati della migrazione.

### v341 — 11/12/2026 — Migrazione parametrizzata (server, database, utente, chiave), controllo in lettura

- lib/odoomig.php: `om_odoo` con `odoo_mig_url`, `odoo_mig_db`, `odoo_mig_utente`, `odoo_mig_chiave` (cifrata) e contesto senza notifiche; `om_destinazione`, `om_vietati` (collegamento normale, `odoo_prova_url`, `odoo_demo`); `om_controlla` (solo lettura, voci ok/avviso/blocco, salvato in `odoo_mig_controllo`; `OM_CAMPI`, `OM_MODULI`); `om_db_scrittura` richiede il controllo riuscito per la stessa destinazione.
- Decisioni senza id di Odoo: proposte IVA «usa» con nome e uso; esecuzione `imposte` con `om_imposta_nome` (una sola per nome e uso, attivata se spenta), `conti` «usa» per `odooCodice`; `om_salva` normalizza conti e IVA. Schema 207 `om_207`: toglie `odooId` e `id`/`attivare` dalle decisioni salvate (annotati nella nota; conti senza codice → da decidere).
- `pulizia`: solo registrazioni con riferimento o origine «Project …».
- API `om_cfg` (indirizzo https qualsiasi, `/odoo` tolto, database obbligatorio, utente, chiave), `om_controlla`; `om_dati` con utente, chiave impostata, controllo. aggiorna.php `odoo_esplora` con `mig` (database della migrazione, sola lettura).
- lib/odoo.php: `ODOO_ALT` con utente e chiave propri e `quiet`; `odoo_uid` per destinazione.
- assets/app.js: campi Database, Utente, Chiave API, «Controlla il database» con esito, «Crea in Odoo» disattivato senza controllo riuscito; selezione dei conti per codice e delle imposte per nome.

### v340 — 11/12/2026 — Collegamento Odoo in tre parti

- assets/app.js `odooRender`: titoli di parte con `odSez` (Impostazioni; Lavoro quotidiano: `olBox`, `cvBox`, `olmBox`, `pnBox`; Migrazione dello storico: `omBox`, `vmBox`). Nessun cambio a dati, API o database.

### v339 — 11/12/2026 — Guida per i programmatori (Odoo)

- lib/modelli/odoo_programmatori.md: guida (percorso Project → agente → `prj_rec` → Odoo; migrazione `odoomig.php` con fasi, `odoo_mig_mappa`, `odoo_mig_rif`, `om_db_scrittura`; collegamento operativo `odoolink.php` e `ol_target`; client `odoo.php`; dove sta e dove gira).
- lib/odoo.php `odoo_api`: `odoo_guida` (testo e elenco dei file) e `odoo_guida_scarica` (zip con guida, sorgenti dell'elenco `ODOO_GUIDA_FILE`, versione; registrato); solo amministratori. api.php: instradamento e `GET_OK`.
- assets/app.js: pulsante `#oguApri` nella scheda Collegamento Odoo, finestra `#oguDlg` con `mdSemplice` (titoli, elenchi, tabelle, codice), scaricamento e stampa.
- Nessun cambio al database (schema 206).

### v338 — 11/12/2026 — Prova aperta a tutti (app 1.34.0)

- lib/prova.php: `prova_aperta_url` (impostazione `prova_aperta` + indirizzo), `produzione_url` (`url_produzione` scritto nella configurazione della prova alla copia, altrimenti la cartella sopra), azione `prova_apertura`; `prova_stato` con `aperta`.
- api.php `me`: `provaUrl`, `produzioneUrl`; lib/app.php `app_stato`: `ambiente`, `provaApp`, `produzioneApp`.
- assets/app.js: pulsante `#provaBtn` accanto al menu dell'utente, «Torna al programma vero» nella fascia della prova, casella nella pagina dell'ambiente di prova.
- lib/riorganizza.php: passi 200–206 in ordine crescente (prima 205 `ind_205` girava prima di 204 `ind_tabelle` su un database fermo a una versione precedente, come la prova). lib/prova.php: `prova_url_qui` al posto di `url_app` (che in aggiorna.php non c'è). aggiorna.php: `prova_errori` (ultimi errori e schema della prova, in sola lettura).
- app/app.js 1.34.0: `PROVA` (localStorage `igsaProva`) → `BASE` della prova e IndexedDB `igsa-app-prova`; fascia arancione con «Esci»; niente aggiornamenti delle pagine in prova.

### v337 — 11/12/2026 — canpn nella copia (schema 206)

- lib/anprj.php: proiezione di `canpn` (tutti i campi, `DATAREG da 2025-01-01`), attivata da `ap_201` allo schema 206; `canrighe` di nuovo con `DATAREG da 2025-01-01` e `min` 1.8.1.
- app/app.js 1.33.0: `leggiCodice` con «📷 Scatta» unico e codice a mano dietro «⌨»; `codiceArticolo` senza rete → `nonTrovato`; `rdaIgnoto`; lib/artindizi.php: `app_ind_scelta` con `invia` (indizio «ricerca» → «da_abbinare»), `app_art_indizio` anche con fonte `ricerca` per chi fa le RdA.
- lib/modelli/prj_agente.py 1.8.1: `DBFIntero` (legge `numrecords` record; un separatore diverso da spazio e asterisco, come 0x1A a metà file, è un record rovinato che si salta e si conta) al posto di `DBF` in `leggi`; `PRJ_AGENTE_VERSIONE` 1.8.1.

### v336 — 11/12/2026 — Parametri e fase 3 degli indizi sugli articoli (schema 205, app 1.32.0)

- lib/artindizi.php: `ind_205` (`fonte` + `prestazione|ddt|articolo`, `codice_imparato`, `rif`); `IND_CFG_BASE`/`ind_cfg`/`ind_cfg_salva` (impostazione `art_cfg_<azienda>`); `ind_codice` (parametro `codici`), `ind_codice_togli`, `ind_abbina`, `ind_codice_altro`, `ind_da_testo`, `ind_foto_articolo`, `ind_simili` (soglia in % del punteggio pieno); app `app_ind_ia`, `app_ind_scelta`; `app_art_confronta` per chi segnala, conta, prepara o chiede.
- lib/core.php: funzioni `art_crea` (Strade e Facility), `art_indizi_abbina`; valori di base in `permessi_div`.
- api.php: `art_simili`; `art_salva` (nuovo solo con `art_crea`, foto, conferma dei simili, `indizioId`); materiali a testo della prestazione → indizi; `ind_abbina`, `ind_cfg`, `ind_cfg_salva`.
- lib/magapp.php: `app_cod_impara` → `ind_codice`. lib/ricevimento.php: codici del DDT → `ind_codice`, righe senza articolo → `ind_da_testo`, codice di un altro articolo → avviso o blocco. lib/registro.php: parametro `inv_ignoti`. lib/ia_articoli.php: parametri `impara` e `confronto`.
- app/app.js 1.32.0: `leggiCodice({riconosci})` con «🤖 Riconosci» (fotogramma), `riconosciVista`, «📷 Inquadra» in inventario, richieste d'acquisto e segnalazione.

### v335 — 11/12/2026 — Indizi per riconoscere gli articoli (schema 204, app 1.31.0)

- lib/artindizi.php (nuovo): `art_indizi` (articolo FK RESTRICT, stato `ricerca|da_abbinare|da_validare|validato|scartato` con CHECK sull'articolo, fonte `ricerca|app|inventario`, testo, testo letto dall'IA, codice e formato, fornitore, parole imparate, chiamata IA, uuid unico); foto negli allegati (tipo `art_indizio`, descrizione `pezzo|etichetta`); `mag_inventario_righe.articolo_id` facoltativo + `indizio_id` FK con CHECK (uno dei due).
- `ind_crea`, `ind_da_scelta` (da `art_scelta`), `ind_valida` (→ `art_sinonimi`, `cod_impara`, righe d'inventario), `ind_scarta` (toglie le parole imparate; vietato per i pezzi d'inventario aperti), `ind_foto_rif`/`ind_con_foto` (foto di riferimento = foto degli indizi validati), `ind_proponi`, `ind_confronta` (punto IA `art_confronta`), `ind_inventario`; API `ind_*`, `art_rif`, `art_ia_confronta`; app `app_art_indizio` (multipart, coda «indizio»), `app_art_confronta`, `app_ind_cerca`, `app_allegato` tipo `artFoto`.
- lib/ia_articoli.php: `art_ia_trova` salva la foto della ricerca come indizio «ricerca», restituisce `indizioId`, foto dei candidati e `confronto`; `art_scelta` con `indizioId`.
- lib/registro.php: confronto senza i pezzi da riconoscere, conferma bloccata finché ce ne sono, elenco dei conteggi con i pezzi da riconoscere.
- Funzioni `art_indizi` (sezione) e `app_articoli` (app); vista `strindizi`; voci del collaudo.

### v334 — 11/12/2026 — Prestazioni dalle ore di Project (schema 203)

- lib/anprj.php: `ap_203` crea `str_prest_prj` (riga di prestazione ↔ `manmov`/`mezmov` per ID, unici, FK RESTRICT); `ap_prest_importa` (gruppi cantiere-giorno, `gen_scrivi('prestazione')`, righe con `origine = 'project'`, senza `ore_prestazione_scrivi`, meteo e magazzino; blocchi di 300 per transazione); `ap_prest_bloccata` usata in `str_prestazione_scrivi`, `str_prestazione_elimina`, `pr_sposta_ammessa`.
- `ap_righe_project`: importo positivo se `SEGNO` è −1 per i costi o +1 per i ricavi.
- aggiorna.php: passi `prest_prova` e `prest_importa` di `an_project`.

### v333 — 11/12/2026 — Filtro di canrighe sulla competenza

- lib/anprj.php: proiezione di `canrighe` con filtro `DATACOMP da 2025-01-01` (le righe recenti hanno `DATAREG` vuoto); `ap_righe_project` prende la data di registrazione dalla testata (`canteste.DATAREG`), altrimenti dalla competenza.

### v332 — 11/12/2026 — Motore di importazione dell'analitica di Project (schema 202)

- lib/anprj.php: `ap_202` crea `an_prj_vds` e `an_prj_cdc` (frontiera: azienda, divisione, codice Project unico, `vds_id`/`cdc_id` FK RESTRICT, stato `sicura|proposta|confermata|nessuna|esclusa` con CHECK di coerenza) e `an_prj_mov` (riga di `canrighe`: `prj_id` unico per azienda, competenza `comp_ini`/`comp_fin`, codici, natura, importo con segno, esito `importata|da_confermare|fuori`, motivo); `an_righe.prj_mov_id` FK; `an_teste.tipo` + `project`.
- `ap_vds_semina` (proposta iniziale; gruppi 01, 02, 04 esclusi come patrimoniali), `ap_cdc_proponi` (cantieri per `codice_project`, centro con `an_cdc_cantiere`), `ap_righe_project` (natura da `canvds.TIPO`, importo × `SEGNO`, competenza `DATACOMP`–`DATACOMF` o data di registrazione), `ap_importa` (prova o scrittura; testate «project» per mese rifatte; `an_ripartisci`; controllo voce ammessa per il tipo di centro disattivabile).
- `ap_fino`/`ap_escludi_sql`: impostazione `an_prj_fino_<divisione>`; esclusione di testate `documento`, `odoo`, `import` fino a quel mese in `an_movimenti`, `an_movimenti_righe`, `an_rib_sorgenti`.
- aggiorna.php: azione `an_project` (passi `vds_semina`, `prova`, `importa`, `frontiera`, `elenco`); `project_giro` chiude i giri rimasti aperti da un agente che non si collega da 30 minuti.

### v331 — 11/12/2026 — Copia di analitica e ore da Project (schema 201)

- lib/anprj.php (nuovo): `AP_DAL` (2025-01-01) e `AP_PRJ`, proiezioni (campi e filtro `DATAREG da`) di `canteste`, `canrighe`, `manmov`, `mezmov`, `cell_manmov`, `cell_mezmov` (agente 1.5.1 o successivo); `ap_201` le attiva nella copia con chiave `ID`.
- lib/prjsync.php: `prj_proiezioni` comprende `AP_PRJ`; `PRJ_CHIAVI` con le sei tabelle.
- aggiorna.php: azione `project_giro` (chiede un giro all'agente, come «Giro adesso» della pagina; registrata nel registro).
- Fase successiva (dopo aver visto i dati): tabelle di frontiera voci e centri Project → analitica del gestionale, movimenti mensilizzati per giorni, prestazioni dalle ore (senza analitica, per non contare due volte i costi già in Project).

### v330 — 11/12/2026 — Correzione di nomi doppi, prima nota delle note spese (schema 200)

- assets/app.js / index.html: `mcApri`/`mcRender`/`S.mc` del collaudo rinominati `mycApri`/`mycRender`/`S.myc` (coprivano la configurazione dei documenti); presenze: `prsApri`/`prsRender` e riquadro `prsBox` (id `prBox` doppio con l'ambiente di prova). Controllo: nessuna funzione né id doppi.
- lib/olprimanota.php (nuovo): `ol_prima_nota` (registrazione mandata: genere, dipendente, anno, mese, id Odoo, numero, stato, totale), `ol_pn_righe` (riga del gestionale → registrazione, legame valido unico per database); `pn_ns_righe`, `pn_ns_invia` (account.move `entry` in bozza nel giornale scelto, `x_gest_pn_id`, righe con `x_gest_riga_id`), `pn_partner_dipendente`, `pn_conto_da_codice`, `pn_sincronizza` (stato e numero; registrazione tolta → legami non validi); impostazioni `ol_ns_*`.
- lib/conversioni.php: entità `dipendenti` (res.partner) e `dip_conti` (account.account), solo verso Odoo (`CV_CON_PROJECT`).
- lib/odoolink.php: campo `x_gest_pn_id` in `ol_prepara`; `pn_sincronizza` nel giro; lib/olmovimenti.php esclude le registrazioni con `x_gest_pn_id`.

### v329 — 11/12/2026 — Note di credito e parametro dell'evasione libera (schema 199)

- lib/motore_doc.php: `md_199` (`md_tipi.evasione_libera`, `md_teste.storno_di_id` FK, `md_righe.storno_riga_id` FK); `md_storna` (bozza della nota con le righe residue o parziali, legami di testata e righe, stessi cantieri e voci), `md_stornato`, `md_storno_controlla` in `md_conferma` (importo stornato ≤ residuo della riga), `md_json_storni` (`stornoDi`, `storni`, `stornoRigaId`).
- lib/contabilita.php: `cont_ft_da_sal` con tipo di destinazione e controllo su `md_tipi.evasione_libera` (non più solo SAL → FT).
- api.php: `md_storna`; `md_ft_da_sal` con `tipo`; `md_tipo_salva` salva `evasioneLibera`.
- lib/odoolink.php: `reversed_entry_id` per le note con fattura stornata registrata in Odoo.
- lib/olmovimenti.php: `olm_nota_da_odoo` (rimborsi Odoo con `reversed_entry_id` su una fattura del gestionale → nota del gestionale confermata e legata, `x_gest_*` scritti in Odoo, `ol_doc`); errori di validazione come eccezione per non fermare il giro.
- assets/app.js: pulsanti «↩ Storna» e «→ tipo con evasione libera» (dal parametro), legami nota ↔ fattura, casella del parametro nella configurazione dei tipi.

### v328 — 11/12/2026 — Coda «da attribuire» (schema 198)

- lib/olmovimenti.php (nuovo): `ol_movimenti` (copia delle righe Odoo di costo/ricavo: db, id riga e registrazione Odoo, data, partner → fornitore/cliente via conversioni, conto → `pdc` via `cv_conti`, natura, importo con segno, stato da_attribuire | attribuito | da_rivedere | escluso, nota obbligatoria per l'esclusione; UNIQUE db + riga Odoo), `ol_attribuzioni` (divisione, voce `an_vds`, centro `an_cdc`, importo, origine della proposta; sostituite con `sostituita_il`, mai cancellate), `an_conti_vds` (voce proposta per divisione e conto generale), `an_teste.tipo` + 'odoo' e `an_teste.ol_movimento_id` (UNIQUE con la divisione).
- `olm_sincronizza` (in `ol_sincronizza`): registrazioni Odoo con `x_gest_testa_id` vuoto dalla data di avvio, cambiate dall'ultimo giro (`write_date`), righe su conti income/income_other/expense/expense_depreciation/expense_direct_cost; righe cambiate o sparite → da rivedere.
- `olm_proposta`, `olm_cdc_da_testo` (targa o codice cantiere), `olm_attribuisci` (somma al centesimo, coerenza voce/centro/divisione/natura), `olm_escludi`, `olm_analitica` (scrive con `an_testa_scrivi`, estratta da `an_doc`).
- lib/conversioni.php: `vm_ol_orfani` sulle righe da attribuire, nuovo `vm_olm_attribuzioni`.
- assets/app.js: riquadro `olmBox` con elenco, filtri, ricerca e finestra di attribuzione con righe divisibili.

### v327 — 11/12/2026 — Divisione in Odoo, quote per riga, controlli da Odoo (schema 197)

- lib/odoolink.php: campo `account.move.x_gest_divisione` (char 60, indicizzato) creato da `ol_prepara` e mostrato nella vista; `ol_testa` legge `divisioni.nome`; `ol_quote_righe()` ripartisce totale e pagato per riga in proporzione a importo × (1 + IVA), ultima riga con gli arrotondamenti; `ol_stato_doc` restituisce `quote`.
- lib/conversioni.php: passo `odoo_gestionale` con `vm_ol_scadenze`, `vm_ol_residui`, `vm_ol_orfani`, `vm_ol_giro` (database del collegamento, per azienda).
- assets/app.js: tabella «Quote per riga» nel riquadro Odoo del documento.

### v326 — 11/12/2026 — Tipi di fattura di Project (schema 197)

- lib/motore_doc.php: `md_tipi.fiscale` ('', fattura, nota; CHECK solo cicli attivo/passivo); `MD_TIPI_FATTURE` (15 tipi), `md_fatture_tipi` (crea i tipi, evadibilità copiata da FT/FF: VI = FT senza DDT, VF = DDT, FA/FP/FC/F7/F8 = FF; FT e FF `attivo = 0`), `md_197`; `MD_FAM_SQL` e `md_fam()` (famiglia FT/FF); `md_tipo_fattura()`: «FT» → VI (VF dal DDT), «FF» → FA (FP con `fornitori_amm.ritenuta`), usato da `md_crea` e `md_proposta`; `md_json`/`md_proposta` restituiscono `fiscale` e `famiglia`; riepilogo del cantiere per famiglia, note in negativo.
- api.php: `md_cambia_tipo` (solo bozze, stesso ciclo, nessun successivo né invio a Odoo; nuovo numero del tipo); `md_salva` rifiuta tipi non attivi; pagamento e numero SAL per famiglia; etichette delle fatture di rate ed extra con il codice del tipo.
- lib/analitica.php: `an_testa_doc` con `tc` = famiglia e `tcod` = codice; note di credito con importo e quantità negativi.
- lib/registro.php, lib/fornprezzi.php (vista `v_forn_prezzi`: fonte FF per le fatture passive), lib/nc.php, aggiorna.php: fatture per `fiscale`.
- lib/conversioni.php: entità `tipi` (`cv_tipi`, verso Project solo i tipi che esistono in Project e per l'azienda con dati di Project; verso Odoo più tipi sullo stesso giornale), `cv_197`; abbinamento dalla migrazione: tipo → causale contabile → registro IVA → giornale (`odoo_mig_rif` tipo giornale); controlli codici e conversioni anche per i tipi.
- lib/odoolink.php: famiglia per il verso, `out_refund`/`in_refund` per le note, `journal_id` da `cv_tipi`, campo `x_gest_tipo` (creato da `ol_prepara`, mostrato nella vista).
- assets/app.js: famiglia al posto del codice per pagamento e riquadro Odoo; menu del tipo sulle bozze (`mdCT`); scheda «Tipi di fattura» nelle conversioni.

### v325 — 11/12/2026 — Tabelle di conversione e verifica della migrazione (schema 196)

- lib/conversioni.php (nuovo): `cv_tabelle` (schema 196) crea `cv_conti`, `cv_iva` (+ `uso` vendite/acquisti), `cv_pagamenti`, `cv_banche`, `cv_clienti`, `cv_fornitori`: chiave esterna composta (riga, azienda) RESTRICT verso `pdc`, `aliquote_iva`, `pagamenti`, `banche`, `clienti`, `fornitori` (aggiunto UNIQUE (id, azienda_id) su queste); colonne calcolate `aperto`, `cod_prj`, `id_odoo` per i vincoli univoci sulle sole righe aperte (una conversione aperta per riga e sistema; codice Project unico per azienda; id Odoo unico per database); CHECK su sistema/db/id/uso e date.
- Registro delle verifiche: `ver_esecuzioni`, `ver_controlli` (dettaglio JSON, max 5.000 differenze), `ver_accettazioni` (una per controllo, nota obbligatoria); nessuna funzione modifica o cancella.
- Caricamento: `cv_allinea_project` (anche dopo ogni importazione definitiva di tabelle di base e soggetti, `prji_corsa`), `cv_copia_abbinamenti` da `odoo_mig_rif` (che resta come storico); `ol_partner` copiata in `cv_clienti`/`cv_fornitori` e tolta.
- lib/odoolink.php: `ol_partner`, `ol_tassa`, `ol_termini` leggono `cv_odoo()` (database del collegamento, poi quello di riferimento); `ol_rif` tolta.
- Verifica: passi `project_gestionale` (codici, contenuto con `prji_basi`/`prji_soggetti` in prova, riferimenti, conversioni) e `gestionale_odoo` (conversioni mancanti, molti a uno, saldi con `om_quadrature`). API `cv_*`, `vm_*` (amministratori).
- lib/vincoli.php: `fk_figli` considera solo le colonne che puntano a `id` (le chiavi composte non contano l'azienda come uso).
- assets/app.js: riquadri `cvBox` (elenco a pagine di 100, ricerca lato server con attesa, abbinamento con ricerca in Odoo, storico) e `vmBox` (semaforo, differenze filtrabili, Excel, accettazione con nota).

### v324 — 10/12/2026 — Transcodifica dei conti Project → Odoo (schema 195)

- lib/odoomig.php: `om_dati` tipo conto restituisce `odooId` (da odoo_mig_rif) per riga e `contiOdoo` (account.account del database della migrazione); `om_salva` accetta per i conti la decisione `{azione: 'usa', odooId, odooCodice}`; `om_esegui` fase conti registra l'abbinamento senza creare il conto.
- assets/app.js: colonna «Conto in Odoo» (`coCella`, menu leggero `omCo`), tipo disabilitato per i conti abbinati, `omCarica` tiene `contiOdoo`.

### v323 — 10/12/2026 — Elenchi leggeri e ricerche ritardate (schema 195)

- assets/app.js: `SS_LISTE`/`SS_MAPPE`, `ssLst`, `ssSel` (menu con la sola voce scelta e `data-lista`); `ssPotenzia` attiva anche i menu leggeri; `ssApri` legge le voci dall'elenco, ne disegna al massimo 300 e aggiunge al menu la voce scelta. Usati in mdEdRender, mdFlRender, rcRender, renderPsDoc, mgFormHtml, sgmSel, materiale della programmazione, renderRdaDett, renderRdaLista, cdNuova (tolta la cache di v322 in renderRdaDett).
- `ritarda`/`ricerca` (220 ms) per arQ, foQ, kQS, auQ, dcTxt; elenco articoli a pagine di `AR_PAG` (300) con «Mostra altri», ricerca per parole.
- aggiorna.php: `txt_estratti` (solo conteggi delle informazioni estratte dai testi).

### v322 — 10/12/2026 — Richieste d'acquisto più rapide (schema 195)

- assets/app.js: cambio dell'articolo nella riga della RdA senza `renderRdaDett()` (si scrivono descrizione e UM nella riga); in `renderRdaDett` opzioni di articoli e cantieri attivi preparate una volta (`S.rd._artH`, `S.rd._cantH`, si rifanno a ogni caricamento di rda_dati) e valori impostati dopo il disegno. assets/app.css: larghezze massime nella colonna Articolo di `#rdRighe`.

### v321 — 10/12/2026 — solo_area con i cantieri senza area (schema 195)

- lib/core.php `solo_area`: `(k.area_id = ? OR k.area_id IS NULL)` al posto di `k.area_id = ?` (vale anche per `filtro_area`, `cantiere_visibile`, `str_cantiere_visibile` e gli elenchi che la usano).

### v320 — 10/12/2026 — Tolto il banco di prova (schema 195)

- Tolti: `banco_applica`/`banco_ripristina`/`banco_controlla`/`banco_api` e BANCO_MAX (lib/prova.php), l'aggancio in `avvia_sessione` (lib/core.php), le route banco_* e `banco_controlla` (api.php), `PANNELLO` e l'intestazione X-Come-Pannello, la vista `banco` (bcApri/bcRender) e le varianti della fascia nel riquadro (assets/app.js), voce e sezione (index.html), regole CSS.

### v319 — 10/12/2026 — Grafica delle righe dei documenti (schema 195)

- assets/app.css: `#mdForm td .ss` / `.ss-btn` / `select` con max-width 380px; assets/app.js: contenitore della tabella delle righe con overflow-x:auto.

### v318 — 10/12/2026 — Collegamento operativo con Odoo e agente 1.8.0 (schema 195)

- lib/odoolink.php (nuovo): `ol_tabelle` (ol_doc, ol_righe, ol_scadenze, ol_pagamenti, ol_orfani, ol_partner; tutte con la colonna db per separare demo e vero); `ol_target` (in prova solo `config()['odoo_demo']`, rifiuta l'url/db del collegamento vero; in produzione solo con `ol_attivo`); `ol_prepara` (campi x_gest_testa_id, x_gest_rif, x_gest_proforma_id, x_gest_riga_id e vista ereditata della fattura); `ol_partner`, `ol_tassa`, `ol_termini`, `ol_conto`; `ol_invia` (bozza out_invoice/in_invoice, righe con x_gest_riga_id); `ol_passive` (evasione e proposta dell'abbinamento); `ol_sincronizza` (stato, SDI, scadenze dalle righe crediti/debiti, pagamenti da account.partial.reconcile, orfani dalla data di partenza); `ol_automatico` dalle notifiche ogni 15 minuti.
- lib/odoo.php: `odoo_rpc` in prova esce solo verso il database scelto da `ol_target`; `odoo_chiave` in prova usa la chiave del database demo (config `odoo_demo.chiave`); impostazioni `odoo_prova_url` e `odoo_prova_chiave` (cifrata) in produzione.
- lib/prova.php: `prova_scrivi_config` scrive `odoo_demo` (url, db, rif_db della migrazione, chiave) nella config della prova.
- lib/core.php: `config()` accetta `$GLOBALS['CONFIG_FORZATA']` (solo aggiorna.php, azione `ol_prova`, per lavorare sulla prova).
- lib/fatture.php: `rate_genera_fattura()` (dalla route rate_fattura), con `sql_canoni_rate` e `numero_o_null` spostate qui.
- aggiorna.php: `odoo_prova_url`, `ol_prova` (prepara, invia, aggiorna, stato, quadrature, documenti, rate_aperte, genera_ft, genera_ff, chiamate a Odoo demo), `txt_errori` (sola lettura), `txt_rileggi` (solo con agente ≥ 1.8.0).
- api.php: route ol_stato, ol_invia, ol_aggiorna, ol_quadrature, ol_prepara; `txt_ordine` registra agente e versione (`txt_agente`).
- assets/app.js: riquadro 🟣 Odoo nelle FT/FF (`olDoc`), riquadro «Collegamento operativo» nella pagina Odoo (`olRender`, `olCarica`).
- Agente 1.8.0 (lib/modelli/prj_agente.py): `apri_busta` (asn1crypto, poi il metodo di prima), `tipo_di` dai primi byte, `testo_doc` (tabella dei pezzi di Word 97), `testo_xls` (xlrd), `testo_archivio` (zip; rar/7z con 7-Zip, cartella temporanea tolta), `leggi_bytes` ricorsiva; tolta `apri_p7m`. lib/modelli/prj_librerie.zip (asn1crypto, olefile, xlrd, pycryptodome win_amd64) nel pacchetto dell'agente della cartella 150. PRJ_AGENTE_VERSIONE 1.8.0.

### v317 — 10/12/2026 — Prove guidate e manuali degli altri moduli (schema 194)

- lib/collaudo.php: 26 voci aggiunte a `COL_VOCI_BASE` (moduli 6–11); `col_194()` inserisce le voci base mancanti (per titolo) con la guida da `collaudo_guide.json`, senza toccare quelle esistenti; `col_piano`/`col_mie` ordinano i moduli con `CAST(modulo AS UNSIGNED)`.
- lib/modelli/collaudo_guide.json: 26 guide, selettori verificati sulla copia locale (tutti i passi trovano l'elemento; Facility nella sua divisione).
- assets/app.js: `guidaPasso` aspetta l'elemento fino a 8 secondi (pagine lente come le RdA).
- strumenti/manuali.js: moduli del Facility generati nella divisione Facility; nel modulo Personale gli elenchi sono sfocati nelle immagini.

### v316 — 10/12/2026 — Banco di prova a più riquadri (schema 193)

- lib/prova.php: `banco_applica()` (chiamata da `avvia_sessione()` subito dopo `session_start()`): con l'intestazione `X-Come-Pannello` valida, per quella richiesta la sessione diventa «Agisci come» l'utente del riquadro (azienda e divisione del riquadro); `banco_ripristina()` (shutdown, registrata prima delle altre che chiudono la sessione) salva azienda/divisione nel riquadro e rimette quelle vere. `banco_controlla()` in api.php: riquadro scaduto → 401; login, OTP, logout, come_* e banco_* vietati dal riquadro. `banco_api()`: `banco_apri` (max `BANCO_MAX` 6, durata `COME_ORE`), `banco_chiudi`, `banco_elenco` (GET). Riquadri in `$_SESSION['pannelli']`.
- assets/app.js: `PANNELLO` da `?pannello=`; nel riquadro `window.fetch` aggiunge l'intestazione a ogni chiamata ad api.php (anche ai caricamenti con FormData); `ambBar` compatta, senza Cambia/Torna; vista `banco` (`bcApri`, `bcRender`, griglia di iframe `index.html?pannello=…`; app con il biglietto `come_app_ticket`).
- index.html: voce «🧪 Banco di prova» e sezione `v-banco`; app.css: voce nascosta fuori dalla prova e nel riquadro.
- Nessuna modifica al database.

### v315 — 10/12/2026 — Prove guidate e manuali (schema 193)

- lib/collaudo.php:
  - `col_193`: colonna `col_voci.guida` (JSON dei passi `{t, sel, menu, vai, apri}`), guide da `lib/modelli/collaudo_guide.json` (`col_guide`), passi delle voci base aggiornati;
  - `guida` in `col_piano` e `col_mie`;
  - manuali: `man_dir`, `man_elenco` (impostazione `manuali`), `man_carica` (a pezzi, con sha256), API `man_elenco` e `man_apri` (HTML con CSP che ammette solo immagini data: e stili in linea).
- aggiorna.php: `manuale_carica`, `col_sincronizza` (`col_sincronizza_assegnazioni`: unione delle assegnazioni tra produzione e prova); `col_assegna` scrive anche nella prova; `col_importa_da_prova` importa anche le assegnazioni.
- JS: `guidaAvvia`, `guidaPasso`, `guidaChiudi`:
  - il menu si apre dopo essere andati nella divisione giusta; avvio differito, così il clic che lo avvia non chiude il menu;
  - evidenziazione `#guidaOv` e fumetto `#guidaBub`;
  - pulsanti «🎓 Guidami» e 🎓; manuali in cima a `mycollaudo`.
- deploy/manuali.js (Playwright, sulla copia locale): fa scorrere ogni guida e fotografa ogni passo, poi l'app da telefono; scrive un HTML per modulo, caricato con `manuale_carica`.

### v314 — 10/12/2026 — Assistenza da remoto (schema 192, app 1.30.0)

- lib/assistenza.php (nuovo):
  - tabelle `ass_sessioni` e `ass_comandi`; `ASS_MIN_SILENZIO` 5, `ASS_MIN_MAX` 60, `ASS_COMANDI`;
  - `ass_scadute`, `ass_chiudi`; l'immagine sta in `allegati/assistenza/<id>.jpg`, una sola per sessione, cancellata alla chiusura;
  - lato app `ass_app`: `app_ass_inizia` (avviso agli amministratori), `app_ass_frame` (immagine e informazioni → comandi in attesa), `app_ass_esito`, `app_ass_fine`;
  - lato gestionale `ass_api` (solo amministratore generale, non durante un «come»): `ass_elenco`, `ass_stato`, `ass_immagine`, `ass_comando`, `ass_chiudi`.
- App 1.30.0: `assInizia` (ripresa dopo una ricarica con kv `assistenza`), `assGiro` ogni 3 s (html2canvas della parte visibile; niente immagine su accesso, PIN, password, lingua), `assComando`, `assFine`; CSS `#assBar`, `#assMsg`, `.assCerchio`.
- JS gestionale: vista `assistenza` (`asApri`, interrogazione ogni 2 s, `asFerma` uscendo dalla vista).

### v313 — 10/12/2026 — Collaudo e segnalazioni (schema 191, app 1.29.0)

- lib/collaudo.php (nuovo):
  - tabelle `col_voci`, `col_assegnazioni`, `col_segnalazioni` (uuid), `col_esiti` (uuid); `COL_VOCI_BASE` (28 voci);
  - `col_segnala` (immagine in `allegati/segnalazioni/<anno>/<uuid>.jpg|png`, al massimo 3 MB), `col_elenco` (con `prova_db_lettura`), `col_aggiorna` (notifica a chi ha segnalato), `col_piano`, `col_mie`, `col_mie_da_fare`, `col_importa_da_prova` (INSERT IGNORE per uuid, con copia delle immagini), `col_foto`;
  - API `col_segnala`, `col_mie`, `col_esito`, `col_foto`, più quelle da amministratore: `col_elenco`, `col_aggiorna`, `col_piano`, `col_voce_salva`, `col_voce_elimina`, `col_assegna`.
- lib/prova.php: `prova_db_lettura` (PDO senza `errore()`, null se manca); a inizio copia `col_importa_da_prova`.
- lib/app.php: `app_segnala`. aggiorna.php: `col_segnalazioni`, che elenca e con `aggiorna` aggiorna.
- api.php: `me.collaudo`.
- JS: `segnaApri` (html2canvas 1.4.1, MIT, in assets/html2canvas.min.js caricato al bisogno), `ERRORI_RECENTI` (errori JS e risposte API non riuscite), viste `mycollaudo` (`mycBox`) e `collaudo` (`colBox`).
- App 1.29.0: pulsante 🐞 nell'intestazione, `segnalaVista` (app/html2canvas.js).

### v312 — 10/12/2026 — Aggiornamenti dell'app dall'app (schema 190, app 1.28.0)

- lib/appagg.php (nuovo):
  - stato nell'impostazione `app_rilascio`; file in `allegati/app_rilasci`, gli ultimi 3 per tipo;
  - `appagg_info`, `appagg_pubblico` (`appagg_info`, `appagg_bundle` con l'intestazione `X-Signature`, senza token);
  - `appagg_apk` (`app_apk`, con il token dell'app);
  - `appagg_carica`: caricamento a pezzi da aggiorna.php `app_rilascio_carica`, con controllo sha256; anche `app_rilascio_stato`.
- app/app.js 1.28.0:
  - `LU` = `@capawesome/capacitor-live-update` 7.5.2; `LU.ready()` all'avvio;
  - `aggControlla` (dopo 4 s e ogni 6 ore): `downloadBundle` firmato, `setNextBundle`, `nativoMin` contro `getVersionCode`;
  - `aggBanner`, `aggApplica` (`LU.reload`), `apkInstalla` (`Filesystem.downloadFile` con `X-App-Token`, `FileOpener` con il tipo APK);
  - in Telefono e aiuto, «Cerca aggiornamenti».
- mobile:
  - `capacitor.config.json`: `LiveUpdate` con `publicKey` (RSA 3072), `readyTimeout` 15000, `autoDeleteBundles`, `autoBlockRolledBackBundles`;
  - Manifest `REQUEST_INSTALL_PACKAGES`;
  - build.gradle: `versionCode` e `versionName` letti da `const VERSIONE` in app/app.js (major·10000 + minor·100 + patch). Il workflow non cambia: il token non può modificare i workflow.
- aggiorna.php: azione `anac_applica` (con `prova` = 1 restituisce solo l'elenco), che chiama `anac_applica` su tutti i contratti «da applicare» o «diverso_aq».
- deploy/app_rilascio.py, fuori dal repository: zip della cartella app/ (senza sw.js, con config.js del server), firma SHA256withRSA con la chiave privata (solo nel deploy), verifica, caricamento; `apk <versione>` dalla release GitHub. Se la chiave privata andasse persa, si pubblica un APK con una chiave nuova: l'APK passa dal canale degli APK, che non dipende da quella chiave.

### v311 — 10/12/2026 — Limiti dei backup (schema 190)

- lib/backup_db.php: costante `BACKUP_DB_TENERE` = 10 (prima 30).
- aggiorna.php: `AGG_BK_TENERE` = 20 e `agg_pulisci_bk` (cartelle `data_ora_xxxx` più vecchie, chiamata dopo ogni `scrivi`); azione `pulisci_backup`, che applica subito i due limiti.
- lib/docaz.php, lib/docaz_priv.php, lib/docaz_proc.php: testi «ultime 10» e «ultimi 20 rilasci».

### v310 — 10/12/2026 — Allegati della prova letti dalla produzione (schema 190)

- lib/core.php: `allegato_file($rel)`. In prova, se il file manca e c'è in `allegati_produzione` (config della prova), lo copia con tmp e rename alla prima richiesta; niente `..`. Sostituisce `cartella_allegati() . '/' . $x['file']` in 48 punti, in 13 file; le cancellazioni (`unlink`) restano sulla cartella della prova.
- lib/prova.php: `prova_scrivi_config` con `allegati_produzione`; `prova_codice` riscrive anche il config; `prova_dim`, `prova_spazio`, `prova_allegati_svuota` (a passi); API `prova_spazio`, `prova_allegati_svuota`; la copia non ha più la fase degli allegati.
- aggiorna.php: azioni `prova_spazio` e `prova_allegati_svuota`; `prova_codice` riscrive il config.
- JS: riquadro «Spazio su disco» e pulsante «Togli la copia degli allegati».

### v309 — 10/12/2026 — App «come» in prova (schema 190, app 1.27.1)

- lib/prova.php: in `come_utenti`, in prova anche gli utenti «solo app» con `come_app_dip` (dipendente in forza con `app_funzioni`) e il campo `app`; `come_app_ticket` (biglietto monouso di 2 minuti in impostazione `come_app_biglietto`, hash sha256); `come_app_biglietto`.
- lib/app.php `app_accedi`: con `come` valido (solo in prova) niente password, registro «amministratore>utente», `cambioPassword` 0.
- app/app.js 1.27.1: `?come=` all'avvio → `app_accedi` con il biglietto, poi scelta del PIN.
- JS gestionale: pulsante «📱 App» nella finestra di «Agisci come» (`window.open` 420×860).
- lib/stogiornate.php `stg_profilo_squadra`: `ob_ore` restituisce `[ore, fonte]` (dalla v29x), usato come numero → TypeError «int * array»; ora `(float)ob_ore($s)[0]`.

### v308 — 10/12/2026 — Ambiente di prova, posta di prova, Vedi/Agisci come (schema 190)

- lib/prova.php (nuovo):
  - `amb_prova` (config `'ambiente' => 'prova'`), `come_attivo`, `come_sola_visione`, `chi_scrive`;
  - uscite: `uscita_trattieni` (email, sms, whatsapp → `posta_prova`, creata solo in prova), `uscita_trattieni_mime` (PEC), `uscita_esterna` (eccezione in prova e in sola visione);
  - come: `come_vero_admin`, `come_accessi`, `come_api` (`come_utenti`, `come_inizia`, `come_fine`), `come_pubblico`, `come_puo`;
  - posta di prova: `posta_prova_api` (`posta_prova_elenco`, `posta_prova_svuota`);
  - copia, dalla produzione: `prova_cfg` (impostazione `prova_cfg`, password in `prova_db_pass_c` cifrata), `prova_db` (sonda `prova_sonda` contro lo stesso database), `prova_cartella`, `prova_file_codice`, `prova_copia_codice`, `prova_scrivi_config`, `prova_api` (`prova_stato`, `prova_cfg_salva`, `prova_verifica`, `prova_passo` con le fasi inizio, tabelle, viste, fine, allegati; `prova_codice`).
  - Copia tabelle: per chiave primaria numerica o per OFFSET; lotti di 500 righe, 25 se ci sono colonne grandi; inserimenti multipli fino a 2 MB; `FOREIGN_KEY_CHECKS=0`, `sql_mode='NO_AUTO_VALUE_ON_ZERO'`; colonne generate escluse.
  - Viste senza DEFINER, con SQL SECURITY INVOKER.
  - Pulizia finale: via `deploy_*` e `prova_*`; `ia_chiave` ricifrata con la chiave della prova; `ambiente_copiato_il`; sessioni della prova cancellate.
- lib/core.php:
  - `utente_corrente` con `$_SESSION['come']`: target non admin, scadenza `COME_ORE`; in sola visione `SET SESSION TRANSACTION READ ONLY`;
  - `registra` scrive `chi_scrive()` e salta in sola visione;
  - `invia_email` passa da `uscita_trattieni`, salvo `$GLOBALS['EMAIL_REALE']` (impostato da `invia_codice`);
  - `session_name` `prova_sess` in prova.
- api.php:
  - `me` con `ambiente`, `copiatoIl`, `come`, `puoCome`;
  - errore 1792 → 403 «sola visione»;
  - `cambia_password` bloccato durante il come;
  - lavori in background di `notifiche` saltati in sola visione, lettura PEC saltata anche in prova.
- Uscite agganciate: `pec_smtp`, `Imap` (pec), `Pop3` (posta), `ev_invia_messaggio`, `odoo_rpc`, `age_http`, `rec_http`, `ia_chiama` (solo sola visione).
- aggiorna.php: azione `prova_codice`, che allinea il programma della prova dopo un rilascio.
- JS: `ambBar` (fascia), `comeDlg`, viste `prova` (`prApri`, `prCopia`) e `postaprova` (`ppApri`); CSS `#ambBar`, voci di menu nascoste secondo l'ambiente.

### v307 — 10/12/2026 — «Da fare» generale, OCR che non si blocca (schema 190, agente 1.7.2)

- lib/dafare.php (nuovo): `dafare_tabelle` (tabella `dafare`, 12 voci iniziali solo se vuota), `DAFARE_AREE`, API `dafare_elenco`, `dafare_salva`, `dafare_fatto` (anche `riapri`), `dafare_elimina` (solo amministratore).
- JS: vista `dafare` (Amministrazione), `dfApri`, `dfRender`.
- lib/testi.php: `txt_bloccati` riscritta. Conto delle consegne senza risultato per file (tolto quando il file è letto); il primo non letto con 2 consegne va da solo; a 4 (due da solo) `arc_testi` stato `errore`. Diagnosi in `txt_ultimo_ordine` («solo», «saltato»).
- lib/modelli/prj_agente.py 1.7.2: `leggi_con_limite` (thread, `LIMITE_FILE` 20 minuti); file bloccato segnato errore, lotto inviato, giro chiuso. `PRJ_AGENTE_VERSIONE` 1.7.2.

### v306 — 10/12/2026 — Magazzino dal telefono e codici (schema 189, app 1.27.0)

- lib/magapp.php (nuovo):
  - `mapp_tabelle` (`articoli_codici`);
  - `cod_leggi` (codice articolo, codici imparati, codici dei fornitori, `IGSA-MEZZO:id` o targa), `cod_impara`, `cod_impara_ddt` (da `ric_registra`, `codiceLetto` delle righe lette dall'IA);
  - `mapp_liste`, `mapp_lista`, `mapp_evadi` (SM da LP con `TRF_FURG`, RS da LR con `RESO_FURG`, uuid in `app_invii`), `mapp_mancanze` (`rda_salva_dati` e `inserisci`, avviso ai `capo_cantiere` dell'area), `mapp_etichette`;
  - API `cod_leggi`, `cod_impara`, `cod_elenco`, `cod_togli`, `mag_mancanze`, `mag_etichette`; app `app_cod_leggi`, `app_cod_impara`, `app_mag_liste`, `app_mag_lista`, `app_mag_evadi`, `app_mag_mancanze`.
- lib/app.php: materiali del furgone per codice punzonato (`lottoCodice` fino a `str_prestazione_scrivi`).
- App 1.27.0: `leggiCodice` (BarcodeDetector, altrimenti ZXing `app/zxing.js`, licenza Apache 2.0), `codiceArticolo`, `magHome`, `magLista`, coda `magazzino`.
- JS gestionale: pulsante `mdManc` nella LP, `etDlg` (etichette con qrcode), `arCodici` nell'articolo.

### v305 — 10/12/2026 — Registro di magazzino, inventario, chiusura dell'anno (schema 188, app 1.26.0)

- lib/registro.php (nuovo):
  - `reg_tabelle` (`articoli.inventario` con la proposta iniziale, `mag_chiusure`, `mag_cmp`, `mag_inventari`, `mag_inventario_righe`);
  - `reg_movimenti` (movimenti che attraversano il perimetro magazzini/furgoni; prezzo FF della riga DF, altrimenti OF provvisorio; CM e inventario iniziale al loro prezzo), `reg_anno` (costo medio ponderato annuale, iniziali dalla chiusura dell'anno prima o calcolate), `reg_controlla_chiusura` (chiamato da `mag_movimenti`);
  - `inv_teorica`, `inv_confronto`, `inv_conta`, `inv_conferma` (RI con `RETT_PIU`/`RETT_MENO` o `RETT_PIU_MZ`/`RETT_MENO_MZ`), `inv_aperti`, `inv_cerca`;
  - API `reg_anno`, `reg_chiudi`, `inv_elenco`, `inv_nuovo`, `inv_dati`, `inv_cerca`, `inv_conta`, `inv_conta_togli`, `inv_conferma`, `inv_annulla`.
- Permessi `mag_chiusura`, `app_inventario`. App: `app_inv_cerca`, `app_inv_conta` (uuid, coda offline), `inventari` in `app_stato`; 1.26.0 `invFlusso`, `invCerca`, `invQta`.
- JS: pagine `strregistro` (`rgApri`, Excel con SheetJS, stampa con `@page` e numero di pagina) e `strinventario` (`ivApri`, `ivSchedaRender`); spunta `inventario` nell'articolo.

### v304 — 10/12/2026 — Non conformità dei fornitori e valutazione (schema 187)

- lib/nc.php (nuovo):
  - `nc_tabelle` (`nc_fornitori`, `azioni_correttive.nc_id`/`md_id`, `forn_qualifiche`);
  - `nc_crea` (anche da `ric_registra` per riserva o respinta), `nc_dati_testo`, `nc_pec_modello`, `nc_ia` (punto IA `nc_pec`, `ia_non_nei_dati`), `nc_avvisa` (`str_documenti`, `amm_nc`, `sgi_nc`), `nc_reso` (documento RF con causali `RESO_FORN`/`RESO_FORN_K`), `nc_avviso_fattura` (`md_json` `ncAvviso` per le FF);
  - `forn_valutazione` (parametri `val_*`), `forn_qualifica`;
  - API `nc_elenco`, `nc_dati`, `nc_documenti`, `nc_nuova`, `nc_caso`, `nc_pec_bozza`, `nc_pec_invia` (`pec_invia` con collegamenti fornitore e DDT), `nc_comunicata`, `nc_misura_salva`, `nc_misura_chiudi`, `nc_misura_elimina`, `nc_reso`, `nc_chiudi`, `forn_valutazione`, `forn_qualifica`.
- lib/motore_doc.php: tipo RF e causali del reso al fornitore. api.php: `md_config` fornitori con `qualifica`; `md_salva` OF con fornitore non qualificato chiede `motivoQualifica` (409) e lo scrive nelle note.
- lib/ricevimento.php: la riserva si chiude dalla NC (`ric_json` `nc`).
- JS: pagina `strnc` (`ncApri`, `ncSchedaRender`, `ncValHtml`), link `#strnc/ID`, qualifica nell'editor dell'ordine, avviso NC nella fattura.

### v303 — 10/12/2026 — Ricevimento della merce (schema 186, app 1.25.0)

- lib/ricevimento.php (nuovo):
  - `ric_tabelle` (`mag_arrivi`, `mag_doc_richiesti` con la proposta iniziale, allegato `mag_arrivo`);
  - `RIC_CONTROLLI`, `RIC_ESITI`, `ric_doc_richiesti`, `ric_scrivi`, `ric_verifica`, `ric_registra` (`md_crea` DF con CAR_FORN o CONS_CANT, `bar_righe_lotti`, `md_conferma`; i dati del DDT passano al documento), `ric_doppioni`, `ric_hash`;
  - `ric_ia` e `ric_ia_proposta` (punto IA `ddt_leggi`: PDF come `document`, foto come `image`; collegamenti solo per partita IVA, numero d'ordine aperto, codice del fornitore o nostro codice);
  - `ric_notifica` (notifiche per funzione in modifica), `ric_riserve_aperte` (avviso nelle righe di prelievo da magazzino, `md_json` `riserva`), `ric_nuovo`;
  - API `ric_elenco`, `ric_nuovo`, `ric_dati`, `ric_of`, `ric_cantieri`, `ric_salva`, `ric_visto`, `ric_registra`, `ric_ia`, `ric_scarta`, `ric_riserva_chiudi`, `ric_regole_salva`.
- Parametro `ddt_registra_bo` (lib/parametri.php); permesso `acq_ricevimento`; `allegato_extra_liv` per `mag_arrivo` (foto bloccate dopo la registrazione).
- lib/app.php: `app_ddt` (multipart, coda offline con uuid), `ddtMagazzini` in `app_stato`. App 1.25.0: `ddtFlusso`, `ddtDove`, `ddtFoto`, `ddtControlli`, `ddtRiepilogo`.
- JS gestionale: pagina `strricevimento` (`rcApri`, `rcSchedaRender`, `rcRegoleHtml`), link `#strricevimento/ID` (notifiche, documento DF), avviso della riserva in `mdRigaInfo`.

### v302 — 10/12/2026 — «Da fare» delle barriere, fornitori (schema 185)

- lib/barriere.php: `BAR_CODICI_DA_CREARE` (codici di CODICI INCIDENTE non in anagrafica), `bar_note`, API `bar_note`; JS `ltNoteOp` (pulsante «📝 Da fare» nella pagina `strlotti`).
- aggiorna.php: azione `fornitori_crea` (salta chi ha già la stessa partita IVA; divisioni come un fornitore di riferimento). Usata per Imeva S.p.A. e Tubosider S.p.A.
- strumenti/barriere/collega.py: Excel di collegamento dello storico (descrizione identica = certo; nastri con stesse caratteristiche = proposta; curvi e pezzi speciali esclusi).

### v301 — 10/12/2026 — Barriere: codici punzonati e tracciabilità (schema 185)

- lib/barriere.php (nuovo):
  - `bar_tabelle` (`articoli.tracciato`, `articoli_barriera`, `mag_lotti`, `lotto_id` su `md_righe`/`str_movimenti`/`str_prest_righe`, tipo di allegato `mag_lotto`);
  - `bar_righe_lotti` (md_salva: codice → lotto; nasce con la riga se la causale parte da «esterno», altrimenti deve esistere; alla conferma obbligatorio per gli articoli tracciati che non entrano), `bar_codice` («//», «/», «-» = manca), `bar_collega_righe` (lotto ↔ riga d'arrivo; toglie i lotti orfani di bozze modificate), `bar_giacenze_luogo`, `bar_stato`;
  - `bar_avvisi` (una volta al giorno, dal giro di fine richiesta: lotti di DDT del giorno prima o più vecchi senza documento → notifica nel programma a chi ha `acq_tracciabilita` in modifica; `richiesta_doc_il` evita i doppioni);
  - API `bar_lotti`, `bar_lotto`, `bar_lotto_salva`, `bar_lotti_scelta`.
- lib/motore_doc.php: `md_righe_scrivi` scrive `lotto_id` (resta com'è se chi scrive la riga non lo porta), `md_movimenti` e `mag_movimenti` lo passano ai movimenti, `md_json` restituisce `tracciato`/`lottoCodice`, `md_proposta` lo porta nel documento successivo, `md_prestazione_documenti` raggruppa lo scarico per codice e fa il rientro per codice.
- api.php: `md_salva` (`lottoCodice`), `str_prestazione_scrivi` (codice delle barriere usate; se manca, avviso sulla riga), `art_salva`/`anag_dati` (`tracciato`, `barriera`), permesso `acq_tracciabilita`, allegato `mag_lotto` in `allegato_extra_liv`.
- JS: codice punzonato nelle righe dei documenti (`mdLottoHtml`, suggerimenti dei codici in giacenza) e nei materiali della prestazione (`psLottoHtml`), caratteristiche della barriera nell'articolo (`arBarrieraHtml`), pagina `strlotti` (Magazzino › Codici punzonati e tracciabilità), notifica `#strlotti`.

### v300 — 10/12/2026 — Viste personalizzate (schema 184)

- lib/viste.php (nuovo):
  - `viste_tabelle` (`viste`, `viste_ruoli`); `vista_controlla` (`VISTE_VIETATE`, segnaposti), `vista_esegui` (valori messi dal server, `dbs_esegui`), `viste_catalogo` (information_schema e ricerca nel codice);
  - API `viste_admin`, `vista_salva`, `vista_elimina`, `vista_prova`, `viste_mie`, `vista_apri`.
- JS: pagina `viste`, `vistaBtn` (cantiere, prestazione, fornitore), scheda «Viste» in Database.

### v299 — 10/12/2026 — Voci di sicurezza degli schemi (schema 183)

- lib/segn_materiale.php: `sgv_tabelle` (`str_segn_voci`: schema, listino, voce, quantità, per ora); API `sgv_dati`, `sgv_salva`, `prest_voci_segn` (`ob_listino`, `ob_ore`).
- JS: `sgvDlg`, pulsante `pslVoci` nelle lavorazioni eseguite.

### v298 — 10/12/2026 — Parametri generali (schema 182)

- lib/parametri.php (nuovo):
  - `PARAMETRI` e `param_tutti`/`param`/`param_strade` (impostazione `param_div_<id>`);
  - `param_tb_punto`, `param_tb_controlla` (chiamata dall'app prima di `tb_registra`);
  - `soste_giorno` (vuoti fra i viaggi di `str_gps` dello stesso mezzo), `soste_poi` (una richiesta Overpass per i punti nuovi, cache `str_soste_poi`);
  - API `param_dati`, `param_salva` (amministratore), `cr_soste` (control room).
- `cr_verifica`: `soste` (parametro attivo). JS: pagina Parametri generali, `crSoste`.

### v297 — 10/12/2026 — Articoli della segnaletica

- aggiorna.php `segn_articoli_crea`:
  - articoli nella famiglia 10.32 (tipologia e divisioni dell'articolo di riferimento), immagine come allegato `art_tecnica`;
  - abbinamenti e distinte (`sgm_proposta`) degli schemi senza distinta.
- strumenti/segnaletica_cartelli: immagini ritagliate e script di carico.
- `sgm_proposta`: gli abbinamenti dello schema si sommano a quelli generali.

### v296 — 10/12/2026 — Segnaletica nel materiale (schema 181)

- lib/segn_materiale.php (nuovo):
  - `sgm_tabelle`: `articoli.segnaletica`, `str_segn_distinta`, `str_segn_elem_art`, `str_prog_segn_var`;
  - `sgm_proposta` dalla catena; `sgm_squadre` (distinta degli schemi più le differenze della squadra); `sgm_righe_rm`;
  - API `sgm_dati`, `sgm_distinta_salva`, `sgm_abbinamenti_salva`, `prog_segn_var_salva`, `md_riga_furgone` (riga chiusa con nota «Già sul furgone»).
- `sq_rmag_genera`: righe di segnaletica nella RM; le righe «già sul furgone» restano chiuse quando la RM si riscrive. `sq_squadre_json`: `segnMat`.
- `md_prestazione_documenti`: la lista di rientro esclude la segnaletica. `md_json`: `segnaletica` sulle righe. `md_stampa`: sezione a parte.
- aggiorna.php: `segn_doc_leggi` (solo allegati `str_segn`), per ricavare le figure dal Disciplinare.

### v295 — 10/12/2026 — Programma giornaliero (schema 180)

- lib/giornaliero.php (nuovo):
  - `pgg_tabelle`: `str_attuativi.tipologia`;
  - `pgg_righe` da `sq_squadre_json`, con stati provvisoria, validata e presa e il filtro `sq_prog_filtro`;
  - `pgg_giorno_prima`, `pgg_referenti`;
  - `pgg_xlsx` dal modello lib/modelli/programma_giornaliero.xlsx: righe del modello ricomposte, celle unite, convalide, tabelle `Programmate` ed `Eseguite`, totali con formula e valore;
  - `pgg_api`: `prog_giornaliero` (GET), `prog_giornaliero_xlsx`, `prog_giornaliero_invia`.
- api.php: `tipologia` in `str_contratto_salva` (solo attuativi) e nell'elenco dei contratti. JS: `pgGgApri`, campo Tipologia nell'attuativo.

### v294 — 09/12/2026 — Spostamento dei costi tra prestazioni (schema 179)

- lib/prestazioni.php.
  - `pr_tabelle`: `str_prest_spostamenti`.
  - `pr_sposta`: transazione con `FOR UPDATE` sulle due prestazioni, controllo delle versioni; unione per riferimento (persona, mezzo, attrezzatura) o per articolo, origine, mezzo, fornitore, costo, U.M. e descrizione; ore del personale in `ore_registro` (`pr_quantita`); avvisi della persona e abilitazioni con la data della destinazione.
  - `pr_dopo`: `pr_ore_da_dip`, versione +1, `md_prestazione_documenti` (SF e LR → `an_doc`), `pr_cont_coerente` (chiavi di `str_cont_costi` come in `str_costi_cantiere`, con `str_ore_scelte`), `an_ribalto_esegui` per i tipi già ribaltati nei mesi.
  - `pr_sposta_ammessa`: `an_chiuso_fino` e `str_cont_giorni`.
  - `pr_sposta_annulla`: ripristina la fotografia (righe e `ore_registro` con gli stessi id), poi `pr_dopo`; riallinea le versioni degli spostamenti precedenti rimasti validi.
- api.php: `pr_sposta_dati`, `pr_sposta_dest` (GET), `pr_sposta`, `pr_sposta_annulla` (permesso `str_prestazioni` M). JS: `psSposta`.

### v293 — 09/12/2026 — Stampa della prestazione

- lib/prestazioni.php (nuovo): `pr_stampa` (pagina HTML, `?costi=1` per prezzi e importi), `pr_allegati` (allegati `str_prest` più le foto «pre» `str_prog` della squadra collegata da `md_teste.squadra_id`), `pr_foto` (serve una foto solo se appartiene alla prestazione visibile).
- api.php: `str_prest_stampa`, `str_prest_foto` (permesso `str_prestazioni`). JS: pulsante nella scheda della prestazione.

### v292 — 09/12/2026 — Centri dallo storico in produzione

- lib/centri.php: `ce_storico_esegui` (usata dall'anagrafica e da aggiorna.php `ce_storico`). Dati: 5 centri, 2.814 cantieri.

### v291 — 09/12/2026 — Compagni per il preposto, limitazioni, centri di esercizio, invio per centro, squadre compatte (schema 178, app 1.24.0)

- lib/centri.php (nuovo).
  - `str_centri`, `cantieri_strade.centro_id` (anche in `v_cantieri_strade`, `CANT_EXT`), `str_prog_squadre.senza_siv` (vista rigenerata). Contatti `tipo = 'centro'`; nuovo scopo `programmazione` in `SCOPI_CONTATTO`.
  - `ce_storico` / `ce_storico_applica`: DT dall'accordo quadro (`ce_dt`) e numero dal `sto_cont_odl.centro`.
  - `ce_invio_gruppi` e `prog_ce_invio` (anteprima e invio, segna `siv_richiesta_il`, `sg_log`); `ce_non_programmati` (calendario `sq_impegni` e ferie `pers_ferie_giorni`); `prog_senza_siv`.
- `prog_valida`: `senza_siv` salta la provvisoria.
- lib/squadre.php.
  - `sq_limitazioni`: ultima visita valida e ODS non precedenti, solo testo.
  - `sq_compagni`: visita per data, documenti dei gruppi Formazione, Abilitazioni, Guida e Permessi a manovre, non sensibili.
  - Squadra con `centro` e `senzaSiv`.
- `prog_dati`: `limitazioni` su dipendenti e membri; il testo solo con `str_programma` M, altrimenti «1».
- lib/app.php: `compagni`, `compagniDal`, `compagniFino` solo per preposto o preposto segnaletica, dal giorno prima alla fine, senza prestazione. App: `compagniHtml`, `compagniPulisci` (allo sblocco, su `prog:*` e `stato`).
- JS.
  - `pgEspansa` / `pgSqCompatta` (`P.esp`; la squadra nuova si apre), `pgLimTit`, `pgCeApri`, `pgNonProgTesto`, conferma su `data-pgrit`.
  - Anagrafica `strcentri` (`ceApri`, `ceRender`, contatti, creazione dallo storico); campo centro nella scheda del cantiere (`ce_lista`).

### v290 — 09/12/2026 — Cerchietti degli schemi modificabili

- JS: `czPosMk` (cerchietto con `data-czposm`, ✕ sul selezionato), `czPosSet`, `czPosRidisegna`; trascinamento con pointerdown/move/up (sotto 5 px = scelta) e «Togli tutti i punti» (`data-czposall`, con conferma). Il clic sul cerchietto non piazza più un punto nuovo.

### v289 — 09/12/2026 — Testi della testata

- JS: `czPropHtml`, messaggio di `sg_punti` e note dei punti: «ultima freccia della testata» al posto di «inizio del cantiere (testata)». Solo testi.

### v288 — 09/12/2026 — Titoli dei gruppi nei menu configurabili

- `menu_cfg` con chiavi `t:<id>`: etichetta = titolo, padre = menu, ordine = posizione tra le voci (nessuna colonna nuova).
- `menuApplica`: se il menu ha titoli `t:` li usa al posto delle sezioni del menu di base.
- Editor (`mceCarica`/`mceRender`/`mceVoci`): titoli come elementi trascinabili (`E.T`), «+ Titolo», ✕. Al primo caricamento genera i titoli di base dove cambia la sezione. Non vanno nelle voci dirette né tra le nascoste.

### v287 — 09/12/2026 — Preposto segnaletica bloccante

- `prog_valida`: errore se manca un membro con `preposto_segnaletica` (quando il ruolo è richiesto in `sq_ruoli`). `sq_squadre_json`: «manca: preposto segnaletica» con livello errore.

### v286 — 09/12/2026 — Bozze delle visite, urgenza dei rapportini, funzione dei mezzi (schema 177, app 1.23.0)

- Visite: `vs_salva` con `bozza`.
  - In bozza niente controlli di completezza, niente numero (`numero` NULL, `vs_rif` → «Bozza id»), niente azioni, anomalie o avvisi.
  - Diventando definitiva prende il numero dell'anno. Una visita definitiva non torna bozza.
  - Statistiche, copertura e conteggio delle visite in squadra solo sulle definitive.
- App 1.23.0: bozze locali `vsBozza:<bid>` (migrazione della vecchia `vsBozza`), elenco con riprendi/elimina, «Invia come bozza» (`bozza: 1` nella coda).
- Programmazione.
  - `pg_cantiere_json` (tipo, fine prevista) e `pg_urg_giorni` / `pg_urg_tipi`; `pg_urgenza_salva`.
  - `prog_dati` propone anche i rapportini con `prev_fine` entro i giorni.
  - JS `pgUrg` / `pgUrgOrd`: colore, ordine e filtro.
- Ruoli: `preposto_segnaletica` in `SQ_RUOLI_BASE` (documento `segnaletica_di_preposto`, richiesto, unico); `sq_177` lo aggiunge ai ruoli salvati.
- Mezzi in squadra.
  - `str_prog_risorse.funzione` (`SQ_FUNZIONI_MEZZO`), `prog_risorsa_funzione`, copiata con la squadra.
  - Nella risorsa: `funzione`, `portata`, `gancio`, `massaRim`; avviso per l'attenuatore senza gancio.
  - Anagrafica: tipo di campo `b` (sì/no/non indicato) per `gancio_traino`; `massa_rimorchiabile` numerico.
- Luogo: `pgGeoDentro` considera interno l'elenco con ricerca aperto da un campo del luogo (focusout e salvataggio ritardato).
- Etichette: orario SIV, corsia da chiudere (anche `SG_GRUPPI['chiuse']`).

### v285 — 09/12/2026 — Scheda dei contratti senza «Cantieri collegati»

- JS `renderStrNodoEd`: tolti il blocco «Cantieri collegati» (fino a 200 link `data-kgo`) e il calcolo `cant`. Resta il riepilogo con `nCantieri` e `stimato`.

### v284 — 09/12/2026 — Elenchi prezzi della cartella 150 sugli accordi quadro

- aggiorna.php: `ep_elenco` (per ogni AQ e attuativo, i file di `ep_file` con percorso, dimensione e data) ed `ep_carica` (`str_importa_listino` con `mantieniDescrizioni` e collegamento per id; scrive nel registro).
- lib/elenchi.php: `ep_file` fino a 200 file per contratto (prima 40).
- strumenti/elenchi_cartella150: lettura fuori dal programma.
  - `estrai.py`: estrae il testo dei p7m (anche doppi, riconosciuti dal contenuto) con `pdftotext -layout`, e degli xlsx con openpyxl.
  - `an.php`: applica `ep_analizza`.
  - `p2.py`: lettore per gli impaginati ANAS/ASPI (codice, descrizione su più righe, riga «U.M. prezzo»), per OS10 con sottovoci a) b) c), per le tabelle CER (codice prestazione + CER) e per i prezzi «€. 60.819.=».
  - `agg.py`: sceglie per ogni file il lettore con più voci valide. Scarta i codici di sei cifre senza CER (abbinamento sbagliato di `ep_analizza` nelle tabelle CER) e i codici corti.
  - `fin.py`: unisce per contratto (il file più recente vince), separa gli EPU di progetto PI0xxx sugli attuativi ed esclude i formati non affidabili.
- Dati: listini 4–43 (33 AQ, 7 attuativi), circa 29.800 righe di listino. Integrità: 105 controlli tutti superati.

### v280 — 09/12/2026 — 📎 apribile nelle righe dei documenti

- JS: pulsante `data-allvedi="tipo|id"` nelle righe dei documenti del personale (str_dipdoc) e dei mezzi (str_mezzodoc); gestore unico: `all_elenco`, un file si apre con `urlAll`, più file in un dialog con `listaAllegati` (sola lettura). Permessi invariati (quelli di all_elenco).

### v283 — 09/12/2026 — Elenchi prezzi (anticipo fase 6) e prestazioni

- lib/elenchi.php: `ep_analizza` (righe a celle → voci: codice `ep_codice`, prezzo `ep_num` dall'ultima cella numerica con decimali o €, U.M. `EP_UM`, capitoli senza prezzo premessi alle sottovoci, righe di continuazione), `ep_righe_testo` (testo dell'agente: tabulazioni o 2+ spazi), `ep_file` (file con EP_NOME nella cartella del contratto, con stato e voci), `ep_da_leggere` (priorità in `txt_ordine`, maxPagine 200 e 1,5 M caratteri), `ep_contratto`, `ep_anteprima`, `ep_importa` (`str_importa_listino` con `mantieniDescrizioni` e collegamento per id). API GET ep_contratto, POST ep_anteprima, ep_importa. JS `epScheda` (#stEp).
- lib/strade.php `str_importa_listino`: `mantieniDescrizioni`, `collega` anche per id.
- api.php `str_dati`: firma (conteggi e ultime modifiche di cantieri, contratti, clienti, fornitori, contatti, allegati, listini, registro, storico) → `invariato`; compattazione dei valori vuoti con `defCantieri`/`defContratti` rimessi da `strCarica`.
- lib/testi.php: `txt_contratto_cartella` con memoria ricorsiva; agente 1.7.1 (`testo_xlsx` con celle vuote `<c .../>` e spazi normalizzati; maxPagine/maxCaratteri per file).

### v279 — 09/12/2026 — IA: workspace e prova del collegamento

- lib/ia.php: `ia_intestazioni($k, $json)` (aggiunge `anthropic-workspace-id` se c'è l'impostazione `ia_workspace`), usata da `ia_chiama`; `ia_prova()` (GET /v1/models, confronto con i modelli impostati); `ia_salva` accetta `workspace` (wrkspc_…); `ia_dati` restituisce `workspace`. API POST `ia_prova` (amministratore). aggiorna.php `ia_diagnosi`.
- JS: campo «ID del workspace», pulsante «🔌 Prova il collegamento», riquadro informativo del collegamento IA aggiornato.

### v278 — 09/12/2026 — Simulazione SOA (fase 5 passo 4) e riserve passo 3

- lib/qualifica.php: `QUA_REGOLE` (anni 15, 90%, 40/55/65%, cifra 100%, VIII convenzionale 20.658.000; impostazione `qua_regole`), `qua_simulazione($az, $rif)` (righe dei CEL nel periodo, pro rata per i lavori iniziati prima, classifica raggiungibile, successiva con quanto manca, cifra d'affari minima). API GET qua_simulazione, POST qua_regole_salva (admin).
- lib/riserve.php (schema 176, `ris_scarti`): `RIS_CALCOLO` (impostazione `ris_calcolo`), `ris_proposte` (sospensioni con ripresa o in corso, soglie art. 121 c. 5, calcolo a/b/c; consegna oltre `consegna_giorni` o 45), `ris_consistenza` (ultimo giorno con documenti prestazione dei cantieri del contratto, `str_costi_cantiere`), `ris_proposta_decidi` (bozza con `ris_salva` e calcolo nelle note, o scarto). API GET ris_proposte, POST ris_proposta_decidi, ris_calcolo_salva (admin). RIS_RIF['esplicare'] corretto.
- JS: `quaSimula`, `risProposte`; parametri del calcolo nel tab «Giorni e soglie»; voci in «Da fare».

### v277 — 09/12/2026 — Lettura dei documenti (fase 3b, passi 2–3)

- lib/testi.php (schema 175, `txt_tabelle` dopo qua_tabelle): `arc_testi` (PK file_id → arc_file, stato CHECK, testo MEDIUMBLOB gzcompress, svuotato dopo TXT_GIORNI=45), `arc_estratti` (chiave unica hash, file_id, posizione_id, aq_id/att_id XOR, tipo, valore, dati JSON, frase, origine regole|ia, stato proposta|usata|scartata).
- `txt_contratto_cartella` (contratto risalendo l'albero), `txt_cartella_da_leggere` (impostazione `txt_sezioni`, di base D,L,F; I_ con «verbal»), `txt_ordine` (un file per impronta, ≤ 60 MB, contratti collegati, i più recenti), `txt_lotto` (salva ed estrae), `txt_estrai` (TXT_DOC, TXT_CAMPI, date numeriche e in lettere, CEL per riga), `txt_estrai_file` (per ogni contratto; CIG/CUP solo se il contratto non li ha), `txt_decidi` (applica: CIG/CUP vuoti, campi str_appalto vuoti, riga del CEL con evento creato se manca; eventi e riserve dalla finestra), `txt_ia` (punto IA `doc_dati`, frase verificata nel testo), `txt_rileggi`, `txt_stato`.
- prjc_sync: fasi `txt_ordine`, `txt_lotto`; `prj_ordine` per l'agente dedicato con `testi` (esegui, ocr). API: GET txt_contratto, txt_stato; POST txt_decidi, txt_ia, txt_rileggi, txt_impostazioni (admin). `ctr_note` con `testi`.
- Agente 1.7.0: `apri_p7m` (DER senza librerie), `testo_pdf` (pypdf 5.1.0 in prj_pypdf.zip), `testo_docx`, `testo_xlsx`, `ocr` (prj_ocr.ps1: Windows.Data.Pdf + Windows.Media.Ocr, copia temporanea in stato\), `testi()` con lock e tempo massimo. Pacchetto dell'agente dedicato con pypdf e prj_ocr.ps1.
- JS: `txtLettura` (tab dell'archivio), `txtScheda` (#stTxt), `TXT_INFO`. Rinominato il pulsante «Note operative» in «Da fare».

### v276 — 09/12/2026 — Qualificazione SOA (fase 5)

- lib/qualifica.php (schema 174, `qua_tabelle` dopo ris_tabelle): `soa_attestazioni` (unique azienda+numero), `soa_att_categorie` (PK attestazione+soa, FK soa_categorie/soa_classifiche), `cel_righe` (FK flu_eventi CASCADE, quota CHECK 0–100). Corrente = ultima per rilascio. `qua_scadenze` (parametri `qua_parametri`: verifica_anticipo, rinnovo_anticipo), `qua_promemoria` da `flu_promemoria` (flu_invii passo 'soa'). `qua_cel` (CEL = flu_eventi 'cel'; senzaCel: AQ senza attuativi e attuativi conclusi/scaduti senza CEL proprio o collegato). `qua_riepilogo`: cert per anno di fine; cont dai SAL con importo, ripartito per contratto_qualifiche.importo (attuativo eredita dall'AQ), altrimenti alla prevalente.
- API: GET qua_dati; POST qua_attestazione_salva, qua_cel_riga_salva, qua_cel_riga_elimina, qua_parametri_salva (admin), ris_categorie_salva (admin). Allegati `soa_att` (STR_ALLEGATI). aggiorna.php: `soa_carica`.
- `ANAC_GRUPPO_BASE` + Consorzio Stabile 3 Emme (06934780963). `ctr_note` con `soa`.
- JS: `quaApri/quaRender/quaAttDlg/quaRigaDlg` (#strsoa); categorie riserve nel tab parametri.
- Dati: attestazioni 56443AL/17/00 e 58776/17/00 caricate con `soa_carica`.

### v275 — 09/12/2026 — Società del gruppo (ANAC)

- lib/anac.php: `ANAC_GRUPPO_BASE`, `anac_gruppo()` (impostazione `anac_gruppo`, JSON [cf, nome]), `anac_del_gruppo()` (codice fiscale o nome con «IGSA»), `anac_gruppo_salva()`; `anac_dati` restituisce `gruppoSocieta` e per contratto `gruppo` (denominazione e ruolo). API POST `anac_gruppo_salva` (admin).

### v274 — 09/12/2026 — Riserve (fase 4) e proposte di eventi dai nomi dei file (fase 3b passo 1)

- lib/riserve.php (schema 173, `ris_tabelle` in riorganizza dopo arc/flu): `ris_categorie` (codice PK), `ris_riserve` (aq_id/att_id XOR, numero, categoria FK, fatto, evento_id FK flu_eventi SET NULL, esito CHECK, importo_riconosciuto), `ris_iscrizioni` (riserva FK CASCADE, data, atto CHECK, evento_id, importo, da_esplicare/esplicata_il, arc_posizione_id). Stato e importo attuale derivati (`ris_carica`), non salvati.
- `ris_scadenze`: iscrivere (bozza), esplicare (iscrizione da_esplicare senza esplicata_il + `esplicazione_giorni`), sal (ultimo SAL dopo l'ultima iscrizione non collegato), conto_finale (+`conto_finale_giorni`). `ris_bonario`: somma delle aperte / importo del contratto vs soglie. Parametri in impostazioni `ris_parametri`.
- `ris_promemoria` chiamata da `flu_promemoria` (flu_invii, passo 'riserva', chiave `ris|…`), notifica a «contratti» quando mancano ≤ 3 giorni.
- Permesso `str_riserve` (sezione, area Contratti; titolare M). API: GET ris_elenco, ris_contratto; POST ris_salva, ris_iscrizione_salva, ris_elimina, ris_parametri_salva (admin). flu_scadenze restituisce anche `riserve`; ctr_note anche `riserve`.
- `flu_proposte_file($t,$id)` (FLU_DA_NOME): file della cartella del contratto, esclusi sezioni A/B/H/N e nomi con subappalto, liberatoria, registro, fattura, riserva…; data = ultima data del nome (stesso separatore; anno a 2 cifre: con i punti g.m.a, altrimenti a-m-g se plausibile); scarta eventi già registrati e file già collegati. In flu_eventi come `proposte`.
- JS: `risApri/risRender` (#strriserve), `risScheda` (#stRis), `risDlg`, `risIscrDlg`, `RIS_TERMINI`; proposte in `fluScheda` (`data-flupf`).
- Dati: aggiudicatari ANAC caricati con anac_carica (183 righe, 106 CIG).

### v273 — 09/12/2026 — Tolte IO-02.1 e IO-02.2

- lib/docaz_io.php: tolte le voci IO-02.1, IO-02.2 e le funzioni `docaz_ind_io021`/`docaz_ind_io022`. Nessuna riga in docaz_testi/docaz_revisioni da togliere.

### v272 — 09/12/2026 — Note operative dei contratti

- `ctr_note($az)` in lib/flusso.php, endpoint GET `ctr_note` (permesso str_contratti): conteggi da arc_posizioni/arc_giri, `arc_da_collegare`, `anac_dati`, str_appalto (autorizzazione_fatturare sugli AQ Autostrade), contatti str_aq, flu_modelli non approvati, impostazione flu_destinatari, contratti in corso senza flu_eventi, `flu_scadenze`.
- JS `ctrNoteOp()` (dialog #ctrNoteDlg, apertura con `data-ctrnote`), stesso schema di `contNoteOp`. Nessuna modifica allo schema.

### v271 — 09/12/2026 — Versione di app.js nella pagina

- index.html: `assets/app.js?v=v271` (era fermo a v262 dalla v263: `versioneControlla` ricaricava ogni pagina nuova una volta e la ricarica perdeva `#strdip/…`). deploy/pubblica.py: `scrivi` si ferma se `VERSIONE_WEB` e `?v=` di index.html non coincidono.

### v270 — 09/12/2026 — Istruzioni operative IO-02.1 e IO-02.2

- lib/docaz_io.php: `IO-02.1` e `IO-02.2` sotto `PR-02`, indicatori `docaz_ind_io021` (file nell'indice, contratti con SOA, senza CIG) e `docaz_ind_io022` (passi aperti e scaduti, modelli da approvare, solleciti inviati).

### v269 — 09/12/2026 — Flusso esecutivo (schema 172)

- lib/flusso.php (nuovo, `flu_`):
  - tabelle `flu_passi`, `flu_regole`, `flu_modelli` (per azienda, approvazione), `flu_eventi` (contratto, evento, data, numero, importo, `sal_id`, allegato, posizione della cartella 150, documento del motore), `flu_invii` (`chiave` unica per regola e scadenza, collegamento alla PEC);
  - `str_appalto.autorizzazione_fatturare` (anche in `APL_CAMPI`);
  - `flu_scadenze` (calcolo con eredità dall'accordo quadro), `flu_promemoria` (una volta al giorno: cron e richiesta `notifiche`), `flu_lettera` (segnaposto, solo modelli approvati), `flu_prepara`, `flu_evento_salva`, `flu_file_contratto`.
- lib/pec.php: `pec_invia` con `fluInvio` segna il sollecito inviato. lib/cron.php: `flu_promemoria(true)`.
- api.php: `flu_scadenze`, `flu_eventi`, `flu_file`, `flu_evento_salva`, `flu_evento_elimina`, `flu_lettera`, `flu_config`, `flu_config_salva` (admin), `flu_modello_salva` (approvazione e cancellazione solo admin).
- assets/app.js: pagina `strscadctr` (`fluApri`), riquadro `fluScheda` nella scheda AQ/attuativo, bozza della PEC aperta in `pecApri` (`S.pecBozza`).

### v268 — 09/12/2026 — Dati ANAC: natura non SOA, CPV prevalente, caricamento dal server

- lib/anac.php: `ANAC_NON_SOA` e campo `natura` in `anac_dati`; per il tipo `cig` riga con `flag_prevalente`. assets/app.js: colonna `flag_prevalente` letta, «parte non SOA» in pagina.
- aggiorna.php: azioni `anac_carica` (stessa funzione della pagina) e `anac_stato` (conteggi delle proposte).

### v267 — 09/12/2026 — Prova del collegamento ad ANAC

- lib/anac.php: `anac_prova` (cURL con nome del programma dichiarato, due URL pubblici di dati.anticorruzione.it, riconosce il rifiuto «Request Rejected» ed elenca le risorse se il catalogo risponde in JSON; nessun salvataggio, solo `registro`). api.php: `anac_prova` (admin). assets/app.js: riquadro «Collegamento automatico» nella pagina `stranac`.

### v266 — 09/12/2026 — Dati aperti di ANAC per i CIG dei contratti (schema 171)

- lib/anac.php (nuovo):
  - `anac_tabelle`: `anac_cig`, `anac_categorie`, `anac_aggiudicatari` (solo i nostri CIG), registro `anac_file`; voce di menu `stranac`;
  - `anac_carica` (sostituisce per CIG), `anac_dati` (normalizzazione delle categorie con `anac_soa`, ruolo da P/S o PREVALENTE/SCORPORABILE, CPV per le prime 8 cifre; stato per SOA e CPV rispetto alle righe proprie o a quelle dell'accordo quadro);
  - `anac_applica` (prima gli accordi quadro, poi gli attuativi ricalcolati; solo dove mancano righe proprie).
- api.php: `anac_dati`, `anac_cig`, `anac_carica`, `anac_applica`.
- assets/app.js: pagina `stranac`, `COLL_INFO.anac`; lettore CSV a flusso nel browser (`anacLeggi`: separatore dalla prima riga, virgolette anche a cavallo dei pezzi, tipo di file dalle intestazioni). Zip letto senza estrarlo (`anacFlusso`: dimensione dall'intestazione o dalla directory centrale, `DecompressionStream`). Prova: 300.000 righe in circa un secondo.
- aggiorna.php: azione `cpv_importa` (vocabolario CPV caricato dal file ufficiale).

### v265 — 09/12/2026 — Agente dedicato alla cartella 150_Cantieri (agente 1.6.1)

- lib/modelli/prj_agente.py 1.6.1: voce `project = no` (`PROJECT`): ordine con `&arc=solo`, niente Project né Titano; `arc_inizio` con `solo`.
- lib/archivio.php: `arc_ordine($agente, $solo)`. L'agente dedicato si registra in `impostazioni.arc_agente` e gli altri ricevono `esegui=false`. Origine `continua` finché l'ultima scansione ha `da_leggere > 0`, è di un altro agente o c'è l'elenco completo. `arc_inizio` rifiuta gli altri agenti (409). `arc_fine` non chiede il riallineamento durante un elenco completo non finito. `arc_impostazioni`: `liberaAgente`.
- lib/prjsync.php: `prj_ordine($agente, $soloArchivio)`; `prj_pacchetto($soloArchivio)` con il .ini dedicato e l'installatore con cartella e nome dell'operazione propri. lib/modelli/prj_installa.ps1: parametro `$Nome`, prova `--archivio --ore 0.1` e controllo della cartella per l'agente dedicato.
- api.php: `prjc_agente_scarica&solo=archivio`. assets/app.js: riquadro «PC che fa la scansione» nella scheda Scansione; spiegazione nel riquadro informativo.

### v264 — 09/12/2026 — Dati del contratto d'appalto, SOA e CPV (schema 170)

- lib/appalto.php (nuovo, prefisso `apl_`):
  - `apl_tabelle`: `soa_categorie` (52 categorie, `APL_SOA`), `soa_classifiche` (`APL_CLASSIFICHE`, importi dell'art. 2 c. 4 dell'allegato II.12), `cpv` (codice «NNNNNNNN-N», descrizione italiana);
  - `contratto_qualifiche` (AQ o attuativo, SOA o CPV, ruolo, importo, classifica; CHECK su contratto e tipo; FK a cascata con il contratto);
  - `str_appalto` (un record per AQ o attuativo, colonne da `APL_CAMPI`, FK a cascata, capo cantiere con FK SET NULL).
  - `apl_dati` (per l'attuativo anche valori, qualifiche e contatti dell'accordo quadro), `apl_salva` (validazione per tipo di campo, una prevalente e un principale, SAL a importo o a periodo, poi una transazione), `apl_cpv_cerca`, `apl_cpv_importa` (a blocchi, solo aggiunte e aggiornamenti).
  - Figure nella tabella `contatti` (tipo `str_aq` / `str_att`), cancellate con il contratto in `str_contratto_elimina`.
- api.php: `apl_dati`, `apl_salva` (`str_contratti` M), `cpv_cerca`, `cpv_importa` (admin). assets/app.js: riquadro `aplScheda`/`aplRender` nella scheda AQ/attuativo; lettura del file CPV con SheetJS (colonne CODE e IT).
- lib/archivio.php: `ARC_ORARIO` con più orari (`20:30,23:30,02:30`); `arc_ordine` sceglie l'orario passato più vicino. aggiorna.php: azione `archivio_stato` (solo conteggi e registro delle scansioni).

### v263 — 09/12/2026 — Indice della cartella 150_Cantieri (schema 169, agente 1.6.0)

- lib/archivio.php (nuovo):
  - `arc_tabelle` (schema 169): `arc_cartelle` (albero, nome binario, `aq_id`/`att_id` con FK SET NULL, `manuale`), `arc_file` (impronta SHA-256 BINARY(32) unica, dimensione, `voci_zip`), `arc_posizioni` (cartella, nome, file, data, `giro`), `arc_zip` (al massimo 2000 voci per zip), `arc_sezioni` (lettera, nome, attesa su AQ e attuativo), `arc_giri`; voce di menu `strarchivio` nei menu personalizzati dopo `strcontratti`.
  - Agente: `arc_ordine` (dentro `prj_ordine`: scansione alle 20:30 entro 6 ore o su richiesta; `tutto` se `arc_riallinea`; `oreMax` 2,5 la sera, 1 su richiesta; chiude le scansioni aperte da più di 4 ore), `arc_inizio` (chiude la scansione rimasta aperta dello stesso agente), `arc_lotto` (upsert per impronta e posizione, elimina), `arc_fine` (con `tutto` completo toglie le posizioni non viste; pulisce file e cartelle vuote; confronta il conteggio con l'agente e chiede l'elenco completo se diverso; `arc_regole`).
  - `arc_regole`: cartella «NNN.MMM…» → attuativo NNNMMM000000, «NNN.000…» → accordo quadro, solo se il codice è unico; le cartelle `manuale` non si toccano.
  - Calcoli in memoria sull'albero (`arc_albero`, `arc_percorso`, `arc_coll`, `arc_sez`, `arc_sotto`): collegamento e sezione ereditati, niente colonne derivate.
  - Pagina: `arc_dati`, `arc_cerca` (parole su nome del file o cartelle, sezione, contratto, tipo, periodo; 500 righe), `arc_mancanti`, `arc_contratto`, `arc_da_collegare` (proposte da CIG e codice del committente nel percorso), `arc_collega`, `arc_doppioni`, `arc_zip_voci`, `arc_impostazioni`.
- api.php: `prjc_sync` fasi `arc_inizio`, `arc_lotto`, `arc_fine`; `arc_*` con `str_contratti` (L, collegamento M; impostazioni solo admin).
- lib/modelli/prj_agente.py 1.6.0: `archivio()` (voce `archivio` nel .ini, `--archivio [--ore N]`, stato in `stato\archivio.json` salvato ogni 5 minuti, spostamenti riconosciuti da nome, dimensione e data, nessuna cancellazione sotto le cartelle non lette o se vede meno della metà dei file, elenco dello zip con `zipfile`). Il PC senza la voce `archivio` non fa la scansione. `prj_pacchetto` scrive la voce nel .ini.
- lib/collegamenti.php: collegamento `archivio` (avvisi). assets/app.js: pagina `strarchivio` (`arcApri`, schede Cerca, Documenti mancanti, Cartelle da collegare, Doppioni, Scansione), `COLL_INFO.archivio`, riquadro nella scheda AQ/attuativo (`arcScheda`).
- Prova locale sull'elenco reale: 326.886 file in 41.799 cartelle (i file di sistema esclusi), invio in 48 secondi, 313 cartelle collegate dalla regola, risposte della pagina sotto 0,6 secondi.

### v262 — 09/12/2026 — Migrazione a Odoo, fase 3c

- lib/odoomig.php:
  - fasi `imposte_conti` (`om_conti_iva`: conti IVA e di integrazione di Project per codice e lato; ripartizioni delle imposte su quei conti);
  - `fatture` (`om_fattura`: tipo di fattura dalla causale, aliquote abbinate alle righe anche con più codici IVA; `om_confronta_righe`; gruppi di 25, `invoice_origin` = «Project <id>» per riprendere i giri interrotti, a tempo entro 35 secondi, ripiego una per una);
  - `apertura_partite` (righe `[Panno/num]` dallo scadenzario solo se il totale coincide al centesimo con il saldo);
  - `abbinamenti` (`reconcile` per soggetto, conto e partita);
  - `pulizia` (fatture senza corrispondenza, registrazioni non riconosciute, scritture da ricreare).

### v261 — 09/12/2026 — Migrazione a Odoo, fase 3b

- lib/odoomig.php:
  - fase `movimenti`: scritture `entry` dalla copia di prima nota (`teste` e `righe`), a gruppi di 25 con `action_post` e ripiego una per una, `OM_MAX` testate per giro, corrispondenza in `odoo_mig_rif` tipo `mov`;
  - apertura unica dalle registrazioni BA nel giornale APE, senza conti 05;
  - `om_quadrature` legge i totali di Odoo con `read_group` di Odoo 20 (dominio, raggruppamento, aggregati) e aggiunge `odoo`, `diff` per conto.
- aggiorna.php: `om_esegui` con `fase=quadra`. assets/app.js: colonna «Saldo in Odoo» e stato delle quadrature.

### v260 — 09/12/2026 — Migrazione a Odoo, fase 3a (schema 168)

- lib/odoomig.php:
  - `om_168` (`odoo_mig_rif`: id di Odoo per database, tipo, codice) e `om_rif`, `om_rif_salva`;
  - `om_db_scrittura`, che rifiuta il database del collegamento normale;
  - `om_confermate` (con `OM_PROPOSTE` anche le proposte non toccate);
  - `om_indetraibile`: ripartizione con la quota indetraibile senza conto e fuori dalla liquidazione, fatture e note di credito in una scrittura;
  - `om_esegui`, con le fasi `conti`, `imposte` (usa, attiva o copia), `giornali`, `pagamenti`, `soggetti` (a gruppi di 40, ricollegamento per `ref`, ripiego senza codice fiscale o partita IVA, `OM_MAX` per giro);
  - api `om_esegui`.
- lib/odoo.php: nuovo tentativo su HTTP 429 (attesa crescente, fino a 6 volte).
- aggiorna.php: `om_esegui` (anche `fase=riepilogo`, `max`).
- assets/app.js: pulsante «Crea in Odoo di prova» ed esito dell'ultima esecuzione nella pagina Migrazione.

### v259 — 08/12/2026 — Migrazione a Odoo, fase 2 (schema 167)

- lib/odoomig.php:
  - `OM_PRJ` (campi e filtri di teste, righe, scadenze, agente minimo 1.5.1) e `om_167` (tipo `soggetto` nel vincolo, archivi attivi con chiave ID);
  - `om_saldi`, `om_piva_ok`, `om_soggetti` (raggruppamento per partita IVA o codice fiscale, controlli, saldo di apertura del partitario);
  - `om_quadrature` (apertura e movimenti 2026 per conto dall'archivio saldi, stato degli archivi); `om_dati` con `tipo=quadra`.
- lib/prjsync.php: `prj_proiezioni()` con la versione minima per tabella (`min`). lib/modelli/prj_agente.py 1.5.1: filtro `da`.
- assets/app.js:
  - scheda «Clienti e fornitori» e scheda «📊 Quadrature» (`omQuadraHtml`), Excel delle due schede;
  - testi informativi.

### v258 — 08/12/2026 — Migrazione a Odoo: tabelle di corrispondenza (schema 166)

- lib/odoomig.php (nuovo):
  - `om_tabelle` (`odoo_mig_mappa`: decisioni dell'amministrazione; le proposte si ricalcolano dalla copia di Project e da Odoo, nessuna copia);
  - `om_odoo` (database della migrazione: `odoo_mig_url`/`odoo_mig_db`, `$GLOBALS['ODOO_ALT']`);
  - `om_tipo_conto`, `om_conti`, `om_iva_proposta`, `om_iva`, `om_registri`, `om_pagamento_proposta` (controllo descrizione/dati), `om_pagamenti`, `om_stato`, `om_salva`, `om_riepilogo`, `om_api` (`om_dati`, `om_cfg`, `om_salva`).
- lib/odoo.php: `odoo_cfg` usa `ODOO_ALT` se impostato. aggiorna.php: `odoo_esplora` (solo metodi di lettura, url facoltativo *.odoo.com).
- assets/app.js: riquadro `omBox` nella pagina Odoo (`omApri`, `omCarica`, `omRender`, `omImpSel`, `omDescProp`, Excel).

### v257 — 08/12/2026 — Fornitore più conveniente e storico acquisti di Project (schema 165)

- lib/fornprezzi.php:
  - `FP_DOCRIG` (campi e filtro di docrig per l'agente), `fp_165` (colonne `prj_id`, `rif`, `um`, `quantita` di `forn_prezzi_project`, docrig attiva con chiave ID);
  - `fp_prj_netto` (sconti in cascata, solo euro), `fp_da_docrig` (incrementale da `prj_rec.aggiornato`, impostazione `fp_docrig_fatto`, righe cambiate riscritte ed eliminate tolte);
  - `fp_noti` (listino in vigore, altrimenti ultimo ricostruito entro `fp_mesi()`, impostazione `fp_mesi_confronto`, 24 di base), `fp_um_ok`, `fp_piu_bassi`, `fp_avviso_testo`.
- lib/prjsync.php: `prj_proiezioni()`. L'inventario manda `campi`/`filtro` solo agli agenti dalla 1.5.0, che li applicano; i più vecchi saltano docrig. A fine docrig si chiama `fp_da_docrig`.
- lib/modelli/prj_agente.py 1.5.0: `tenere`, `leggi(p, campi, filtro)`; la `proiezione` è salvata nello stato e, se cambia, si rimanda tutto.
- api.php:
  - `rda`: `prezziNoti` per riga, più `motivoPrezzo` e `mesiConfronto`;
  - `rda_piu_bassi`, e `rda_prezzi_controlla` su `invia_autorizzazione` (409 senza `motivoPrezzo`, evento `prezzo_piu_alto`);
  - `fp_confronto` (`md_of_righe`, `md_of_piu_bassi`, `md_of_noti`);
  - `md_salva` OF con conferma: motivo obbligatorio se ci sono prezzi più bassi, evento nella RdA;
  - `md_of_controlla` accetta un prezzo noto più basso di un altro fornitore entro quello autorizzato.
- lib/motore_doc.php: `md_proposta(..., $soloForn)` (ordine per fornitore dalla RdA).
- assets/app.js:
  - `fpAlt`, `fpAvvHtml`, `fpInfoHtml`, `fpDlg`;
  - `rdaFp`, `rdaFpScegli`, `rdaFpApplica`, `rdaFpBanner`, pulsanti `data-fpsc`, `data-fpap`, `data-rdgof`;
  - `mdFpCalc`, `mdFpAgg`, `mdFpApplica` (riquadro `mdFpBox`, `data-mdfp`), `mdSalva` con motivo;
  - testi informativi di Project e dei listini ricostruiti.
- lib/gastitano.php: versione minima per Titano fissa a 1.4.2.

### v256 — 08/12/2026 — Listini ricostruiti (schema 164)

- lib/fornprezzi.php (nuovo):
  - `fp_tabelle`: `forn_prezzi_project` (ultimi prezzi d'acquisto di Project per articolo e fornitore, storicizzati; primo riempimento da `articoli_ultimo_acquisto`);
  - `fp_vista`: vista `v_forn_prezzi`, unione delle righe di OF/DF/FF/CM in `md_righe` (escluse bozze, annullati, rifiutati; prezzo netto dello sconto) e di `forn_prezzi_project`, senza copiare i dati;
  - `fp_da_project` (chiamata dall'importazione degli articoli di Project in lib/prjimporta.php), `fp_storico`, `fp_ultimi`, `fp_ricostruito` (esclude gli articoli del listino ufficiale salvo `tutti`), `fp_prezzo`, `fp_fornitori`.
- api.php: `rda` → `codiciFornitore` con `ricostruito` {data, rif, fonte, n} quando non c'è listino ufficiale; nuova `lf_ricostruiti` (GET: fornitore, tutti, articolo → storico).
- assets/app.js: Listini fornitori a schede (`lfRenderRic`: riquadro informativo, fornitore, ricerca, confronto con l'ufficiale, storico, Excel); offerte della RdA con «📒 listino» / «🧩 ricostruito» e fornitori ordinati per prezzi noti.

### v255 — 08/12/2026 — Menu stabile

- assets/app.js:
  - `progVista(v)` sceglie il programma del menu tra quelli che hanno la voce: prima la divisione corrente, poi il programma attuale, poi l'amministrazione;
  - `menuProg()`: nelle pagine di amministrazione resta il menu della divisione;
  - `aggiornaMenu` mostra anche il gruppo dell'amministrazione a chi può amministrare.

  `progDi` resta per i permessi.
- index.html: pulsanti di amministrazione nel gruppo `grp amm` «🔐 Amministrazione ▾».

### v254 — 08/12/2026 — Persone della visita dall'anagrafica (schema 163)

- lib/visite.php: `vs_persone_tabella` (`vs_persone`); `vs_salva` separa le persone della squadra (assenti) da quelle aggiunte (presenti, fuori dalla squadra o visita libera, controllate sull'azienda) e le riscrive in `vs_persone`; `vs_scheda` le aggiunge alle persone con `aggiunta`; `vs_app_dati` restituisce `dipendenti`.
- assets/app.js: select `vsPeAdd` nella scheda della visita. app/app.js 1.22.0: `vsPersonaScegli` (persone e preposto), pulsanti `vpadd`, `vppsc`, `vppx`, `data-vpx`; sw `igsa-app-24`.

### v253 — 08/12/2026 — Documenti dei tipologici, scheda portale nell'app

- lib/ageinfo.php:
  - `agei_leggi` salva per le barriere il tipologico (`cat`) e in `documenti` quelli disponibili (`lanciaRecuperaDocExist.php`: TIF/PDF → scheda, MI_ → manuale, DIS_ → disegno);
  - `AGEI_DOC`;
  - `agei_doc` (solo tipologici e documenti della lettura salvata della squadra);
  - `agei_doc_scarica` (`/AGE/barriere_tif/<cat>.png|.pdf`, `/AGE/barriere_tif/MANUALI/MI_|DIS_<cat>.pdf`, nuovo accesso se la sessione è scaduta), con lo streaming senza salvataggio.
- api.php: `prog_age_doc`. lib/app.php: `app_portale` (GET lettura salvata, POST lettura dal portale), `app_allegato` tipo `portale`, `portale` in `app_prog`.
- aggiorna.php: `age_info_prova` con `doc`/`cat` (prova di scaricamento: tipo e dimensione), `age_esplora` con `b64`.
- assets/app.js: `AGE_DOC`, `pgAgeDocLink`. app/app.js 1.21.0: `portaleVista`, `AGE_DOC_APP`, pulsante `portale` in `sqVista`; sw `igsa-app-23`.

### v252 — 08/12/2026 — Schede della squadra, dati del portale per tipo di lavorazione (schema 162)

- lib/ageinfo.php (nuovo):
  - costanti `AGEI_LIVELLI`, `AGEI_TIPI`, `AGEI_NOMI`, `AGEI_CAMPI`, `AGEI_BARRIERE`, `AGEI_PROPOSTA`;
  - `agei_tabelle` (`str_tipi_lav_age`, `str_prog_age`, proposta iniziale per nome);
  - `agei_livelli_tipo`, `agei_squadra`, `agei_tratto` (km min/max di testata, lavoro e fine, almeno 200 m, firma), `agei_dati`, `agei_aggiorna`;
  - `agei_leggi`:
    - punti ogni 400 m (max 12) con `age_km_coord`;
    - `lanciaSearchGeneraleByCoords` entro 250 m, con deduplica per campi;
    - `lanciaRecuperaListaBarriereGeom` nel rettangolo del tratto, filtrate per carreggiata (C_PER) o spartitraffico e km;
  - `agei_tabella`, `agei_tabella_salva`.
- api.php: `prog_age`, `prog_age_aggiorna`, `sqt_tipo_age_salva`; `ageTabella` in `sqt_dati`. lib/squadre.php: `agePortale`, `ageCopia`. aggiorna.php: `age_info_prova` (sola lettura, non salva).
- assets/app.js: `PG_TABS`, `pgTab`, `pgTabsHtml`, `pgTabApri`, pannelli `pg-pane` (luogo e squadra nascosti, non rimossi, per i campi letti dal DOM), `pgAgeCarica`, `pgAgeHtml`, `pgAgeBarriere`, `AGE_INFO`, `sqtAgeDlg`; assets/app.css: `.pg-tabs`, `.pg-tab`, `.pg-pane`.

### v251 — 08/12/2026 — Riallineamento di Titano, avvisi dei collegamenti (schema 161)

- lib/collegamenti.php (nuovo): `coll_tabella` (`coll_avvisi`), `coll_avviso` (chiave univoca, notifica a tutti gli amministratori con link, email al massimo ogni 12 ore per collegamento e titolo), `coll_avvisi`, `coll_controlli` (Titano fermo da 4 giorni, chiamata da `prj_controlli`).
- lib/prjsync.php: `PRJ_CAMBI`, anomalie `struttura` e `tabella_nuova` in `prj_inventario` (confronto dei campi), tabelle sparite in un solo avviso; `prj_anomalia` usa `coll_avviso`; `prj_ordine` restituisce `titanoForza`; agente 1.4.2.
- lib/gastitano.php: `gas_tit_riga` distingue 0 litri da tracciato sconosciuto; avvisi per righe illeggibili, pompe nuove, errori dell'agente; `gas_tit_richiedi`, fine del riallineamento (`titano_richiesta_fatta`), versione dell'agente negli invii. api.php: `gas_tit_richiesta`, `avvisi` in `gas_tit_dati`.
- lib/age.php (accesso, servizi senza dati), lib/ia.php (HTTP 401/403/404), lib/record.php (scaricamenti automatici): `coll_avviso`.
- lib/modelli/prj_agente.py 1.4.2: `titano(dal, forza)` con riallineamento completo e conferma `fine`.
- assets/app.js: `gasTitRichHtml`, pulsante `data-gtrich`, avvisi nella scheda Titano, testi di `COLL_INFO` con avvisi e indicazioni sull'agente.

### v250 — 08/12/2026 — Spiegazioni dei collegamenti

- assets/app.js: `COLL_INFO` (project, titano, ia, age, odoo, record) e `collInfo(k)`, inseriti in `renderPrjs`, `iaApri`, `odooRender`, `crRecHtml`, scheda del committente (portale AGE); `GAS_TIT_INFO = collInfo("titano")`.

### v249 — 08/12/2026 — Titano, chiave per operazione (schema 160)

- lib/gastitano.php: `gas_tit_chiave` (pompa, giorno, ora, tipo, operatore, litri; senza mezzo e km), `gas_tit_160` (colonna `rettificata`, chiavi ricalcolate e versioni unite tenendo il file più recente e il collegamento al movimento), `gas_tit_ricevi` con INSERT … ON DUPLICATE KEY UPDATE che aggiorna mezzo, km, erogatore e file solo da un file più recente (`GAS_TIT_GIORNO_FILE`) e segna `rettificata` sulle righe già importate; conteggio `aggiornate`.
- aggiorna.php `titano_stato`: campione di righe e movimenti di un giorno (sola lettura). assets/app.js: pill «corretta in Titano dopo l'importazione», riquadro aggiornato.

### v248.1 — 08/12/2026 — Agente 1.4.1 per Titano

- lib/modelli/prj_agente.py 1.4.1: `titano()` cerca i file `Scarico_gg-mm-aaaa.txt` per nome con `os.stat` (prima volta dal giorno del programma, poi 10 giorni), stato `inviati` per file (mtime, dimensione) salvato a ogni file; niente elenco della cartella (lento su SMB).
- lib/gastitano.php: `gas_tit_dal` restituisce sempre `titano_dal`; registro degli invii fino a 60 voci. lib/prjsync.php: versione dell'agente 1.4.1.

### v248 — 08/12/2026 — Collegamento con Titano (schema 159)

- lib/gastitano.php (nuovo): `gas_tit_tabella` (`gas_titano`), `gas_tit_riga` (due tracciati del file Scarico, chiave sha1 senza contatore perché il file ripete blocchi di righe), `gas_tit_dal`, `gas_tit_ricevi` e `gas_tit_stato_salva` (blocchi sommati), `gas_tit_abbinamenti` (gas_alias con testi «TITANO P04», «TITANO 197», «TITANO M197»), `gas_tit_allinea` (righe già nel registro, ricollegamento se la pompa è abbinata a un'altra cisterna), `gas_tit_proposte` e `gas_tit_sicura`, `gas_tit_abbina`, `gas_tit_righe` (pronta, manca, prova, possibile doppione), `gas_tit_cosa`, `gas_tit_importa` (origine «software», badge mancanti creati, `gas_controlla`), `gas_tit_scarta`, `gas_tit_stato`.
- lib/gasolio.php `gas_importa`: le righe dell'Excel uguali a movimenti arrivati da Titano (giorno, cisterna, litri, tipo) si contano come già presenti.
- lib/prjsync.php: agente 1.4.0, `prj_ordine` restituisce `titanoDal`, riga `titano` nel prj_agente.ini del pacchetto (impostazione `titano_cartella`). api.php: fase `titano` di `prjc_sync`; rotte `gas_tit_dati`, `gas_tit_abbina`, `gas_tit_conferma`, `gas_tit_importa`, `gas_tit_scarta`. aggiorna.php: azione `titano_stato` (sola lettura).
- lib/modelli/prj_agente.py 1.4.0: `titano()` a ogni controllo (15 minuti), ultimo Scarico_*.txt aperto in lettura, inviato solo se cambiato (stato/titano.json), righe dal giorno indicato dal programma, blocchi da 4.000; errore segnalato una volta; `--titano` per la prova a mano.
- assets/app.js: scheda `titano` del gasolio (`gasTit`, `gasTitRender`, `GAS_TIT_INFO`, gestori `data-gt*`), «Importa» diventa «Importa Excel».

### v247 — 08/12/2026 — Contabilizzazione v2 (schema 158)

- lib/contia.php: `cont_ia_dati` (dati del giorno senza nomi né costi), `cont_calcola` (valutatore di calcoli + − × ÷ e parentesi), `cont_ia_voci` e `cont_ia_verifica` (voci del listino, calcolo rifatto, numeri nei dati, motivi), `cont_report_obiettivi` (squadre, prestazioni collegate con md_teste.squadra_id, lavorazioni, capi, motivi), `cont_menu` (voce `strobiettivi`), `cont_ia_api`.
- lib/stogiornate.php: `stg_giornate` include le contabilità validate (`str_cont_giorni`, id negativi, +1 al punteggio) e filtra le provvisorie se escluse; `stg_carica` trova l'articolo dal codice quando manca l'id.
- lib/ia.php: punto `cont_voci`. api.php: rotte `cont_ia_voci`, `cont_report_obiettivi`. lib/docaz_proc.php: PR-19 anche su str_costi.
- assets/app.js: `coAggiungi`, `coIaProponi`, pulsanti `coCosti` e `coIa`, modo «costi» di `stoProponi`, vista `strobiettivi` (`obrApri`, `obrRender`, Excel).
- /home/claude/cont: leggi.py (`leggi_singola` per «R_ - Contabilità» e «Buca a caldo», intestazione senza «Art»), anas.py e anas_prepara.py (moduli IT.MO.05.51); caricamento con /home/claude/deploy/carica_giornate2.py.

### v246 — 08/12/2026 — Produzioni attese senza listino, note operative

- assets/app.js: `pgObHtml` senza tabella e «+ Voce» quando manca il listino, optgroup solo se non vuoti, salvataggio senza voci; `contNoteOp` (pulsanti `data-contnote`), `STO_INFO` nella finestra di `stoProponi`.

### v245 — 08/12/2026 — Giornate storiche provvisorie (schema 157)

- lib/stogiornate.php: tabelle `sto_cont_giornate`, `sto_cont_giornate_voci`, `sto_cont_risorse`; `stg_carica` (lotti, id controllati), `stg_svuota`, `stg_attive` (impostazione `sto_giornate_attive`), `stg_parole`, `stg_segni` (tipo/marca dei mezzi senza targa, sinonimi), `stg_giornate` (profili in memoria), `stg_ore_chiavi`, `stg_corrispondenze` (voce oraria ↔ chiave più specifica: presenza ≥ 50%, ≥ 10 casi, mediana del rapporto ore 0,9–1,1, lift ≥ 1,2), `stg_profilo_giorno` (prestazioni del giorno), `stg_profilo_squadra` (programmazione), `stg_proposta`, `stg_rapportino`.
- aggiorna.php: azione `storico_giornate` (fasi lotto, svuota). Caricamento da /home/claude/deploy/carica_giornate.py con i file preparati da /home/claude/cont (leggi.py, prepara.py).
- api.php: `sto_proposta` con `data` restituisce anche `giornate`; `sto_rapportino` restituisce `giornate`; `sto_dati` il riepilogo; nuova `sto_giornate_cfg` (amministratore).
- lib/obiettivi.php `ob_ia_voci`: squadra programmata e giornate simili nei dati per l'IA. lib/ia.php: dati del punto prog_voci.
- assets/app.js: `stoProponi(kid, aggiungi, aut, data, modo)` con le due viste; giornate nel rapportino; riquadro delle giornate provvisorie nello storico.

### v244 — 08/12/2026 — Collegamento Odoo, parte 1

- lib/odoo.php: `odoo_cfg` (impostazioni `odoo_url`, `odoo_db`, `odoo_utente`, `odoo_chiave` cifrata con `posta_cifra`, `odoo_aziende` JSON azienda→company), `odoo_rpc` (JSON-RPC `/jsonrpc`, servizi common/object), `odoo_uid` (authenticate con la chiave API), `odoo_exec` (execute_kw), `odoo_prova` (version, authenticate, res.company, search_count su res.partner, account.move, account.payment, account.analytic.account), `odoo_api` (solo amministratore: odoo_dati, odoo_salva, odoo_prova).
- assets/app.js: vista `odoo` (`odooApri`, `odooRender`); index.html: voce di Amministrazione e sezione `v-odoo`.
- Prova locale con un finto Odoo JSON-RPC (/home/claude/fakeodoo/srv.py, porta 8098).

### v243 — 08/12/2026 — Avanzamento delle RdA nell'app (app 1.20.0)

- lib/app.php `app_rda`: elenco con `parziale`, `aggiornato`, `dataPronto`; dettaglio con `eventi` (senza la nota di `invia_autorizzazione` e `approva`, che può contenere importi), `disponibili` per riga, `documenti`, `autorizzazione` (passo, passi, in attesa di), `dataPronto`, `ritiratoIl`, `cantiere`.
- app/app.js 1.20.0: `RDA_EV_APP`, `rdaPill`, `rdaQuando` (ora UTC del server → ora locale), `rdaOra`, `rdaTappeApp`; app.css: `.tappe`, `.tappa`, `.rdora`. sw.js: cache igsa-app-22 con app.js?v=22 e app.css?v=9 (prima la lista dei file del service worker era rimasta ad app.js?v=20).

### v242 — 08/12/2026 — Modifiche della RdA dopo l'inserimento (schema 156, app 1.19.0)

- lib/rda_modifiche.php: `RDM_STATI` (inserita, da_acquistare, presa_in_carico); `rdm_tabella`; `rdm_info($r)` (richiesta di autorizzazione già fatta, modifiche non viste; usa `n_inv`/`n_mod` della riga se già calcolati in `rda_dati`); `rdm_modificabile`; `rdm_applica($u,$r,$c,$righe)` (confronto con le righe esistenti per id, controlli su `qta_disp` dopo la verifica, righe nuove con `qta_disp` 0 dopo la verifica e NULL prima, offerte cancellate per righe tolte o con articolo cambiato, `md_righe_scrivi` con gli id stabili, totale ricalcolato, evento `modifica` con la sintesi, righe in `rda_modifiche`); `rdm_notifica` (utenti correnti del flusso e chi ha preso in carico o verificato); `rdm_elenco`; `rdm_vista`.
- api.php: `rda_azioni` aggiunge `modifica` (richiedente o admin) e `vedi_modifiche` (ruoli del passo corrente); `rda_salva_dati` legge l'id della riga e, se `modifica`, passa da `rdm_applica`; `invia_autorizzazione` bloccata con modifiche non viste; `verifica` segna le modifiche viste; `rda_dati` restituisce `modNonViste`; `rda_dettaglio` restituisce `modifiche` e `bloccata` per riga.
- assets/app.js: `S.rdaMod` (modalità modifica), `rdaModPill`, `rdaModHtml`, `RDM_TIPI`; lib/app.php e app/app.js 1.19.0: `modificaDopo`, `modifiche`, id e `bloccata` delle righe, salvataggio senza invio.

### v241 — 08/12/2026 — Produzioni attese e lavorazioni eseguite (schema 155, app 1.18.0)
- `lib/obiettivi.php` (nuovo):
  - costanti `OB_MOTIVI`, `OB_ECONOMIA_UM`, `OB_SOGLIE`;
  - tabelle: `ob_tabelle` (`articoli.a_misura`, `str_prog_obiettivi`, `str_prog_squadre.obiettivo_motivo`/`obiettivo_ok_il`/`obiettivo_ok_da`, `str_prest_lavorazioni`);
  - voci, ore e analisi: `ob_misura`, `ob_listino`, `ob_ore`, `ob_analisi` (solo totali);
  - obiettivi: `ob_squadre`, `ob_controlla_validazione`, `ob_salva`, `ob_ia_voci`;
  - lavorazioni eseguite: `ob_lavorazioni_controlla`, `ob_lavorazioni_scrivi`, `ob_lavorazioni`;
  - `ob_api`: `prog_obiettivi`, `prog_obiettivi_salva`, `prog_obiettivi_ia`, `art_misura_salva`, `prest_lavorazioni`, `prest_lavorazioni_salva`.
- `lib/ia.php`: punto `prog_voci`.
- `api.php`:
  - `prog_valida` chiama `ob_controlla_validazione`;
  - `prog_copia` copia gli obiettivi;
  - `art_salva` con `aMisura`; articoli con `aMisura`.
- `lib/squadre.php`: `obiettivi` nella squadra, sezione «produzioni attese» nelle versioni della programmazione.
- `lib/app.php`:
  - `app_prog` con `obiettivi`, `vociListino` (senza prezzi), `motivi`;
  - evento «obiettivo» → `app_obiettivo`;
  - `app_presa` richiede la conferma;
  - `app_prestazione` controlla e salva le lavorazioni.
- `lib/docaz_proc.php`: PR-19 con la funzione «str_programma».
- `assets/app.js`:
  - `pgObPill`, `pgObRiga`, `pgObApri`, `pgObHtml`, `pgObLeggi`;
  - `psLavHtml`, `psLavLeggi`;
  - classificazione nella scheda articolo.
- `app/app.js` 1.18.0: `obiettiviVista`, `prestLavorazioni`, `cercaVoce`, `lavorazioniMancanti`; service worker `igsa-app-20`.

### v240 — 07/12/2026 — PEC tra le viste comuni
- `assets/app.js`: «pec» in `VISTE_COMUNI` (prima `progDi` la portava al Facility); `index.html` con `app.js?v=v240`; `VERSIONE_WEB` v240.

### v239 — 07/12/2026 — Note operative dei pernotti
- `assets/app.js`: pulsante «📝 Note operative» in `algRender`, `algNoteOp`; `index.html` con `app.js?v=v239`; `VERSIONE_WEB` v239.

### v238 — 07/12/2026 — Regola «non inventare», dove dormire (schema 154)
- `lib/ia.php`:
  - `IA_NON_INVENTARE` in testa al system prompt di ogni `ia_chiama`;
  - `IA_RIF_NOTI`;
  - `ia_non_nei_dati` (numeri, date, orari della proposta non presenti nei dati);
  - `ia_parole_aggiunte`;
  - `citati` (testo citato dalle pagine) nella risposta;
  - punto `al_pernotti`.
- `lib/disciplinari.php`:
  - `cd_ia_bozza`: fonti non trovate tolte, `controlli`;
  - `cd_ia_ccnl`: citazioni obbligatorie, `avvisi`.
- `lib/ia_articoli.php`: motivi e descrizioni controllati (`scartato`).
- `lib/ia_pernotti.php` (nuovo):
  - costanti `AL_CAMERE`, `AL_RICERCA_BASE`;
  - tabelle e configurazione: `al_ia_tabelle` (`md_teste.lat`, `lon`), `al_ricerca_cfg`;
  - ricerca: `al_coord`, `al_km`, `al_ricerca_base`, `al_link`, `al_soluzioni`, `al_dominio`;
  - IA e API: `al_ia_cerca`, `al_ia_api` (`al_soluzioni`, `al_ia_cerca`, `al_ricerca_cfg_salva`).
- `lib/alloggi.php`: `rpn_salva` e `rpn_json` con le coordinate. `lib/motore_doc.php`: `lat`, `lon` in `md_crea`.
- `lib/docaz_proc.php`: PR-19 con il principio fondamentale e la funzione «alloggi». `lib/visite.php`: messaggio con il nome del campo.
- `assets/app.js`:
  - controlli in rosso nel parere e citazioni del CCNL;
  - coordinate nella richiesta di pernotto;
  - `algCerca`, `algCercaCarica`, `algCercaLeggi`;
  - `index.html` con `app.js?v=v238`.

### v237 — 07/12/2026 — Articoli con l'IA, PR-19, RdA dall'app (schema 153, app 1.17.0)
- `lib/ia.php`:
  - `IA_PUNTI` come elenco con chiavi: nome, dove, cosa, come, dati, web, modello, costo;
  - nuovi punti `art_trova` e `art_doppioni`;
  - `IA_MODELLI` e modello per punto (`impostazioni.ia_modelli`);
  - `ia_info` (riquadri), `ia_modello_nome`, `ia_scelta`;
  - `ia_chiamate.scelta`; `ia_chiama` restituisce l'id della chiamata;
  - `ia_api` con i modelli per punto e la regola delle descrizioni.
- `lib/ia_articoli.php` (nuovo):
  - costanti: `ART_REGOLA_BASE`, `ART_UM`, `ART_SIN_BASE`, `ART_STOP`;
  - tabelle e regola: `art_ia_tabelle` (`art_sinonimi`), `art_regola`;
  - ricerca: `art_norm`, `art_token`, `art_indice`, `art_candidati` (punteggio su parole, misure, codici e sinonimi imparati; esclude la contabilità per gli acquisti), `art_scelta`;
  - IA: `art_ia_trova` (foto: prima lettura, poi candidati; id non in elenco scartati; al massimo 2 domande), `art_ia_doppioni`;
  - `art_foto_input`, `art_input`, `art_ia_api` (`ia_info`, `art_cerca`, `art_ia_trova`, `art_scelta`, `art_ia_doppioni`, `ia_scelta`).
- `api.php`:
  - `rda_salva_dati` e `rda_azione_esegui` estratte dalle rotte, usate anche dall'app;
  - `art_salva` registra i doppioni ignorati e la scelta.
- `lib/app.php`: `app_utente_rda`, `app_rda_api` (`app_rda`, `app_rda_salva`, `app_art_cerca`, `app_art_ia`, `app_art_scelta`, `app_ia_info`).
- `lib/core.php`: funzione `app_rda` (accesa per chi ha RdA in modifica).
- `lib/docaz.php`: testo `ia_informativa`. `lib/docaz_proc.php`: PR-19, `docaz_mod_ia`, `docaz_ind_ia`.
- `assets/app.js`:
  - `iaInfoCarica`, `iaBox`;
  - `artTrova`/`trDisegna`/`trIa`/`trClick` nelle righe delle RdA;
  - `arDoppioni`/`arDopHtml` nella scheda articolo;
  - modelli per punto e regola in `iaApri`.
- `app/app.js` 1.17.0: `rdaVista`, `rdaForm`, `rdaTrova`, `iaBoxApp`; service worker `igsa-app-19`.

### v236 — 07/12/2026 — Contestazioni disciplinari, intelligenza artificiale su pulsante (schema 152)
- `lib/ia.php` (nuovo):
  - `IA_PUNTI` (unici punti che possono chiamare l'IA), `IA_MODELLO_BASE`, `IA_PREZZI_BASE`;
  - `ia_tabelle` (`ia_chiamate`), `ia_cfg`, `ia_attivo`, `ia_costo`, `ia_speso_mese`;
  - `ia_chiama`: solo POST, chiave cifrata, punto acceso, limite mensile; web search `web_search_20250305` con `pause_turn`; registro;
  - `ia_json`, `ia_api` (`ia_dati`, `ia_salva`, solo amministratori).
- `lib/disciplinari.php` (nuovo):
  - costanti: `CD_FASI`, `CD_SANZIONI`, `CD_LETTERE`, `CD_MODI`, `CD_GIUST`, `CD_CFG_BASE`, `CD_MODELLI_BASE`, `CD_OGGETTI`;
  - tabelle e permessi: `cd_tabelle`, `cd_cfg`, `cd_responsabile` (organigramma), `cd_ruolo`;
  - dati della pratica: `CD_SEL`/`cd_json` (protocollo, suffisso e termini calcolati), `cd_termini`, `cd_ccnl_proposto`, `cd_elenco` (visibilità per ruolo), `cd_scheda` (lettere, chat, eventi, precedenti, codice, documenti della scheda);
  - lettere: `cd_componi` (modello + segnaposto), `cd_lettera_parti`, `cd_html`, `cd_docx` (lettera_hr.docx);
  - IA: `cd_pseudo`, `cd_anonimizza`, `cd_ripristina`, `cd_solo_corpo`, `cd_ia_bozza`, `cd_ia_ccnl`;
  - `cd_avvisi`, `cd_api`, `cd_doc_pubblico`.
- Archivio storico (registro Excel e cartelle) importato una volta in produzione con un file JSON temporaneo e i file caricati con `dip_doc_upload` (import_file `all_tipo = cd_pratica`, `creato_da` usato come autore dell'allegato); poi tolti dal programma il file e la funzione di importazione: i dati personali non stanno nel repository.
- `lib/core.php`:
  - funzioni `str_disciplinari`, `str_disciplinari_richiesta`, `str_disciplinari_approva`, `str_disciplinari_paghe` con i permessi di base;
  - allegati `cd_richiesta`, `cd_pratica`.
- `api.php`:
  - rotte `cd_*` e `ia_*`; pagina pubblica `cd_doc`;
  - permessi degli allegati;
  - `cdResp` nell'utente;
  - avvisi giornalieri nel giro delle notifiche.
- `lib/docaz_proc.php`: PR-17 riscritta sul nuovo modulo e indicatori dalle pratiche.
- `assets/app.js`:
  - vista «strdisc»: `cdApri`, `cdRender`, `cdCorpo`, `cdScheda`, `cdDisegna`, `cdLettera`, `cdNuova`, `cdCcnl`, `cdModelli`, `cdRegistro`;
  - vista «ammia» `iaApri`.

### v235 — 07/12/2026 — Visite di sicurezza in cantiere (schema 151, app 1.16.0)
- `lib/visite.php` (nuovo): `vs_tabelle` (vs_voci, vs_visite, vs_righe, `azioni_correttive.vs_riga_id`, allegati `vs_visita`/`vs_foto`/`vs_firma`, menu), `vs_semina`, `vs_cfg`, `vs_voci`, `VS_SEL`/`vs_json` (nomi, cantiere, area, lavoro, conteggi ed esito calcolati), `vs_righe`, `vs_scheda`, `vs_azioni`, `vs_squadre` (precompilazione e suggerimenti da `sq_squadre_json` e `str_sic_schede`), `vs_salva` (righe aggiornate sul posto, azioni correttive e anomalie una volta sola, foto per riga, firme), `vs_avvisa`, `vs_avvisi`, `vs_copertura`, `vs_statistiche`, `vs_stampa_html`, `vs_api`, `vs_app_dati`.
- `lib/core.php`: funzioni `str_visite` e `app_visite` con i permessi di base; allegati delle visite. `lib/squadre.php`: `visite` nella squadra. `lib/app.php`: `app_vs`, `app_vs_salva`. `api.php`: rotte `vs_*`, permessi degli allegati, avvisi del lunedì. `lib/docaz_proc.php`: PR-11. `lib/vincoli.php`: etichette.
- `assets/app.js`: vista «strvisite» (`vsApri`, `vsCorpo`, `vsScheda`, `vsForm`, `vsPad`, `vsSalva`, `vsImpostazioni`, `vsVoceForm`), bollino 🦺 nella programmazione.
- `app/app.js` 1.16.0: `visiteVista`, `vsHub`, `vsSezione`, `vsDatiVista`, `vsNoteVista`, `vsFirmeVista` (bozza in `kv("vsBozza")`, coda «visita» con foto e firme); `app.css` v8; service worker `igsa-app-18`.

### v234 — 07/12/2026 — Parametri della segnaletica, note, niente IA (schema 150)
- `lib/segnaletica.php`: 18 nuovi parametri in `SG_PARAMETRI`/`SG_PARAMETRI_DEF` (limiti, pmv, piazzola, zebratura, `evita_*`, `giorni_coni`, `giorni_lunghi`, `cavalletti`, `franco`); `sg_misure` li usa.
- `assets/app.js`: `czP(chiave, base)` (0 è un valore valido); `czCartZone`, `czCartCalcola`, `czCartLimite`, `czCartRighe` leggono i parametri; `pgNote()` e pulsante «📝 Note» nella programmazione; passo 1 nei campi dei parametri; tolti `fiDomAiDlg`, `fiDomProponi` e i pulsanti «Proponi».
- `api.php`: tolte `fi_traduci` e `fi_ai_chiave`, tolto `aiChiave` da `fi_domande`. `lib/formazione.php`: tolta `fi_traduci`.
- `lib/riorganizza.php`: v150 cancella `fi_ai_chiave` e `fi_ai_modello` da `impostazioni`.

### v233 — 07/12/2026 — Cartelli della segnaletica (schema 149)
- `lib/segnaletica.php`: `SG_ELEMENTI`, `SG_LATI`, `SG_CATENE_BASE` (righello delle tavole ASPI), `sg_catena_input`, `sg_catena_dist`, `sg_catena_pre`, `sg_catene_tabelle` (str_segn_righe.catena, str_prog_squadre.cartelli + vista, str_autostrade.limite, catene di base solo se la distanza coincide), `sg_cartelli_input`, `sg_misure`; parametri `integrativo_emergenza`, `tolleranza`, `interdistanza`, `arrotondamento`; Street View nei punti.
- `lib/age.php` (`age_punti`, opzioni `emergenza`, `kmFine`, `testate`, `pre`): elementi del tratto e traccia km → coordinate nel risultato, rientro dal primo elemento, note DdS 4/2025.
- `api.php`: `prog_cartelli_salva`, `prog_cartelli_memoria`; `prog_posiziona` con le opzioni; elementi e catene di base in `sg_righe`/`sg_dati`; limite in `aut_salva`. `lib/squadre.php`: `cartelli` e `misure` nella squadra. `lib/app.php`: foglio con titolo, cartelli, misure.
- `assets/app.js`: editor della catena (`czCatEdHtml`), posizioni dei cartelli sullo schema, scheda «Cartelli e km» (`czCartCalcola`, `czCartRighe`, `czCartHtml`, `czSV`, `czSVcoord`, `czCartTitolo`), anteprima con i km sul disegno.

### v232 — 07/12/2026 — Utenti collegati ai dipendenti (schema 148)
- `lib/organigramma.php`: `dip_utenti_collega` (migrazione: collegamento per nome normalizzato, un solo candidato non potenziale senza utente, utente abilitato all'azienda e non già collegato; registro `dip_utente_collega`; indice unico `uk_dip_az_ut (azienda_id, utente_id)`).
- `api.php` (`str_dip_salva`): l'utente scelto non deve essere già collegato a un altro dipendente dell'azienda.

### v231 — 07/12/2026 — Accessori di sollevamento (schema 147, app 1.15.0)
- Nuovo `lib/sollevamento.php`: `sol_tabelle` (sol_tipi con checklist JSON, sol_accessori 1:1 con attrezzature, sol_controlli; rinomina fi_azioni → azioni_correttive con origine, attrezzatura_id, controllo_id; allegati `sol_controllo` e `sol_doc`; `str_anomalie.attrezzatura_id`; nomina PCS; `sol_menu`; `sol_importa_registro` da lib/modelli/acc_registro_m015.json; `sol_archivia_procedure` con i due docx in lib/modelli), `sol_valuta` (esito minimo da sì/no e misure in % del nominale, media di due misure), `sol_controllo_salva`, `sol_salva`, `sol_dismetti`, `sol_elenco`, `sol_controlli`, `sol_azioni`, `sol_avvisi` (giro giornaliero dopo `notifiche`), `sol_api`, `sol_app_dati`.
- `api.php`: `sol_dati`, `sol_scheda`, `sol_controlli`, `sol_azioni`, `sol_registro`, `sol_salva`, `sol_dismetti`, `sol_elimina`, `sol_controllo` (multipart), `sol_controllo_elimina`, `sol_azione_salva`, `sol_tipo_salva`, `sol_tipo_base`, `sol_cfg_salva`; permessi degli allegati `sol_*`; anomalie con `attrezzatura_id` (`anom_oggetto` in lib/presenze.php, anche per l'app); accessori esclusi da anagrafica mezzi e attrezzature, documenti dei mezzi, scadenze, gasolio e app.
- `lib/core.php`: funzioni `str_sollevamento` e `app_sollevamento` con i livelli di base. `lib/formazione.php`: azioni su `azioni_correttive` con origine «formazione». `lib/squadre.php`: anomalie aperte anche delle attrezzature nella verifica delle risorse. `lib/docaz_proc.php`: PR-07 con gli accessori e i riferimenti P15.
- `assets/app.js`, `index.html`: vista `strsoll` (sol*), rotta `#strsoll/ID`, targhette SVG con `assets/qrcode.min.js` (qrcode-generator, MIT); anomalie con Mezzo/Attrezzatura dall'anagrafica; `docaz` nei menu delle divisioni. `app/app.js` 1.15.0: `solVista`, `solQr` (`app/jsqr.js`, Apache-2.0), `solChecklist`, `solEsitoVista`, coda `solcontrollo`; anomalia con scelta dall'anagrafica.

### v230 — 07/12/2026 — Registro PEC (schema 146, app 1.14.0)
- Nuovo `lib/pec.php`: `pec_tabelle` (pec_caselle, pec_messaggi con FULLTEXT, pec_collegamenti, pec_destinatari, pec_richieste, pec_eventi); classe `Imap` su SSL senza estensioni (EXAMINE, UID SEARCH, UID FETCH BODY.PEEK[], LIST, APPEND); `pec_analizza` (busta del gestore, postacert.eml, ricevute X-Ricevuta, daticert.xml); `pec_importa`, `pec_consegna`, `pec_controlla` (posta inviata poi in arrivo, 40 messaggi a giro, lock), `pec_raw` (copia temporanea di 15 minuti), `pec_mime`, `pec_smtp`, `pec_invia`, `pec_attributi_leggi/scrivi`, `pec_smista`, `pec_proposte`, `pec_cerca`, `pec_uffici`, `pec_utenti`, `pec_smistatori`, `pec_ruolo`, `pec_elenco`, `pec_conteggi`, `pec_doc_json`.
- `api.php`: `pec_dati`, `pec_elenco`, `pec_doc`, `pec_allegato` (inline solo PDF, immagini e testo, con CSP sandbox), `pec_smista`, `pec_scarta`, `pec_invia` (multipart), `pec_riscontro`, `pec_chiedi_risposta`, `pec_richiesta_annulla`, `pec_controlla`, `pec_cerca`, `pec_casella_salva` (con prova); lettura delle caselle dopo la risposta di `notifiche`.
- `lib/app.php`: `app_pec`, `app_pec_doc`, `app_pec_allegato`, `app_pec_riscontro`, `app_pec_chiedi`, `app_pec_utente`; `pecDaLeggere` e `pecTotale` in `app_stato`. `app/app.js` 1.14.0: `pecVista`, `pecDocVista`.
- `assets/app.js`, `assets/app.css`, `index.html`: vista `pec` (pc*), rotta `#pec/ID`. `lib/core.php`, `lib/funzdiv.php`: funzione `pec`.

### v229 — 07/12/2026 — Permessi per ruolo a tutta larghezza (schema 145)
- `assets/app.css`: `#v-permessi` card senza larghezza massima (tranne i ruoli), colonne e select compatti. `assets/app.js`: opzione «Nessuno».

### v228 — 07/12/2026 — Organigramma: nomine per area nello schema aziendale (schema 145)
- `lib/organigramma.php`: `org_schema_json` nello schema aziendale include le nomine con ambito area, con il nome delle aree.

### v227 — 07/12/2026 — Ferie: passi dello stesso autorizzatore e prestazioni (schema 145, app 1.13.1)
- `lib/ferie.php`: `ferie_azione` approva in catena i passi successivi che l'utente può autorizzare; `ferie_flusso` e `ferie_ruolo_utente` con cache per richiesta; `ferie_puo_autorizzare` usa `dip_utente` già letto; `ferie_giorni_carica` legge i giorni di più richieste in una query (elenchi e colleghi del dettaglio); `ferie_completa_stesso_autorizzatore` (migrazione v<145).
- `app/app.js` 1.13.1: dopo la decisione si torna all'elenco.

### v226 — 07/12/2026 — Alloggi: campi di ricerca nella loro colonna (schema 144)
- `assets/app.js`: `algCercaCampo` a blocco, larghezza 100% (al massimo 440px) al posto di min-width 260px.

### v225 — 07/12/2026 — Menu: via «Alloggi» delle tabelle del personale (schema 144)
- `index.html`: tolto il pulsante `strpersconf#alloggi`. `lib/riorganizza.php` (v<144): in `menu_cfg` la chiave `strpersconf#alloggi` diventa `stralloggi` (stessa posizione), altrimenti si elimina.

### v224 — 07/12/2026 — Sezioni: canone con quantità e totale, tariffe extra numeriche (schema 143)
- `assets/app.js`: `TIPI_SEZ` (Canone, Tariffe extra); `sezEur`, `sezNf`, `sezTotRiga`, `sezTot`, `sezNumOk`, `sezTabella` (tabella unica per PDF del preventivo e del contratto); `htmlSezioni` con quantità, U.M., totale per riga e totale della sezione (aggiornati in `eventiSezioni` senza ridisegnare), tariffe con importo numerico, U.M. e note; `pdfParole` spezza le parole più larghe della colonna; controllo dei numeri al salvataggio di preventivo, contratto e modello del contratto.
- `api.php`: `preventivo_sezioni_valide` (quantita, um, importo numerico, nota; intestazione della prima colonna del canone), `sez_tot_riga`, `sez_tabella` (Word di preventivo e contratto, colonne vuote omesse, riga del totale), `ct_tabella` con larghezze; importo del preventivo = somma dei totali.
- `lib/riorganizza.php`: migrazione `sez_migra_tutto` (`sez_migra_v143`, `sez_migra_modello`) su preventivi, contratti (sezioni e allegati scritti), preventivi_modelli e contratti_modelli; stessi dati in `lib/modelli/*_modello.json` e nei modelli di base di `lib/core.php`. `lib/docaz_proc.php`: nomi dei tipi di sezione.

### v223 — 07/12/2026 — Alloggi e pernotti (schema 142, app 1.13.0)
- Nuovo `lib/alloggi.php`: migrazione `alloggi_tabelle` (`str_alloggi` + tipo, contratto_id, comune, provincia, lat, lon, area_id; `fornitori` + lat, lon e tipo «Struttura ricettiva»; `al_assegnazioni` con periodo e `prenotazione_riga_id` a cascata; `dipendenti.alloggio_id` migrato in assegnazioni da CURDATE() e tolto, viste rigenerate; `md_teste` + alloggio_id, odl_id, evento_id, ora_conferma; `md_righe` + dipendente_id; tipi RPN interno e PRN passivo evadibile da RPN; FF evadibile anche da PRN). Funzioni `rpn_salva`, `rpn_decidi`, `rpn_autorizzata` (conferma e notifica a chi ha «alloggi» M), `rpn_json`, `prn_crea` (posti notte per notte, prezzi, Project, analitica con cdc persona), `prn_json`, `al_occupazione`, `al_prenotazione_assegna`, `al_dip_alloggio`, `al_utente_app`, `al_da_autorizzare`, `al_cerca`.
- `lib/motore_doc.php`: `md_crea` accetta odl_id, evento_id, alloggio_id, ora_conferma; `md_righe_scrivi` scrive `dipendente_id` (se la riga non lo porta, in modifica resta quello che c'era).
- `lib/flussi.php`: flusso `pernotti` (RPN). `lib/analitica.php`: PRN impegno, competenza = notti.
- `api.php`: `al_dati`, `al_richiesta`, `al_richiesta_salva`, `al_richiesta_decidi`, `al_richiesta_annulla`, `al_prenota`, `al_prenotazione_annulla`, `al_prenotazioni`, `al_occupazione`, `al_fatture`, `al_fattura`, `al_alloggio_salva`/`elimina`, `al_assegnazioni`, `al_assegnazione_salva`/`elimina`, `al_cerca`; tolto `alloggio_id` da salvataggio ed export del dipendente e la tabella «alloggi» delle tabelle del personale; RPN fuori dall'elenco dei documenti, RPN e PRN non modificabili da `md_salva`/`md_azione`.
- `lib/app.php`: `app_pernotti`, `app_pernotto_salva`, `app_pernotto_decidi`, `app_al_cerca`; `pernottiDa` in `app_stato`.
- `lib/core.php`, `lib/funzdiv.php`: funzioni `alloggi` e `app_pernotti`. `lib/personale.php`, `lib/integrita.php`: assegnazioni al posto della colonna.
- `assets/app.js`, `index.html`, `assets/app.css`: vista `stralloggi` (alg*), rotta `#stralloggi/ID`. `app/app.js` 1.13.0: `perVista`, `perNuovaVista`, `perDocVista`.

### v222 — 07/12/2026 — Preventivi: righe di offerta e tariffe trascinabili (schema 141)
- `assets/app.js`: `htmlSezioni` con la colonna della maniglia `.pvdrag`; `eventiSezioni` sposta le righe con gli eventi pointer (mouse e tocco) sul documento e riordina `s.righe`. `assets/app.css`: stile della maniglia e della riga trascinata. VERSIONE_WEB v222.

### v221 — 07/12/2026 — Note spese (schema 141, app 1.12.0)
- Nuovo `lib/notespese.php`: migrazione `notespese_tabelle`, `NS_CATEGORIE_BASE`, `ns_tipo`, `ns_categorie_base`, `ns_doc_mese`, `ns_spesa_salva` (validazioni, riga del motore + `ns_righe`, foto «ns_spesa» con impronta), `ns_controlla` (limite, posizione con `ns_pos_mezzo` dai viaggi `str_gps` o cantiere, doppioni, ferie, carburante, ritardo), `ns_costo`, `ns_rimborso`, `ns_invia`, `ns_amministrazione`, `ns_notifica`, `ns_righe_json`, `ns_categorie_json`.
- `lib/analitica.php`: NS definitivo; righe evase da una FF escluse.
- `api.php`: `ns_dati`, `ns_doc`, `ns_foto`, `ns_riga`, `ns_azione` (invia, approva, riapri, rimborsata, non_rimborsata, elimina_spesa), `ns_fattura` (FF che evade la riga), `ns_busta` (anche CSV), `ns_cat_salva`, `ns_spesa` (multipart), `ns_mie`, `ns_cantieri`, `ns_fornitori`; documenti NS esclusi dalla pagina Documenti.
- `lib/app.php`: `app_ns`, `app_ns_spesa`, `app_ns_azione`, `app_ns_foto`.
- `lib/core.php`, `lib/funzdiv.php`: funzioni `note_spese` (Facility e Strade) e `app_note_spese`; default per ruolo; SCHEMA_VERSIONE 141, VERSIONE_WEB v221. `lib/riorganizza.php`: proprietario degli allegati «ns_spesa».
- `assets/app.js`, `index.html`: vista `notespese` (`nsg*`), comune alle divisioni, link `#notespese/ID`. `app/`: note spese (`ns*`, coda «spesa» con le foto), 1.12.0.

### v220 — 07/12/2026 — Analitica: ribalti e costo del personale (schema 140)
- `lib/analitica.php`: SAL provvisori (`AN_DOC_LIVELLO`, enum senza «maturato»); migrazione `analitica_ribalti`; `an_mese_date`, `an_mese_aperto`, `an_rib_sorgenti`, `an_rib_driver` (ore/km da `v_str_prest_righe`, cisterne da `gas_movimenti` × km, percentuali da `an_quote`), `an_ribalto_calcola`, `an_ribalto_esegui`, `an_import_personale`.
- `api.php`: `an_ribalti`, `an_ribalto_esegui`, `an_ribalto_annulla`, `an_quote_salva`, `an_import_personale` (abbinamento per codice fiscale, codice Project, nome normalizzato; verifica e conferma); `an_movimenti` e `an_movimenti_righe` con `ribalti=0/1`, centro d'origine nelle righe.
- `assets/app.js`, `index.html`: schede «Ribalti» (`anaRib*`, quote `anaQ*`) e «Costo del personale» (`anaPers`, `anaP*`, file letto con SheetJS); «con i ribalti» e «origine ▸» nei movimenti; VERSIONE_WEB v220.

### v219 — 07/12/2026 — Analitica: registrazioni dai documenti (schema 139)
- `lib/analitica.php`: migrazione `analitica_registrazioni` (`an_teste`, `an_righe`, `an_mesi`, prima scrittura); `AN_LIVELLI`, `AN_DOC_LIVELLO`; `an_doc` (righe dei mesi aperti riscritte, rettifiche per i mesi chiusi, scarichi ricalcolati dopo i carichi), `an_doc_righe` (residuo non evaso, merce a magazzino esclusa, scarichi al costo medio), `an_riga_stock`, `an_riga_periodo`, `an_ripartisci`, `an_cmp` (costo medio ponderato continuo da `str_movimenti`), `an_chiuso_fino`, `an_ricostruisci`, `an_cdc_fonte`.
- `lib/motore_doc.php`: `md_righe_scrivi` aggiorna le righe con id (id stabili); `an_doc` in `md_conferma`, `md_ricalcola`, `md_annulla`.
- `api.php`: `an_movimenti`, `an_movimenti_righe`, `an_mesi`, `an_mese_chiudi`, `an_mese_riapri`, `an_ricostruisci`, `an_periodo_get` (parametri `dal`/`al`); `an_doc` dopo riapri/chiudi, RP (salva/azioni), spostamento righe di Contabilità; RP con centro di costo dalla persona o dal mezzo; `md_salva` passa l'id delle righe.
- `assets/app.js`, `index.html`: schede «Movimenti» (`anaMov*`) e «Chiusura dei mesi» (`anaMesi*`) nella pagina Contabilità analitica; VERSIONE_WEB v219.

### v218 — 07/12/2026 — Analitica del gestionale (Strade): anagrafiche e campi sulle righe (schema 138)
- Nuovo `lib/analitica.php`: migrazione `analitica_tabelle` (`an_cdc_tipi`, `an_vds`, `an_vds_tipi`, `an_cdc`, `articoli_divisioni.an_vds_id`, `md_righe.an_vds_id/an_cdc_id`, voce di menu accanto a `strtariffe` se il menu è personalizzato), piano iniziale `an_piano_base` da `lib/modelli/analitica_strade.json`; `an_div`, `an_div_doc`, `an_cdc_nome_sql`, `an_cdc_area_sql`, `an_fonte_cerca`, `an_cdc_di` (centro creato al primo uso), `an_cdc_cantiere`, `an_righe_completa` (default e controlli), `an_vds_elenco`, etichette.
- `lib/motore_doc.php`: `md_righe_scrivi` completa e scrive voce e centro dell'analitica per tutti i generatori; `md_json` e `md_proposta` (anche da RdA) li riportano.
- `api.php`: `an_dati`, `an_vds_salva/elimina`, `an_tipo_salva/elimina`, `an_cdc_elenco/salva/elimina`, `an_cdc_cerca`, `an_cdc_risolvi`; `md_salva` controlla l'analitica; `md_config` e `anag_dati` con le voci; `art_salva` salva la voce dell'articolo nella divisione.
- `lib/riorganizza.php`: `anag_div_salva` toglie solo le divisioni non più scelte (le righe tengono i dati, es. la voce dell'analitica).
- `lib/core.php` / `lib/funzdiv.php`: funzione `str_analitica` (default come `str_tariffe`); SCHEMA_VERSIONE 138, VERSIONE_WEB v218.
- `assets/app.js`, `assets/app.css`, `index.html`: vista `stranalitica` (`ana*`), riga «Analitica» sotto le righe dei documenti (`mdAnRiga`), voce sull'articolo.

### v217 — 06/12/2026 — Facility: pagina documenti del ciclo passivo (schema 137)
- `api.php`: `md_fac()`, `md_accesso($liv)`, `md_div_sql($a)`; tutti gli endpoint md passano da `md_accesso`; `md_dati` filtra tipi `MD_TIPI_FACILITY` e divisione, flag `facility`/`pagamenti`; nuova API `md_cantieri`; `md_salva` in Facility: solo tipi Facility, niente causale/luoghi, attivo richiede cliente; `rda_dettaglio` mostra i documenti anche in Facility; link email pagamento `#documentiacq`.
- `lib/motore_doc.php`: `MD_TIPI_FACILITY = OF, DF, FF, FT`, `md_fac_tipi`; `md_crea` assegna la divisione Facility; `md_proposta` in Facility senza destinazione, causali e riservata.
- `lib/core.php` / `lib/funzdiv.php`: funzioni `documenti_cicli` (sezione, default max(rda, rate)) e `documenti_pagamenti` (azione, M se rate M); VERSIONE_WEB v217.
- `assets/app.js`, `index.html`: vista `documentiacq` che riusa `#mdBox` (`mdVista()`), campi solo Strade nascosti, ricerca cantiere su `md_cantieri`, OF da RdA anche in Facility.

### v216 — 06/12/2026 — Facility: fatture FT da rate ed extra (schema 137)
- Nuovo `lib/fatture.php`: `ft_tipo`, `ft_div_facility`, `ft_crea` (FT confermata, divisione Facility), `ft_togli_riga`, `ext_valore`, `ext_fatturato`, `RATA_SQL`, `rata_fattura_txt`; migrazione `fatture_tabelle` (`rate_fatturazione.md_riga_id` UNIQUE FK CASCADE, `rapportini.md_riga_id` FK SET NULL; rate e rapportini con numero → FT; DROP di `rate_fatturazione.numero_fattura/data_fattura/importo` e `rapportini.riferimento_fattura/data_fattura/fatturato_il/fatturato_da`; vista `v_rapportini` ricreata; archivio cifrato `fatture_facility_v216.json`).
- API: `rate` con la fattura della rata; `rate_fattura` genera la FT (un cliente, controllo rata già fatturata); `rata_annulla` toglie la riga; nuovi `extra_fattura`, `extra_annulla`; `rapportino_stato` senza i passaggi a/da «fatturato»; rapportini con `fattura`, `fatturaData`, `valore`.
- JS/HTML: finestra delle rate senza numero; tolta la finestra `ftDlg`; «in fattura» e «Genera le fatture degli extra» nei rapportini. `docaz_io`: indicatore delle rate fatturate senza numero fiscale.
- `lib/core.php`: SCHEMA_VERSIONE 137, VERSIONE_WEB v216.

### v215 — 06/12/2026 — Contratti passivi (CP), rate calcolate, fatture del fornitore da rate e RP, pagamento sulla fattura (schema 136)
- Nuovo `lib/passivo.php`: `passivo_tabelle` (`md_righe`: voce_spesa_id, centro_costo_id, pdc_id, data_inizio, data_fine, frequenza, anticipata con FK e CHECK; `md_teste`: pag_richiesto, pag_richiesto_da, pagato_il, pagato_da; FF evadibile da RP e CP; eventi pagati → FF pagate per RP; DROP delle colonne di pagamento di `str_eventi`), `cp_tipo`, `cp_valore`, `cp_periodi`, `cp_rate`, `ev_pagamenti`.
- Flusso `contratti_passivi` in `FLUSSI_DOC` (soglie su `cp_valore`); permesso `contratti_passivi` (Strade). API `cpa_dati`, `cpa_contratto`, `cpa_salva` (righe aggiornate per id, fatturate non eliminabili), `cpa_approva`, `cpa_elimina`, `cpa_rate`, `cpa_fattura`; `md_pagamento` (richiedi, pagata, non_pagata); tolti `str_corsi_richiedi_pagamento` e `str_corsi_pagato`; `ev_elenco` con il pagamento da `ev_pagamenti`.
- Motore: `md_righe_scrivi`, `md_json`, `md_proposta` e `md_salva` portano VdS, centro di costo, conto e periodo; CP escluso dalla pagina Documenti.
- JS: vista `strcontrpass` (contratti, autorizzazione, rate da fatturare), pagamento nella fattura del fornitore, «→ Fattura del fornitore» dall'RP, stati di fatturazione e pagamento negli eventi.
- `lib/core.php`: SCHEMA_VERSIONE 136, VERSIONE_WEB v215.

### v214 — 06/12/2026 — RP come documento del motore con righe per evento e partecipante (schema 135)
- `ev_rp_documenti` (lib/eventi.php): tipo RP (`rp_tipo`, evadibile da LIF), tabella `md_righe_eventi` (riga → evento, `part_id` o `mzpart_id`, CHECK, FK senza cascata su eventi e partecipanti); migrazione di `str_rp` (stesso numero, confermati) e di `str_evento_costi` / `str_eventi.importo` non in RP (RP in bozza per fornitore e ambito, righe «a corpo»); DROP di `str_rp`, `str_evento_costi`, `str_eventi.rp_id`, `str_eventi.importo`; archivio cifrato `rp_costi_v214.json`.
- API: nuovi `rp_dati`, `rp_salva` (righe con articolo da `lif_voci` alla data dell'evento, prezzo del listino, origine = riga LIF; un evento in un solo RP, un fornitore, un ambito), `rp_azione` (conferma, riapri, elimina se nessun evento pagato e non in fattura); `str_rp_stampa` sul documento; `str_corsi` con gli RP dai documenti; `ev_elenco` calcola costo e RP dalle righe; `ev_rp`, `rp_mio`, `rp_ambito`, `rp_json`, `cp_richiedi($amb, $liv)`. Tolti `str_corso_importo`, `str_evento_costi_salva`, `str_rp_genera`, `str_rp_elimina`.
- JS: `renderRP`, `rpApri`, `rpVoci` (schermata RP); tolti `coPCostiHtml`, `coPCkLeggi`, `coPVoce` e le voci sotto l'evento. RP escluso da «Nuovo documento» e dalle azioni della pagina Documenti.
- `lib/core.php`: SCHEMA_VERSIONE 135, VERSIONE_WEB v214. `lib/vincoli.php`: tolto `str_rp`.

### v213 — 06/12/2026 — Flussi autorizzativi dei documenti, listini dei fornitori come documenti LIF (schema 134)
- Nuovo `lib/flussi.php`: `FLUSSI_DOC` (tipo «listini» → LIF), `flussi_doc_tabelle` (`md_teste.passo_aut`, `md_teste.data_fine`, tabella `md_approvazioni`), `flusso_doc`, `flusso_doc_proposta`, `flusso_doc_puo_proporre`, `flusso_doc_passi_aut`, `flusso_doc_puo_decidere`, `flusso_doc_proponi`, `flusso_doc_decidi` (uno/tutti, passi in ordine, rifiuto con motivo), `flusso_doc_storico`, `flusso_doc_notifica` (link `#lisforn/<id>`).
- `listini_fornitore_doc` (lib/listini.php): listini `tipo = fornitore` → documenti LIF (`md_teste`: data = valido dal, data_fine, oggetto = nome, riferimento = codice, stato in_autorizzazione/autorizzato/rifiutato/chiuso; righe `md_righe` con quantità 0), storico v210 → `md_approvazioni`, `str_evento_costi.listino_id` → FK `md_teste`, notifiche ripuntate; DROP da `listini` di tipo, fornitore_id e colonne di approvazione (con CHECK, FK e indici); permessi `listini_proposta` e `listini_autorizza` tolti.
- `listino_fornitore_prezzo` e nuovo `lif_voci` sui documenti LIF autorizzati; `listino_mio($id)` solo clienti; `lif_tipo`, `lif_mio`, `lif_sovrapposti`, `lf_json`, `lf_flusso`, `lf_puo_proporre`, `lf_richiedi`. API `lf_dati`, `lf_listino` (con storico), `lf_salva` (righe aggiornate per articolo, quelle usate non si tolgono), `lf_approva`, `lf_elimina` riscritte; stessi nomi JSON.
- `me.flussi` (ruolo dell'utente nel flusso), menu Listini fornitori per chi è nel flusso; pulsanti per `puoDecidere`; `acc_flusso` con la proposta dei flussi dei documenti; LIF escluso dalla pagina Documenti (`MD_SOLO_DA`, `md_salva`, `md_azione`).
- `lib/core.php`: SCHEMA_VERSIONE 134, VERSIONE_WEB v213, `require flussi.php`.

### v212 — 06/12/2026 — Righe della RdA nel motore dei documenti, OF solo da RdA autorizzata (schema 133)
- `md_rda_righe` (lib/motore_doc.php): copia di `rda_righe` in `md_righe` della testata della RdA (`qta` → `quantita`, `qta_disp` → nuova colonna `md_righe.qta_disp`), `origine_rda_riga_id` → `origine_riga_id`, `rda_offerte.riga_id` → `md_righe` (FK CASCADE); DROP di `rda_righe` e di `md_righe.origine_rda_riga_id`; archivio cifrato `rda_righe_v212.json`.
- `md_aggiorna_origini` senza il caso speciale RdA (ricalcolo normale); `md_proposta` da RdA legge `md_righe`, OF solo con RdA `autorizzata`, errore se non resta niente (`$vuotaOk` per la LP automatica della verifica).
- `md_of_controlla()` in `md_salva`: ogni riga di OF da una riga di RdA autorizzata, quantità ≤ richiesta − disponibile − altri OF, prezzo = offerta scelta per il fornitore o `listino_fornitore_prezzo` alla data. `MD_SOLO_DA` (OF, CON) toglie i tipi da «Nuovo documento». `md_salva` rifiuta il tipo RDA.
- API RdA (`rda_salva`, `rda_azione`, `rda_totale`, `rda_offerte_salva`, `rda_dettaglio`, `rda_dati`) su `md_righe` (`rda_testa()`). Origini di un documento: la RdA porta `rdaId` e si apre in #rda.
- `lib/core.php`: niente più CREATE di `rda_righe`, FK di `rda_offerte` aggiunta dalla migrazione; SCHEMA_VERSIONE 133, VERSIONE_WEB v212. `lib/integrita.php`: tolto il controllo su `rda_righe`.

### v211 — 06/12/2026 — Carreggiata con Nord, Sud, Ovest, Est (schema 132)
- `SG_CARREGGIATE`: N, S, O, E (più entrambe e i vecchi crescente/decrescente, ancora validi). `sg_carr_nome` per le direzioni.
- `sg_versi_calcola($dir, $vettore)`, `sg_vettori()` (primo e ultimo cippo), `sg_verso($aid, $carr)` e `sg_verso_richiesto()` (errore con suggerimento): il verso dei km si ricava dalla strada; usati in `sg_pkm`, `sg_punti`, `prog_posiziona` (anche nella chiave del tratto), `prog_verifica`, `sq_posizionamento_json`.
- `aut_elenco` restituisce `versi` per strada; JS: `czVerso`, `czCarrOpt` (quattro opzioni; i valori di prima mostrati con il nome), `czPronta`, `czChiave`, `czAntHtml` sul verso.
- `lib/core.php`: VERSIONE_WEB v211.

### v210 — 06/12/2026 — Approvazione dei listini dei fornitori (schema 132)
- `listini`: `approvazione` ENUM(proposto, autorizzato, rifiutato) DEFAULT autorizzato, `proposto_il/da`, `approvato_il/da`, `approvazione_note`, CHECK `ck_lis_appr` (solo i fornitori non autorizzati), indice `k_lis_appr` (`listini_approvazione`, lib/listini.php).
- Permessi Strade (azione): `listini_proposta` (di base chi ha M su listini_fornitori, str_pagamenti, str_eventi o str_eventi_mezzi, calcolato dopo le personalizzazioni) e `listini_autorizza` (di base `direzione`, altrimenti `titolare`); `FUNZ_SEZIONE` li lega a `listini_fornitori`.
- `listini_con_approvazione()`: flusso solo nella divisione Strade; Facility invariato.
- `lf_richiedi()` / `lf_puo_proporre()`; `lf_salva` mette «proposto» e notifica gli autorizzatori (`listini_notifica`, link `#lisforn/<id>`); nuovo `lf_approva` (autorizza / rifiuta con motivo, ricontrollo delle sovrapposizioni tra autorizzati); `lf_elimina` protetto (autorizzati solo con listini_fornitori M, mai se usato in `str_evento_costi`).
- Solo listini autorizzati in: `listino_fornitore_prezzo`, `str_forn_listino` (con `inAttesa`), `str_evento_costi_salva`, prezzi degli articoli, conteggio di docaz. Il controllo delle sovrapposizioni in `lf_salva` esclude i rifiutati.
- UI: scheda «Autorizzazione dei listini» (`lfRenderAut`, `lfDecidi`), colonna Autorizzazione, riquadro di stato nell'editor, «Salva e proponi», notifiche e hash `#lisforn/<id>` (`lfVai`), `VIEW_FUNZ.lisforn = "#lis"`.
- PR-05 della documentazione aziendale aggiornata. `lib/core.php`: SCHEMA_VERSIONE 132, VERSIONE_WEB v210.

### v209 — 06/12/2026 — Calendari e costi separati per ambito, voci di costo per partecipante con listino, impegni bloccanti nel programma (schema 131)
- Menu: viste `strcalmezzi` e `strcostimezzi` (righe `menu_cfg` sotto lo stesso padre di `strrisorse`); `strcalendario` e `strcorsi` restano per il personale. `calApri(amb)` e `coPApri(amb)` spostano `#calBox` e `#cpBox` nella vista; `str_eventi_dati&ambito=` filtra gli eventi e i permessi per ambito.
- `str_evento_costi`: `part_id` (FK `str_evento_part`, CASCADE) **oppure** `mzpart_id` (FK `str_evento_mezzi`, CASCADE), `listino_id` (FK `listini`, SET NULL), CHECK `ck_ec_uno`.
- `str_evento_costi_salva`: ogni riga richiede il partecipante (`d<id>` per il personale, `m<id>`/`a<id>` per i mezzi) e un articolo del listino del fornitore in vigore alla data dell'evento; importo dell'evento = somma delle voci. `str_corso_importo` dismesso; tolto l'importo a mano da `str_evento_salva` e `mz_evento_salva`.
- `str_forn_listino&data=`: listino in vigore alla data, con `listinoId`.
- `cp_togli_partecipante`: non si toglie dall'evento pagato o in RP chi ha voci di costo.
- `lib/squadre.php`: `sq_impegni` anche per le attrezzature (`a<id>`), `sq_impegno($s,$k)` sui giorni della squadra (max 14), avviso a livello errore.
- `prog_membro`, `prog_risorsa` rifiutano gli impegnati (la gru non segue il mezzo se è impegnata); `prog_valida` bloccata; `prog_copia` salta gli impegnati e restituisce `saltati`; `lib/squadretipo.php` li salta con avviso.
- UI: sotto-tabella delle voci (partecipante, articolo del listino, descrizione, UM, quantità, prezzo, importo), totali per partecipante, «stesso articolo a tutti»; elenco del programma con `.pg-it.impegnato` non trascinabile.
- `lib/core.php`: SCHEMA_VERSIONE 131, VERSIONE_WEB v209.

### v208 — 06/12/2026 — Mezzi e attrezzature: tipi di documento nel calendario e con costi, RP per ambito (schema 130)

- `lib/mezzidoc.php`:
  - `MZ_TIPI_CALENDARIO`, `MZ_TIPI_COSTI`;
  - `mz_costi_tabelle` (schema 130):
    - `doc_tipi_mezzi.calendario` / `costi` con CHECK `costi = 0 OR calendario = 1`, valori iniziali per codice; i tipi già usati negli eventi restano nel calendario;
    - `str_evento_mezzi`: `attrezzatura_id` (FK CASCADE), `mezzo_id` NULL, CHECK uno solo, UNIQUE per evento;
    - `str_rp.ambito` (personale | mezzi, CHECK);
  - `mz_chiave` («m12» / «a5»): `mz_ev_collega`, `mz_ev_esito` e `mz_evento_salva` per mezzi e attrezzature;
  - `mz_evento_salva`:
    - rifiuta i tipi senza calendario, salvo quello già dell'evento;
    - salva `importoTxt` se il tipo genera costi.
- `lib/doctipi.php`: `DOC_EXT` mezzi con `calendario` e `costi`; la vista `mezzi_doc_tipi` li espone.
- `api.php`:
  - `str_eventi_dati`: mezzi e attrezzature con chiave e genere;
  - `str_eventi_scadenze_mz`: anche le attrezzature (quelle senza documento non si propongono);
  - `ev_elenco`: partecipanti dei mezzi con chiave, `conCosti`;
  - `str_corsi` con `ambito` (per i mezzi solo `mt.costi = 1`); RP per ambito;
  - nuove funzioni `cp_richiedi`, `cp_evento`, `cp_ambito_unico`: permessi per ambito, nessun RP né richiesta mista;
  - stampa dell'RP con mezzi e attrezzature;
  - `str_mztipo_salva` con `calendario` e `costi`;
  - eventi nella scheda dell'attrezzatura.
- `lib/squadre.php`: gli impegni delle squadre leggono solo i mezzi.
- `assets/app.js`:
  - colonne e spunte 📅 e € nei tipi;
  - evento dei mezzi e delle attrezzature: elenco diviso, costo, chiavi stringa;
  - «Costi e pagamenti» con le schede Personale / Mezzi e attrezzature;
  - la vista si apre anche con `str_eventi_mezzi`.
- `index.html`: voce di menu «Costi e pagamenti».
- `lib/core.php`: SCHEMA_VERSIONE 130, VERSIONE_WEB v208, descrizione del permesso `str_pagamenti`.

### v207 — 06/12/2026 — Formazione interna: IO rev.08 e Disciplinare rev.03, banca domande modificabile, nessuna ripetizione in 12 mesi (schema 129)

- `lib/formazione.php`:
  - argomenti `mobili` (FI-14) e `ordine` (FI-15) con icone;
  - **tabella `fi_domande`** (schema 129): override e domande nuove. Colonne `id`, `argomento`, `livello` (CHECK 1-3), `img`, `attiva`, `testi` (JSON valido, per lingua `[testo, giusta, errata, errata, spiegazione]`), `modificato`, `modificato_da`. Una riga con `testi` sostituisce del tutto i testi del programma;
  - `fi_banca()`: unisce JSON e override, con stato programma/modificata/nuova;
  - `fi_dom($id,$l)` con ripiego in italiano; `fi_disponibili($l)`: solo le domande attive e tradotte nella lingua; `fi_meta` legge dalla banca;
  - `fi_domanda_salva`:
    - se cambia l'italiano senza `traduzioniValide`, toglie le traduzioni rimaste uguali;
    - le domande nuove prendono il numero da 901 per argomento;
  - `fi_domanda_ripristina`: una domanda nuova già usata in un test si disattiva invece di cancellarla;
  - `fi_traduci`: API Anthropic. La chiave è `fi_ai_chiave`, cifrata con `posta_cifra`; il modello è `fi_ai_modello`, default `claude-sonnet-4-5`;
  - `fi_scegli($dip,$l,$mese)`:
    - escluse le domande viste negli ultimi `FI_MESI_NO_RIPETI` = 12 mesi;
    - se non bastano si riprendono le viste da più tempo;
    - sotto le 20 disponibili nella lingua si completa in italiano;
  - `fi_app_stato`: materiali solo `it` e lingua dell'anagrafica (`cittadinanze_lingue`).
- `api.php`:
  - `fi_domande` restituisce la banca con stato, lingue e immagini;
  - nuove azioni `fi_domanda` (GET), `fi_domanda_salva`, `fi_domanda_ripristina`, `fi_traduci`, `fi_ai_chiave`.
- `assets/app.js`:
  - scheda Domande con filtri per lingua, argomento e stato, e ricerca;
  - editor nel dialogo: campi per lingua, RTL per arabo e urdu, anteprima dell'immagine, «Proponi traduzioni» o link a Google Traduttore;
  - il pulsante di ripristino è in fondo e la copia in cima la fa `azioniDoppie`.
- `lib/riorganizza.php` (`$v < 129`: `fi_domande_tabella`), `lib/vincoli.php`, `lib/core.php` (SCHEMA_VERSIONE 129, VERSIONE_WEB v207).
- `lib/modelli`:
  - `formazione_<l>.json`: 448 domande × 9 lingue, schede FI-14/FI-15, righe aggiunte a FI-02/06/08;
  - `formazione_doc_<l>.json`: `ASPI-IO` (110 blocchi) e `ASPI-DISC` (55 blocchi);
  - 26 immagini nuove `fi_sch_IO_*.jpg`, `fi_sch_FOD_*.jpg`, `fi_sch_EM_TEST_*.jpg`.
- **Produzione:**
  - originali ASPI-IO e ASPI-DISC (PDF alleggeriti con ghostscript a 110 dpi) collegati al cliente 9;
  - «genera»: 34 documenti creati e 191 aggiornati.
- **Prove in locale:**
  - 12 test mensili simulati: 240 domande distinte, 0 ripetizioni, 6-7 immagini per test;
  - editor: nuova domanda solo in italiano (esclusa dalle altre lingue), aggiunta della traduzione rumena, modifica dell'italiano (traduzioni tolte), ripristino;
  - app in rumeno: test con 6 immagini; documenti solo in italiano e rumeno;
  - HTML di ASPI-IO in arabo (RTL) e rumeno.

### v206 — 06/12/2026 — Formazione interna: documenti del committente e test con immagini (schema 128), app 1.11.0

- `lib/formazione.php`:
  - argomento `schemi` (FI-13); `FI_DOMANDE` 20, `FI_MAX_BASE` 4, `FI_MIN_IMG` 6;
  - `fi_meta` (livello e immagine da `meta` di `formazione_it.json`), `fi_img_file` (solo `sch:` → `lib/modelli/fi_sch_*.jpg` e `fig:` → `fi_fig_*.svg`), `fi_img_uri` (data URI per l'app);
  - `fi_scegli` riscritta: una domanda per argomento, poi quelle con immagine fino al minimo, al massimo 3 per argomento e 4 di base;
  - documenti: `fi_doc_testi`, `fi_doc_html` (blocchi h, p, li, ol, nota, img, tab; tabella CRI), `fi_doc_salva` (idempotente su committente + lingua + codice + tipo), `fi_genera_doc` (solo per i committenti con gli originali; DI 2019 per tutti), `fi_originali_importa` (solo PDF);
  - `fi_genera` genera anche i documenti; `fi_materiali` segna IGSA anche i documenti «CODICE · titolo».
- `lib/modelli`:
  - `formazione_<lingua>.json` con 222 domande e la scheda FI-13; `meta` in quello italiano;
  - `formazione_doc_<lingua>.json` (9 documenti, `cri` nell'italiano);
  - immagini `fi_sch_*.jpg` (ritagli degli schemi) e `fi_fig_*.svg` (scene e cartelli disegnati).
- `api.php`: `fi_img` (GET, permesso `str_formazione`); `fi_domande` con livello e immagine.
- `aggiorna.php`: `importa_strade` con `formazione` (originali in base64 + generazione) per caricare i documenti senza accesso.
- `assets/app.js`: immagini e livello nella banca domande e nel dettaglio del test; testi a 20 domande e 13 schede.
- `app/app.js` 1.11.0: immagine nella domanda e nella correzione, visore a tutto schermo; documenti raggruppati per codice.
- Caricati in produzione per Autostrade per l'Italia (cliente 9): 8 originali e 191 documenti (schede e traduzioni).

### v205 — 06/12/2026 — Formazione interna sicurezza (schema 128), app 1.10.0

- `lib/formazione.php` (nuovo):
  - costanti `FI_LINGUE` (it, ar, ro, bn, en, sq, fr, ur, mk), `FI_RTL`, `FI_ARGOMENTI` (12), 15 domande in 15 minuti, soglie 80/60;
  - `fi_tabelle` (migrazione 128), testi `fi_testi` con ripiego sull'italiano, scheda HTML autonoma `fi_scheda_html` con 12 icone SVG originali;
  - `fi_genera`: documenti per committente × lingua in Sicurezza › Formazione interna, aggiornati se esistono già;
  - scelta delle domande `fi_scegli`, assegnazione idempotente `fi_assegna` / `fi_assegna_tutte` (cron), correzione;
  - dati del back office `fi_dati`, refresh `fi_refresh_programma` (evento + partecipanti + notifica al docente) e `fi_refresh_salva` (chiusura con `ev_registra_esito`), API dell'app `fi_app_*`.
- `lib/modelli/formazione_<lingua>.json`: per ogni lingua 12 schede `{t, st, si, no, n, f}` e 120 domande `[testo, giusta, errata, errata, spiegazione]`. `aggiorna.php` accetta solo file piatti in `lib/modelli`.
- `api.php`:
  - nuove chiamate `fi_*` (dati, test, schede, domande, genera, materiale, azioni, refresh, foto, stampa);
  - `str_corsi` limitata a `ambito = 'personale'`;
  - `str_evento_salva` salva `importo` se l'evento non ha voci di costo e non è pagato o in un RP;
  - `allegato_carica` salva la `lingua` dei documenti.
- `lib/app.php`:
  - chiamate `app_fi_test`, `app_fi_consegna`, `app_fi_refresh` e `app_fi_refresh_salva`;
  - allegati di tipo `formazione` e `fiFoto`;
  - `formazione` in `app_stato`.
- `lib/core.php`:
  - funzioni `str_formazione`, `app_formazione` e `app_formazione_docente`, con i permessi predefiniti;
  - descrizioni rinominate;
  - schema 128, versione web v205.
- `lib/riorganizza.php`, `lib/vincoli.php` (etichette delle tabelle), `lib/cron.php` (assegnazione mensile).
- `index.html` e `assets/app.js`:
  - vista `strformazione` con 5 schede (test, azioni, refresh, materiale, domande) e dialogo `fiDlg`;
  - campo «Costo (€)» nell'evento del calendario;
  - Costi formazione e visite con «nessun costo» per gli eventi senza importo.
- `app/app.js` (1.10.0) e `app/lingue/*.json`:
  - test con timer, risposte salvate sul telefono e 3 tentativi di consegna;
  - risultato con correzione, anche da destra a sinistra;
  - materiale per committente nei Documenti importanti;
  - report del docente (verbale, foto, esiti);
  - 53 nuove stringhe in 12 lingue.
- Prove:
  - sul gestionale: generazione delle schede (108 documenti), filtri, azioni, refresh, materiale, banca domande in bengalese, costo dall'evento;
  - nell'app (Playwright, Pixel 7) in italiano e in rumeno: test completo con correzione, materiale per committente, scheda, schermate del docente.

  Dati di prova tolti dalla copia locale.

### v204 — 06/12/2026 — Allineamenti dell'interfaccia

- `index.html`: `progBtn` e `azBtn` in `div.hdgrp`.
- `assets/app.css` (in fondo, «v204 allineamenti»):
  - `header.top` senza a capo, figli fissi alti 52 px; `nav.tabs` flessibile con a capo interno, voci alte 52 px centrate;
  - variabili `--ctl-h` (32 px) e `--ctl-hs`; stile base per input, select, `.btn`, `.ss-btn` fuori dalle tabelle e da header/editor dei menu;
  - `.filters`, `.mzf` e `.frm` allineati in basso; `.toolbar:has(>.filters)` in basso;
  - punti di rottura 1920/1900/1700/1440;
  - `.gsep` senza maiuscolo.
- Prova automatica degli allineamenti (Playwright): misura i controlli di ogni riga flessibile in tutte le viste; da 41 viste con differenze a 2 con differenze volute.

### v203 — 06/12/2026 — Istruzioni operative nella Documentazione aziendale

- `lib/docaz_io.php` (nuovo):
  - `DOCAZ_ISTRUZIONI` IO-03.1, IO-03.2, IO-03.3, IO-04.1, IO-04.2, IO-04.3, IO-04.4, con la chiave `padre` (stessa struttura di `DOCAZ_PROCEDURE`, costruite con `docaz_procedura`);
  - indicatori `docaz_ind_io0xx`: stato_mese, costi, collegamenti_extra con `SQL_ORE_CELLA`, str_squadre_tipo, str_segn_righe.dist_lavori, str_cont_giorni, str_contabilita.
- `docaz_dati` mette le istruzioni dopo la loro procedura; `docaz_elenco_proc` per l'elenco dei documenti; i riferimenti della procedura elencano le sue istruzioni; testi delle note `io_NN_N_note`.

### v202 — 06/12/2026 — Documentazione aziendale per processi ISO 9001 (schema 127)

- **Schema 127** (`docaz_tabelle`):
  - `docaz_testi` (azienda, chiave, testo; chiavi in `DOCAZ_TESTI`, `pr_NN_note`, `tr_<codice>_finalita|destinatari|conservazione`);
  - `docaz_revisioni` (azienda, documento, numero, data, impronta sha1, impronte per sezione in JSON, descrizione).
- `lib/docaz.php`:
  - blocchi `h`, `p`, `ul`, `ol`, `tab` (con `matrice`), `albero`, `txt` (`da_txt`), `vol` per i blocchi variabili;
  - `docaz_dati` restituisce i `documenti` MQ, PR-01…PR-18, ALL-A…ALL-D;
  - `docaz_revisiona` (sotto `GET_LOCK`): confronta l'impronta dei blocchi non variabili con l'ultima revisione e registra le sezioni cambiate e i testi modificati dopo la revisione precedente;
  - `docaz_manuale` (punti 1-10 della norma; `DOCAZ_NORME`, `DOCAZ_GLOSSARIO`);
  - `docaz_matrice` (ruoli × funzioni da `permessi_div`), `docaz_responsabili`, `docaz_flussi`, `docaz_passi` (approvatori, soglie, saltabile/seSalta);
  - `docaz_tecnica` (ALL-A);
  - `docaz_n` restituisce null se la query non è possibile, NAN se non ci sono dati.
- `lib/docaz_proc.php`:
  - `DOCAZ_PROCEDURE` (titolo, funzioni, ingressi/uscite, scopo, campo, riferimenti, modalità, stati, flusso, autorizzazioni, registrazioni, modelli, indicatori);
  - `docaz_procedura`;
  - modelli: `docaz_mod_preventivo` / `docaz_mod_contratto` (versioni `preventivi_modelli` / `contratti_modelli` o modello di partenza), `docaz_mod_hr` (`str_hr_modelli` con i CCNL), `docaz_mod_magazzino`, `docaz_mod_segnalazioni`;
  - indicatori `docaz_ind_*`.
- `lib/docaz_priv.php`:
  - `DOCAZ_TRATTAMENTI` (10 trattamenti con le tabelle) e `docaz_campi` (`DOCAZ_DATI_PERSONALI` sui nomi delle colonne);
  - `docaz_registro` (ALL-B), `docaz_misure` (ALL-C), `docaz_informativa` (ALL-D).
- `api.php`: `docaz_testo_salva` (amministratore dell'azienda, testo vuoto = proposto, registro `docaz_testo`).
- `assets/app.js`: vista per documento (intestazione con codice e revisione, storico delle revisioni), modifica dei testi in pagina, stampa con salto pagina per documento.

### v201 — 06/12/2026 — Documentazione aziendale (schema invariato 126)

- `lib/docaz.php` (nuovo): `docaz_dati($az)` restituisce i capitoli con sezioni a blocchi (`h`, `p`, `ul`, `ol`, `tab`, `albero`):
  - `docaz_organizzazione`: usa `org_aree`, `org_schema_json`, `nomine_elenco`, `permessi_div`, `ruoli_div`, `funzioni_div_attive`, `ruoli_solo_app`, `FUNZ_AREE`, `funzione_attiva`;
  - `docaz_flussi`: flussi salvati più quello delle ferie da `ferie_flusso` dove `str_ferie` è attiva;
  - `DOCAZ_PROCEDURE`: testi base delle procedure, completati con flusso, `ferie_cfg`, costanti degli stati e `md_tipi` per genere;
  - `docaz_tecnica`: versioni da PHP e `VERSION()`, moduli dal primo docblock di ogni `lib/*.php`, statistiche da `information_schema`, backup da `allegati/backup_db`, integrazioni dalle chiavi delle impostazioni (mai i valori);
  - `docaz_privacy`: misure, `str_doc_tipi.sensibile`, `str_campi_sensibili_<az>`, ruoli con `str_dip_sensibili`, censimento dei campi personali con `DOCAZ_DATI_PERSONALI` su `DOCAZ_TABELLE_PERSONALI`, DPO da nomine.
- `lib/modelli/rilasci.json`: generato da `deploy/rilasci.py` dai documenti del repository (RESOCONTI, APP_VERSIONI, REGOLE_SVILUPPO, STILE_IGSA) e da git; `github_push.sh` lo rigenera e lo pubblica dopo ogni push.
- `api.php`: `docaz_dati` (GET, `richiedi_amministratore`, aziende amministrate).
- `assets/app.js`: vista `docaz` (`daApri`, `daRender`, `daBlocco`, `daAlbero`), stampa da un iframe con documento blob, Word come `.doc` HTML; voce di menu in Amministrazione.

### v200 — 06/12/2026 — Sezione Database (schema 126)

- `lib/dbstudio.php` (nuovo):
  - v126 `dbs_tabelle` (tabelle `dbs_query` e `dbs_tabelle`);
  - `dbs_richiedi` (amministratore generale);
  - `dbs_controlla`: scheletro della query senza commenti e stringhe (i nomi tra apici inversi restano); istruzione unica di lettura; parole e schemi vietati; `DBS_VIETATE_TAB` e `DBS_VIETATE_COL`; niente `*` su tabelle con colonne segrete;
  - `dbs_esegui`: connessione a parte, `START TRANSACTION READ ONLY`, `SET STATEMENT max_statement_time`, 5.000 righe;
  - `dbs_struttura` (information_schema);
  - `dbs_def_campo`, `dbs_fk_sql`, `dbs_ddl` (anteprima o esecuzione con registro), `dbs_archivia` (archivio cifrato).
- Endpoint:
  - `dbs_struttura`, `dbs_esegui`, `dbs_query_salva`, `dbs_query_elimina`;
  - `dbs_tab_crea` (se si ferma a metà, toglie la tabella), `dbs_tab_desc`, `dbs_campo_salva`, `dbs_campo_elimina`, `dbs_indice`, `dbs_tab_elimina`.
- `assets/app.js`: vista `dbstudio` (editor con Ctrl+Invio e Tab, esportazione in Excel, diagramma SVG delle relazioni a uno o due livelli, editor delle tabelle `cx_`).
- `api.php`: corretti i messaggi «{$nome}» dei tipi di documento (la variabile non veniva sostituita perché seguita da «»»).

### v199 — 06/12/2026 — Ordine dei permessi

- `acc_permessi`: funzioni ordinate per area e sezione come in `FUNZ_AREE`, con le azioni sotto la loro sezione.

### v198 — 06/12/2026 — Organigramma e nomine (schema 125), app 1.9.0

- `lib/organigramma.php` (nuovo):
  - v125 `org_tabelle`:
    - tabelle `org_esterni`, `org_schemi` (aziendale o sicurezza per area, CHECK), `org_nodi` (albero con padre, tipo, tipo di nomina collegato), `org_nodi_persone` (dipendente oppure esterno, CHECK);
    - tabelle `nomine_tipi` (`NOMINE_TIPI_BASE`), `nomine` (date e scadenza con CHECK), `nomine_aree`;
    - allegati del tipo `nomina`;
  - funzioni `nomina_stato`, `nomine_elenco`, `org_schema_json`, `org_copia_nodi`, `org_aree_dipendente`;
  - `org_avvisi` (una volta al giorno, dalla chiamata `notifiche`).
- Endpoint:
  - `org_dati`, `org_schema`, `org_schema_salva`, `org_schema_elimina`;
  - `org_nodo_salva`, `org_nodo_sposta` (controllo dei cicli), `org_nodo_elimina`;
  - `org_esterno_*`, `nomina_tipo_*`, `nomina_salva`, `nomina_elimina`;
  - app `app_organigramma`.
- Funzioni `organigramma` (Facility e Strade) e `app_organigramma`, con i livelli di base in `permessi_div`; nuove tabelle in `DB_CREAZIONE`.
- `assets/app.js`: vista `organigr` (albero in CSS, trascinamento, finestra della casella, nomine, esterni, tipi).
- App 1.9.0: `orgVista` (dati in kv «org» per l'uso senza rete), 11 testi nuovi nelle 12 lingue.

### v197 — 06/12/2026 — Listini unificati e listini fornitori (schema 124)

- `lib/listini.php` (nuovo):
  - v124 `listini_unifica`:
    - `listini` con `tipo`, `codice` (unico per azienda), `divisione_id`, `fornitore_id`, `ribasso`; CHECK `ck_lis_tipo`, `ck_lis_rib`;
    - `listino_righe` con `note`, prezzo DECIMAL(14,4);
    - `str_listini` / `str_listino_righe` → `listini` / `listino_righe`; le FK di AQ, attuativi, ODL e contabilità ripuntate con gli id nuovi;
    - `str_forn_listino` → listini fornitore e articoli SER; `str_evento_costi.voce_id` → `articolo_id`;
    - `articoli_fornitori.prezzo` / `data_prezzo` → `articoli_ultimo_acquisto`;
    - copia in `allegati/archivio/listini_v124.json.p7m`;
  - funzioni `listino_mio`, `listino_fornitore_prezzo`, `listino_stato`.
- `api.php`:
  - nuovi endpoint `lf_dati`, `lf_listino`, `lf_articoli`, `lf_salva` (controllo dei periodi sovrapposti per articolo e fornitore), `lf_elimina`;
  - listini Facility e Strade sulla testata unica, filtrati per tipo e divisione;
  - `anag_dati`: `prezziFornitori` e `ultimiAcquisti` per articolo;
  - `art_salva`: solo la codifica;
  - RdA: prezzo dal listino in vigore;
  - `str_forn_listino` letto dai listini; tolto `str_forn_listino_salva`.
- Funzione `listini_fornitori` in Facility e Strade (area Acquisti), con il livello di base calcolato in `permessi_div`.
- `lib/prjimporta.php`: l'ultimo prezzo va in `articoli_ultimo_acquisto`; su `articoli_fornitori` solo la codifica.
- `lib/strade.php`, `lib/stocont.php`, `lib/integrita.php`: tabelle nuove.
- `assets/app.js`:
  - vista `lisforn` (`lfApri`, `lfEditor`, `lfImporta`);
  - `artPrezziHtml` nella scheda articolo;
  - corsi: `flApri` apre i listini fornitori.

### v196 — 06/12/2026 — Utente delle anomalie

- `anom_dati`: `utente` (`creato_da`; per i record di prima `segnalato_da`, o «sistema» se GPS) e `utenteNome` (da `utenti`).
- `anRender`: colonna «Creata dall'utente», anche nella ricerca.

### v195 — 06/12/2026 — Creato e creato da (schema 123)

- `lib/vincoli.php`:
  - `DB_CREAZIONE` (57 tabelle) e `DB_CREATO_DA_PRIMA` (16);
  - v123 `creazione_colonne`:
    - aggiunge `creato DATETIME NULL DEFAULT CURRENT_TIMESTAMP` e `creato_da VARCHAR(60) NOT NULL DEFAULT ''`, con i record esistenti vuoti;
    - date e autori dallo `storico_modifiche` («nuovo»);
    - viste di dipendenti e cantieri ridefinite;
    - registro `creazione_v123`;
  - `sql_creato_da`: aggiunge `creato_da = COALESCE(@igsa_utente, '')` alle `INSERT … VALUES` (anche con più righe e con ON DUPLICATE KEY) che non lo indicano.
- `lib/core.php`:
  - classe `IgsaPDO` (prepare/exec/query passano da `sql_creato_da`), attiva solo con lo schema ≥ 123;
  - `@igsa_utente` vale «sistema» alla connessione e l'username in `utente_corrente`.
- `lib/app.php`: `@igsa_utente` impostato in `app_contesto` e all'attivazione del telefono.
- `copia_riga`: la copia prende data e autore nuovi.
- Scartato il valore predefinito `DEFAULT (COALESCE(@igsa_utente, ''))`: MariaDB lo calcola una volta per tabella, riusa il valore tra connessioni diverse e ha mandato in crash il server di prova.
- `v_cantieri_strade`: una sola definizione, `riorg_viste_cantieri`, con `tipo_lavorazione_id` se c'è; `sqt_tabelle` la richiama.

### v194 — 05/12/2026 — Ruoli e permessi a pagine

- `acc_permessi`: ogni funzione ha la sua `area` (`funz_area`, da `FUNZ_AREE`); in più l'ordine delle aree (`aree`).
- `renderAccPermessi`:
  - pulsanti `data-pmarea` (stato in `S.pmArea`);
  - «Salva permessi» in alto e in basso (`data-pmsave`).
- `assets/app.css`: `.perm-scroll` (riquadro alto quanto lo schermo, barre di scorrimento a vista, intestazione e prima colonna ferme).

### v193 — 05/12/2026 — Funzioni delle divisioni (schema 122)

- `lib/funzdiv.php` (nuovo):
  - costanti `FUNZ_SEZIONE` (azioni → sezione), `FUNZ_AREE`, `FUNZ_SIMILI`;
  - funzioni `funz_native`, `funz_scelte`, `funzione_attiva`, `funzione_spenta`, `funzioni_div_attive`, `funz_catalogo`;
  - v122 `funz_tabelle`: `divisioni_funzioni` (PK divisione + funzione, FK su divisioni con cascata, CHECK su `attiva`). Contiene solo le scelte dell'amministratore: senza riga, la funzione nativa è accesa.
- `lib/core.php` `permesso()`: una funzione spenta nella divisione vale N per tutti, amministratore compreso.
- `api.php`:
  - `pubblico()` manda i permessi calcolati dal server;
  - `acc_permessi` esclude le funzioni spente (`spente`);
  - nuovi endpoint `funzdiv_dati` e `funzdiv_salva` (registro `funzdiv_salva`).
- `lib/app.php` `app_funzioni`: escluse le funzioni dell'app spente.
- `assets/app.js`:
  - `perm()` per l'admin rispetta le funzioni spente;
  - vista `funzdiv` (`fdApri`, `fdRender`);
  - nota sulle funzioni spente in Ruoli e permessi.

### v192 — 05/12/2026 — Copie cifrate, app 1.8.0

- `lib/backup_cifra.php` (nuovo):
  - certificato pubblico `BACKUP_CERTIFICATO` (RSA 4096);
  - `backup_cifra_file` (`openssl_cms_encrypt`, AES-256, DER → `.p7m`, l'originale si cancella);
  - `backup_cifra_esistenti` (backup_db, backup_azzeramenti, archivio).
- `lib/backup_db.php`: la copia si cifra subito; tiene le ultime 30 (`db_*.sql.gz*`).
- `api.php` azzeramento: la copia JSON si cifra prima di cancellare (se la cifratura non riesce, non si cancella niente).
- `aggiorna.php`: `backup_db_elenco` con `cifrato`; `backup_db_scarica` accetta `.p7m` e i nomi con nota; `stato` con `cifratura`.
- `lib/core.php` `aggiorna_schema`: `GET_LOCK('igsa_aggiorna_schema')`, poi rilegge la versione.
- `lib/app.php` `app_dispositivo`: dopo 30 giorni senza uso il dispositivo si revoca (`revocato_da` = scaduto) e risponde 401.
- App 1.8.0 (`app/app.js`, `app.js?v=11`, cache `igsa-app-11`):
  - `DB.get/put/tutti` cifrano con AES-GCM (`impacchetta`/`spacchetta` per i Blob);
  - chiave dei dati casuale, protetta con PBKDF2 (200.000 giri) dal PIN di 6 cifre (`pinSalva`, `pinApri`);
  - passaggio dalla 1.7: vecchio PIN, poi `cifraTutto`;
  - token letto solo dopo lo sblocco;
  - 4 testi nuovi tradotti nelle 12 lingue.
- Strumenti (non nel programma): `deploy/scarica_backup.py` scarica e decifra con la chiave privata in `deploy/`.

### v191 — 05/12/2026 — Vincoli nel database, sicurezza (schema 121)

- `lib/vincoli.php` (nuovo), v121 `vincoli_applica`:
  - `DB_FK_NUOVE` (59 FK, aggiunte solo se non ci sono orfani);
  - `DB_ORFANI_NULL` (`import_file.categoria_id`: 1.684 riferimenti svuotati);
  - `DB_FK_RESTRICT` (23 FK portate a RESTRICT);
  - `DB_CHECK` (28 CHECK con messaggio, aggiunti solo se i dati li rispettano; 3 saltati e registrati) e `ck_b_<tabella>_<campo>` sui tinyint sì/no;
  - `dipendenti.nominativo_norm` colonna generata STORED;
  - `conv_maiuscole` archiviata in `allegati/archivio/conv_maiuscole_v121.json` e tolta;
  - tolta `dipendenti.token_timbra`;
  - viste dei dipendenti ridefinite (`riorg_viste_dipendenti`), le altre ricreate con la collation della connessione;
  - registro `vincoli_v121`.
- Database → programma:
  - `vincolo_messaggio` (errori 4025, 1451, 1452, 1062, 1048) nel gestore delle eccezioni di `api.php`, con risposta 400;
  - `fk_figli` in `usi_record`;
  - `TAB_ETICHETTE`.
- `lib/core.php`:
  - `db()` esegue `SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci`;
  - HSTS in `json_out`.
- `lib/integrita.php`: `USI_RECORD` corretto (servizio, frequenza, conto ricavi su `cantieri_facility`).
- Timbratura via link:
  - `timbra` e `tb_*` rispondono 410, `tb_pagina` è tolta;
  - «La mia giornata» non usa più `tb_link`;
  - tolti i pulsanti del link dalla scheda del dipendente.
- `aggiorna.php`:
  - scadenza della chiave dopo 14 giorni senza uso (`deploy_scaduta`);
  - email agli admin al massimo una volta l'ora (`deploy_avviso`);
  - `deploy_chiave` azzera ultimo uso e avviso.
- `index.html`:
  - meta Content-Security-Policy;
  - xlsx, pdf-lib e leaflet in `assets/`, non più da cdnjs;
  - tolti i gestori in linea (`data-noinvio`, `data-dlgchiudi`).
- Nota: durante il rilascio la migrazione è partita due volte in parallelo (è ripetibile, nessun danno). Nella prossima versione aggiungo un blocco (GET_LOCK).

### v190 — 05/12/2026 — Senza intelligenza artificiale

- `lib/posta.php`: tolta `posta_ai` (chiamata alle API di Anthropic) e il suo uso nella creazione della richiesta; `posta_config` cancella `ai_chiave`, `ai_modello`, `ai_attiva` dall'impostazione `posta_in` se ci sono (registro `posta_ai_tolta`).
- `api.php` `posta_config`/`posta_config_salva` e `assets/app.js` (configurazione della casella): tolti i campi dell'AI.

### v189 — 05/12/2026 — Tipologie degli articoli, storico contabilità del committente (schema 120)

- `lib/articoli.php` (nuovo):
  - v120 `art_tipi_tabelle`:
    - `articoli_tipi` (CON, MER, ATT, DPI, SER, ALT con `movimenta` e la vecchia macro-categoria);
    - nell'anagrafica: `articoli.tipo_id` (NOT NULL, FK), `movimenta`, `descrizione_estesa`, `aggiornato`, `aggiornato_da`; tolte `categoria` e `dpi`;
    - `str_voci` diventa articoli CON (FK di `str_listino_righe`, `str_contabilita`, `md_righe.voce_id` verso `articoli`) e resta come vista.
  - Funzioni: `art_tipi`, `art_tipo_codice`, `art_voce_crea`, `art_descrizioni`.
- `lib/stocont.php` (nuovo):
  - v120 `sto_tabelle`: `sto_cont_importazioni`, `sto_cont_odl`, `sto_cont_rapportini`, `sto_cont_righe`; vista `v_sto_cantieri`.
  - Importazione incrementale con impronta per rapportino: `sto_importa_inizio`, `sto_importa_lotto`, `sto_importa_chiudi`.
  - `sto_collega` (certo / quasi certo); `sto_classifica` (`STO_TIPI_LAV`, `sto_tipi_testo`); `sto_proposta`.
- Endpoint:
  - `sto_dati`, `sto_rapportino`, `sto_importa_*`, `sto_collega`, `sto_proposta`, `sto_proposta_applica`;
  - `aggiorna.php` `storico_cont`;
  - `prog_dati` e `prog_cantieri` con `chiusi`;
  - cantieri con `committente`;
  - `art_salva` con `tipoId`, `movimenta` e `descrizioneEstesa`.
- Gestionale:
  - vista `strstorico`;
  - articoli con tipologia e movimenti;
  - «Proponi da storico» (`stoProponi`) in prestazione e contabilità;
  - stato del cantiere con il committente;
  - casella dei chiusi nella programmazione.
- Importati i rapportini ASPI (`strumenti/storico-contabilita/importa_prod.py`).

### v188 — 05/12/2026 — Ferie e permessi; app 1.7.0 (schema 119)

- `lib/ferie.php` (nuovo):
  - v119 (`ferie_tabelle`): `pers_ferie` (estensione del documento FER in `md_teste`: dipendente, passo), `pers_ferie_giorni` (chiave ferie+data+tipo; ore per i permessi), `pers_ferie_eventi` (storico con l'istantanea dei giorni), vista `v_pers_ferie`, `notifiche.link`; `str_ferie` dato a chi ha già `str_personale` personalizzato.
  - Logica: `ferie_flusso` (flussi tipo `ferie`, proposta `ferie_flusso_proposta`: direzione → personale); `ferie_scrivi` (nuova o rettifica: revisione+1, passo 1); `ferie_azione` (approva per passo, rifiuta con motivo, annulla); `ferie_notifica` (campanella + email); `ferie_dettaglio` (colleghi con lo stesso ruolo); `ferie_giustificativi` (FE/RO per la rilevazione); `ferie_scadenze` / `ferie_blocco` (impostazione `ferie_cfg_<az>`, spenta di base).
- `DOC_GENERI['ferie']` (FER). Funzioni `str_ferie` (sezione) e `app_ferie` (app).
- Endpoint:
  - gestionale: `ferie_dati`, `ferie_doc`, `ferie_salva`, `ferie_azione`, `ferie_param_salva`;
  - app: `app_ferie`, `app_ferie_doc`, `app_ferie_salva`, `app_ferie_azione`, `app_notifiche`, `app_notifiche_lette`;
  - `acc_flusso` con la proposta per tipo;
  - `presenze` con `assenze`.
- Blocco della timbratura d'inizio in `app_sync` e `tb_registra` (link). `app_stato` restituisce `ferie` e `notificheNuove`.
- Gestionale: vista `strferie` (calendario, elenchi, documento, tabella del mese, scadenze), `#ferie/<id>` dalle notifiche, tipo di flusso «Ferie e permessi», giustificativi nella rilevazione e nell'Excel.
- App: `ferieVista`, `ferCalVista`, `ferDocVista`, `ferMieVista`, `ferDaVista`, `notificheVista`. Traduzioni `*_v188.py`.
- `lib/backup_db.php`: le viste entrano nel backup (`backup_db_viste`, ordinate per dipendenza, senza DEFINER).

### v187 — 05/12/2026 — App 1.6.0: mezzi e attrezzature (schema 118)

- v118 (`doc_tipi_operai`): `doc_tipi_mezzi.operai` (tipi visibili nell'app, iniziali in `MZ_TIPI_OPERAI`), vista `mezzi_doc_tipi` con `operai`, permesso `app_mezzi`.
- `lib/app.php`: `app_mezzi` (elenco in uso con n. manuali e documenti), `app_mezzo` (manuali del modello + documenti dei tipi `operai`), `app_mezzo_file`; endpoint `app_mezzi`, `app_mezzo`, `app_allegato&tipo=mezzo`.
- App: `mezziVista`, `mezzoVista` (file salvati come `mzf-<id>`, esclusi dalla pulizia). Traduzioni `*_v187.py`.
- Gestionale: spunta «📱 visibile agli operai nell'app» nei tipi di documento dei mezzi.

### v186 — 05/12/2026 — Tipi di documento unificati (schema 117)

- `lib/doctipi.php` (nuovo): `doc_tipi_unifica` (v117); `doc_radice`, `doc_gruppo`, `doc_tipo_scrivi`, `doc_tipo_crea`, `doc_tipo_elimina`, `doc_tipo_codice`; `mz_modello_crea`, `mz_cat_tipo`; viste `str_doc_tipi` e `mezzi_doc_tipi` (ordine = gruppo × 1000 + tipo; in_app ereditato).
- v117:
  - `doc_categorie.nome` VARCHAR(120) e `in_app`;
  - radici con ambito `personale` e `mezzi`, gruppi come sottocategorie;
  - `str_doc_tipi` → `doc_tipi_personale` e `mezzi_doc_tipi` → `doc_tipi_mezzi` (tolti nome, gruppo, ordine, attivo; `categoria_id` NOT NULL UNIQUE con FK);
  - `mezzi_modelli` e `mezzi/attrezzature.modello_id` (tolto `modello_cat_id`); allegati `mz_modello`;
  - sezioni dell'app → «Comunicazioni al personale» con `in_app`; tolta `app_documenti`; `app_letture` → FK su `allegati`.
- Scrittori dei tipi: `personale_inizializza`, `dip_tipi_contratto`, `dip_doc_import_piano`, `hr_inizializza`, `mz_inizializza`, `mz_import_piano`, `str_doctipo_salva/elimina`, `str_mztipo_salva/elimina`, `str_mz_modello_salva`.
- `doc_categorie_salva` a tre livelli con `inApp`. Pagina «Tipi e categorie dei documenti» ad albero con «Proprietà ›» e «+ Nuovo tipo».
- App: `app_doc_sql` (categorie «nell'app» + fascicolo personale + documenti dei mezzi), `app_doc_sezioni`, `app_doc_letture`. Gestionale: tolta la condivisione per documento (`appdoc_condividi`).
- Provata sulla copia del database di produzione: 69 tipi del personale, 21 dei mezzi, 171 modelli, 1.684 manuali spostati sui modelli.

### v185 — 05/12/2026 — Utenti dell'app e ruoli solo app, documenti importanti, tipi negli allegati delle anagrafiche (schema 116)

- `lib/app.php`: `app_tabelle_4` (v116); `app_funzioni`/`app_puo`/`app_richiedi` dai permessi `app_*` del ruolo dell'utente collegato; `utente_solo_app`; `app_accedi` (utente e password, token del dispositivo con `utente_id`) al posto di `app_attiva`; `app_password`; `app_dispositivo` richiede l'utente; documenti importanti (`app_doc_importanti`, `app_doc_condividi`, `app_doc_letture`, evento `lettura` in `app_sync`, `app_allegato&tipo=importante`).
- `lib/core.php`: funzioni `app_*` (tipo `app`, Sì/No) e `app_condividi` in `FUNZIONI_STRADE`; default per caposquadra/operaio.
- `lib/segnaletica.php`: `sq_allegati_squadra`/`sq_allegato_squadra` (allegati della squadra + cantiere, AQ, attuativo, ODL e collegati da `allegati_link`), usati da `sg_da_aprire`, `prog_apri`, `app_apertura`, `app_allegato`.
- `lib/squadre.php`: `ALL_TIPI_ARCHIVIO`, `all_tipi`, `all_tipo_valido`, `app_condivisione`.
- `api.php`: login bloccato per gli utenti solo app; email non obbligatoria per gli utenti solo app; `acc_*` con `solo_app`; `appu_*` (Utenti dell'app) al posto di `appdisp_*`; `appdoc_condividi`, `appdoc_letture`; `all_elenco`/`all_tipo`/`allegato_carica` con i tipi delle anagrafiche e `appSezioneId`; gestione documentale con `appSezioneId`.
- Gestionale: vista `apputenti`; colonna «Solo app» e righe 📱 in Ruoli e permessi; tendine Tipo e 📱 nei riquadri dei documenti; scheda del dipendente senza caposquadra, link e codice.
- App 1.5.0: accesso con utente e password, cambio password, home per funzioni, documenti importanti con blocco, origine dei documenti della squadra; traduzioni `strumenti/traduzioni-app/*_v185.py`.

### v184 — 05/12/2026 — App 1.4.1: foto grandi e visore (schema 115)

- `app/app.css`: `.foto` griglia a 2 colonne, immagini 4:3; `#visore`. `app/app.js`: `visore(U,i)` (pointer events: pinch, pan, doppio tocco, swipe), click delegato su `.foto img`. Cache `igsa-app-7`, `?v=` css 4 / js 7.

### v183 — 05/12/2026 — Intestazione squadra della programmazione (schema 115)

- `pgRender`: titolo in `.pg-sqt` (flex 1 1 320px, min 240px), numero PRG come pill accanto al codice; stato, avvisi, RM e azioni in `.pg-sqst` (flex-wrap, a destra). Solo assets/app.js e app.css.

### v182 — 05/12/2026 — Tipo di allegato per str_prog / str_prest (schema 115)

- `allegato_carica`: per i tipi in `ALL_TIPI_LAVORI` (str_prog, str_prest) accetta `tipoAllegato` validato con `tipo_documento_valido(…, FOTO_AMBITO)`; nessun tipo = documento.
- `all_elenco` restituisce anche `tipi` (`all_tipi_lavori()`: id, nome, k pre/post/altre) e `tipoBase`; nuova azione `all_tipo` (id, tipoAllegato) con controllo `allegato_extra_liv` = M.
- Gestionale: `allCarica` mostra la tendina Tipo per il caricamento e una per riga per riclassificare; il caricamento rapido foto della prestazione usa il tipo «post».

### v181 — 05/12/2026 — Programmazione nel motore documenti; prestazione completa dall'app (schema 115)
- **Schema 115** (`prg_tabelle` in lib/squadre.php): genere `programmazione` in `DOC_GENERI` (tipo PRG, divisione Strade): `riorg_genere` porta in `md_teste` azienda, data, stato, cantiere, area, note, creato/aggiornato; `str_prog_squadre.testa_id` (unico, FK a cascata); vista `v_str_prog_squadre` con le colonne di prima più `doc_anno`, `doc_numero` (opzione `alias` di `DOC_GENERI` perché `numero` resta il numero della squadra nel giorno). Indice `md_teste (tipo_id, data)`.
- Letture da `v_str_prog_squadre` in tutto il programma; scritture con `prog_scrivi()` (testata dalla vista aggiornabile, dati propri sulla tabella), `prog_crea()` (`gen_scrivi`), `prog_elimina()` (cancella la testata, a cascata la squadra e le righe figlie); «Azzera» cancella le testate PRG.
- `str_prog_versioni` (squadra, versione, evento validazione/presa, impronta SHA-256, contenuto JSON, chi, dipendente): `prog_versione()` alla validazione e alla presa in carico (gestionale e app); `prog_cambiata_dopo_presa()` confronta l'ultima presa con il contenuto attuale per sezione (`PRG_SEZIONI`).
- Tipi di allegato delle foto: `doc_categorie` ambito `lavori`, gruppo «Foto dei lavori» con «Foto prima dei lavori», «Foto dopo i lavori», «Altre foto dei lavori» (`prg_foto_tipi`, `prg_foto_tipo`, `prg_foto_ids`); esclusi da `sg_da_aprire`.
- App API: `app_anagrafiche` (persone in forza, mezzi, attrezzature, articoli; liste compatte), `app_foto` (multipart con uuid in `app_invii`; «pre» sulla squadra, «post»/«altre» sulla prestazione indicata dall'uuid del suo invio; 409 se la prestazione non è ancora arrivata); `app_prog`: `documento`, `cambiata`, `fotoPre`, `materiali` proposti (`app_materiali_proposti`: giacenza del furgone del caposquadra o della squadra, altrimenti `str_prog_materiali`). `app_prestazione` riscritta: persone, mezzi e attrezzature dall'anagrafica (chi guida deve essere tra le persone), materiali dal furgone (origine `mezzo`: scarico SF e lista di rientro LR) o altri (origine `magazzino`), collegamento `md_teste.squadra_id` della prestazione alla programmazione.
- App 1.4.0: prestazione con bozza sul telefono (provvisoria/definitiva), pagine Persone, Mezzi, Attrezzature (con «Chi lo usa?»), Materiali (usati e rientro), Lavori, Foto dopo i lavori, Altre foto; foto prima dei lavori nella programmazione; avviso di programmazione cambiata dopo la presa in carico; nuove traduzioni (`strumenti/traduzioni-app/*_v181.py`).
- Gestionale: numero PRG nella scheda della squadra in programmazione.

### v180.2 — 05/12/2026 — App 1.3.1
- `apriDocumento`: i documenti HTML (foglio della segnaletica) si mostrano nell'iframe dell'app prima del ramo nativo FileOpener, che ora li esclude (prima li apriva nel browser).

### v180.1 — 05/12/2026 — Foglio della segnaletica a tutta larghezza
- `sg_foglio_html`: cartelli a monte sotto lo schema (riga allineata al lato da cui arriva il traffico), etichette dei punti spostate dentro l'immagine vicino ai bordi.

### v180 — 05/12/2026 — App: foglio della segnaletica
- `sg_foglio_html($sid)` (lib/app.php): documento HTML completo con immagini incluse (data URI) come la stampa «segnaletica squadra» del gestionale: schemi con i km dei punti segnati sopra (posizioni da `str_segn_righe.posizioni`), cartelli a monte (rientro, mezzo integrativo) nel verso di marcia, tabella dei punti (`geo_punti_html`), barriere del margine sinistro (`geo_barriere_html`), indicazioni scelte (posizionamento/sicurezza, critiche in rosso), note della programmazione.
- `app_prog`: nei documenti, al posto dei singoli schemi, una voce «Segnaletica: schemi, posizionamento dei cartelli e indicazioni» (tipo `foglio`); `app_allegato&tipo=foglio` la genera; l'apertura (`apertura` con `docTipo=foglio`) registra l'apertura di tutti gli schemi della squadra e un'azione `foglio` in `str_prog_log` (vale per la presa in carico). `SG_AZIONI_LOG['foglio']`.
- App 1.3.0: il foglio si legge dentro l'app (anche senza rete, scaricato con i documenti di oggi e domani); titolo tradotto.

### v179.1 — 05/12/2026 — CORS: intestazione X-App-Lingua
- `app_cors()`: aggiunta `X-App-Lingua` in `Access-Control-Allow-Headers`; senza, l'app installata (origine https://localhost) falliva la richiesta preliminare e mostrava «senza rete». Ogni nuova intestazione inviata dall'app va aggiunta lì.

### v179 — 05/12/2026 — App tradotta nella lingua della nazionalità (schema 114)
- **Schema 114** (`app_tabelle_3`): `lingue` (codice ISO 639-1 chiave primaria, nome, nome nella lingua, da destra a sinistra), `cittadinanze_lingue` (una riga per cittadinanza, FK su `str_tabelle` con cancellazione a cascata e su `lingue`), `app_dispositivi.lingua` (FK, lingua scelta sul telefono, arriva con l'intestazione `X-App-Lingua`). Le cittadinanze esistenti sono state abbinate alla lingua dal nome (anche con errori di battitura, es. «MARORCCHINA» → arabo); quelle nuove ricevono la proposta in automatico.
- **Gestionale**: nelle tabelle del personale, cittadinanze, colonna «Lingua» (solo italiano o una delle lingue; segnala quelle senza traduzione dell'app). `str_pers_dati` restituisce `lingue`; `str_perstab_salva` salva la lingua.
- **App 1.2.0**: dopo l'attivazione si sceglie la lingua (italiano o quella della nazionalità); all'ingresso (schermata del PIN) c'è l'interruttore Italiano / lingua; si cambia anche da «Telefono e aiuto». Traduzioni in `app/lingue/<codice>.json` (chiave = testo italiano), applicate a ogni schermata; arabo e urdu da destra a sinistra; date nella lingua scelta. Le domande delle schede di sicurezza sono tradotte con il testo italiano originale sotto. Restano in italiano nomi, cantieri, descrizioni e i messaggi del server non previsti.
- Lingue tradotte: arabo, rumeno, bengalese, inglese, albanese, francese, urdu, ucraino, bulgaro, spagnolo, hindi, polacco (macedone non ancora: nessun dipendente in forza). Sorgenti e generatore in `strumenti/traduzioni-app/`.
- `aggiorna.php`: ammessa la cartella `app/lingue/`. APK di prova: chiave di firma fissa e numero di versione crescente (si aggiorna senza disinstallare); `prepara-www.js` copia anche le sottocartelle.

### v178 — 05/12/2026 — App: la mia programmazione, presa in carico e prestazione (schema 113)
- **Correzione**: in produzione l'app non inviava nulla dopo i primi 5 minuti («senza rete» anche con internet): l'aggiornamento dell'ultimo accesso confrontava due stringhe in SQL (`IF(? = '', …)`) con collation diverse tra connessione e server → errore 500 su `app_stato`, `app_sync`, `app_storico`. Ora il valore si decide in PHP.
- **Schema 113** (`app_tabelle_2`): `app_invii` (uuid degli invii già ricevuti, per la prestazione creata senza rete).
- **Contesto dell'app** (`app_contesto`, `$GLOBALS['APP_CTX']`): `AZ()`, `utente_corrente()` e `divisione_corrente()` restituiscono azienda del dipendente, utente collegato al dipendente (o «app:nome», senza area) e divisione Strade, così l'app usa le stesse funzioni del gestionale.
- `str_prestazione_salva` spostato nella funzione `str_prestazione_scrivi($u, $in)` (gestionale e app).
- **API**: `app_prog` (programmazioni validate/prese del dipendente in un giorno: squadra, mezzi, documenti da aprire con l'indicazione di quelli aperti, prestazione, ore proposte da timbrature o orario); `app_stato` include la programmazione di oggi e domani; `app_allegato` serve allegati e immagini degli schemi segnaletici delle squadre del dipendente (lo scaricamento non vale come apertura); `app_sync` accetta gli eventi `apertura` (registro delle prese in carico), `presa` (solo preposto, dopo aver aperto tutti i documenti), `prestazione` (preposto o caposquadra; una per cantiere e giorno; persone e mezzi della squadra). Errori imprevisti del server: l'evento resta sul telefono e si ritenta (`riprova`).
- **App 1.1.0**: «La mia programmazione» al posto di «La mia squadra»: giorno con ◀ ▶ e calendario, elenco delle programmazioni, scheda con documenti (aperti ✔, salvati sul telefono per oggi e domani), squadra e mezzi (con telefono), presa in carico, prestazione guidata in 4 passi (ore persone con − / +, ore mezzi o «stesse ore di chi guida», lavori eseguiti, riepilogo).
- `aggiorna.php`: azione `app_diagnosi` (telefoni senza token, timbrature dall'app, errori, squadre dei dipendenti con l'app).

### v177 — 04/12/2026 — Ricarica automatica delle pagine vecchie (schema 112)
- `VERSIONE_WEB` in `lib/core.php` (uguale a `?v=` di app.js in index.html, da aggiornare a ogni rilascio); ogni risposta JSON ha l'intestazione `X-Versione-Web`. La pagina confronta con la sua versione e, se è più vecchia, si ricarica una volta da sola (con modifiche non salvate avvisa soltanto). Motivo: `index.html` senza regole di cache poteva restare nella copia vecchia del browser (riquadro «App IGSA sul telefono» non visibile).

### v176 — 04/12/2026 — App degli operai, fase 1, e ore notturne (schema 112)
- **Schema 112** (`app_tabelle` in `lib/app.php`): `app_dispositivi` (telefono attivato: impronta SHA-256 del token, nome, piattaforma, versione, ultimo accesso, revoca), `app_attivazioni` (codice monouso di 8 caratteri, impronta, scadenza 48 ore), `app_posizioni` (posizioni periodiche con uuid unico, collegate alla timbratura aperta); `str_timbrature.uuid` (unico), `dispositivo_id`, `quando_dispositivo`; `str_anomalie.uuid` (unico); `str_ore_scelte.ore_notturne`.
- **API dell'app** (`a=app_*`, gestite da `app_api()` prima della sessione, intestazione `X-App-Token`, CORS solo per le origini Capacitor): `app_attiva` (codice → token; disattiva gli altri telefoni del dipendente; tentativi sbagliati limitati, contati a parte rispetto al login), `app_stato` (profilo operaio/caposquadra, timbratura aperta anche dal giorno prima, squadre di oggi e domani con documenti, cantieri, schede di sicurezza, parametri GPS), `app_cantieri`, `app_sync` (eventi in ordine di tempo, esito per evento, uuid = una volta sola; `errore()` diventa eccezione con `$GLOBALS['ERRORE_ECCEZIONE']`), `app_anomalia` (multipart, uuid), `app_storico`, `app_allegato`, `app_esci`.
- **Ora delle timbrature senza rete**: vale l'ora del telefono se non è nel futuro e non è più vecchia di 72 ore (altrimenti l'ora di ricezione, con nota); `tb_registra()` accetta istante, uuid e dispositivo; `sic_salva()` accetta l'istante.
- **Posizione periodica**: si conserva solo con la timbratura aperta e il parametro attivo (spento di base); pulizia automatica oltre `gpsGiorni`.
- **Gestionale**: nella scheda del dipendente il riquadro «App IGSA sul telefono» (codice di attivazione con WhatsApp/copia, telefoni attivi, disattivazione) — `appdisp_dati`, `appdisp_codice`, `appdisp_revoca` (permesso personale o control room in modifica).
- **Ore notturne**: parametri `notteDa`/`notteA` (22:00–05:00) e `pausaNotte` (diurne/notturne/proporzionale) in `pr_cfg`; `pr_minuti_notte`, `pr_ripartisci`, `pr_notturne_orario`. `tb_giorno` ricostruito: coppie inizio/fine per cantiere anche oltre la mezzanotte (il turno è del giorno in cui inizia), con `diurne`, `notturne`, `fineGiornoDopo`. `tb_aperta()` per la timbratura aperta (anche nel link personale). Control room: notturne nelle timbrature e nelle scelte; `cr_scelte_salva` calcola `ore_notturne` dall'orario (o le prende indicate); presenze con `notte`.
- Rifattorizzati `tb_recenti()` e `tb_anomalia_salva()` (link personale e app).
- **App** in `app/` (anche dal browser: https://igsait.com/app/): IndexedDB (kv, coda, file), service worker, PIN locale (SHA-256 con sale, 5 errori = azzeramento), schermate guidate; `mobile/`: progetto Capacitor 7 (Android già generato con autorizzazioni e icone; iOS da aggiungere su Mac), istruzioni in `mobile/LEGGIMI.md`.
- `aggiorna.php`: ammessi i file di `app/`.

### v175 — 04/12/2026 — Squadre tipo (schema 111)

Nuova pagina Operativo → «Squadre tipo» (`lib/squadretipo.php`, permesso della programmazione `str_programma`).
- **Schema 111 (`sqt_tabelle`)**: `str_tipi_lavorazione`; `cantieri_strade.tipo_lavorazione_id` (FK, vista `v_cantieri_strade` ricreata con la colonna; `CANT_EXT['strade']`); `str_squadre_tipo` (area, tipo di lavorazione, nome, descrizione, turno, orario, attiva), `str_squadre_tipo_membri` (titolari con ruoli), `str_squadre_tipo_sostituti` (per posto, in ordine), `str_squadre_tipo_risorse` (mezzi/attrezzature con chi li guida). Tutte con FK e cancellazione a cascata.
- **Pagina**: come la programmazione (stessi elenchi da trascinare e stessi stili) ma senza ODL e segnaletica: al posto dei cantieri i tipi di lavorazione; prefiltro per area (elenchi di persone e mezzi dell'area e squadre dell'area); colonna «Sostituti» per ogni posto (trascina o «+ sostituto» e clic sulla persona, ordine con ▲); duplica; ruoli di sicurezza.
- **Controlli** (`sqt_json`): gli stessi della programmazione alla data di oggi e senza cantiere (`sq_verifica_dip`, `sq_verifica_risorsa`: contratto, documenti scaduti, formazione, ruoli, scadenze e anomalie dei mezzi, abilitazioni di chi guida), anche sui sostituti (con le abilitazioni per i mezzi del titolare); persone o mezzi in più squadre tipo dello stesso tipo e area; ruoli richiesti mancanti; posti senza sostituto.
- **Cantiere**: campo «Tipo di lavorazione».
- **Programmazione** (`pgTipoHtml`, `prog_applica_tipo`, `sqt_applica`): per la squadra di un cantiere con il tipo di lavorazione, «Usa la squadra tipo» (prima quelle dell'area della squadra): per ogni posto il titolare o il primo sostituto disponibile quel giorno (non in altre squadre, non impegnato nel calendario, senza errori nei controlli con il cantiere, es. permesso a manovre; se nessuno è senza errori il primo disponibile, segnalato); ruoli del posto; mezzi non già programmati con chi li guida (il sostituto prende i mezzi del titolare); descrizione, turno e orario se vuoti. Rapporto delle sostituzioni.

## v174 — 04/12/2026 — Costi e contabilità: periodo, documenti delle voci di costo in un'altra finestra

- **Periodo**: `str_costi_cantiere($kid, $data, $al)` e gli endpoint `str_costi_giorno`/`str_costi_data` accettano `al`; `str_costi_al()` controlla che la fine sia dopo l'inizio e nello stesso mese e anno. «Per giorno» ha Dal/Al (stesso mese: se si sceglie un altro mese la fine va all'ultimo giorno del mese); nel cantiere il riquadro «Periodo». Il periodo è in consultazione (come «Tutto il cantiere»): la contabilità si fa giorno per giorno.
- **Voci di costo espandibili**: ogni riga ha `dettaglio` (data, documento prestazione, quantità, importo, ore scelte dalla control room); ▸ mostra i documenti che hanno generato il costo, «Apri / chiudi tutte».
- **Documenti in un'altra finestra**: link `#strprest/ID` (documento prestazione) e `#strdoc/ID` (documenti del motore) con apertura in una nuova scheda (`coApriDoc`); nuove rotte all'avvio (`S.psApriId`, `S.md.apri`).

## v173 — 04/12/2026 — Menu: voci doppie e togliere una voce

- Strade: «Mezzi GPS (Record)» e «Gasolio» comparivano due volte (Personale → Presenze e Operativo), quindi l'editor dei menu le mostrava doppie (chiavi `strgps@2`, `strgasolio@2`): restano solo in Operativo.
- Editor dei menu (`mceRender`): ✕ su ogni funzione per toglierla dal menu (passa tra le nascoste; si rimette trascinandola). Le funzioni non si cancellano: i permessi non cambiano.

## v172 — 04/12/2026 — Programma lavori: carreggiata Nord/Sud/Est/Ovest, finestra Segnaletica (schema 110)

- **Carreggiata con la direzione**: `str_autostrade.dir_crescente` (N, S, E, O: direzione dei km crescenti; l'altra carreggiata è l'opposta). Migrazione `sg_dir_tabelle`: valori delle autostrade principali (`SG_DIR_BASE`), altrimenti dai cippi (`sg_dir_da_cippi`, anche dopo «Scarica i cippi»); si corregge in Tabelle → Strade e autostrade. I valori salvati restano `crescente`/`decrescente`: cambiano solo i nomi (`sg_carr_nome` nei testi e nella richiesta SIV, `czCarrNome`/`czCarrOpt` nell'app; le opzioni si aggiornano quando si cambia strada).
- **Programma lavori**: tolto dalla squadra il campo «Punto di lavoro: latitudine, longitudine» (resta un campo nascosto per non perdere il valore); le coordinate si gestiscono nella finestra Segnaletica e in cantieri/prestazioni.
- **Finestra Segnaletica**: se si cliccava «Segnaletica» subito dopo aver scritto km o carreggiata, la finestra si apriva con i dati vecchi mentre il salvataggio era ancora in corso (filtri vuoti, analisi del portale Autostrade non avviata). Ora prima si attende il salvataggio (`P.geoSave`), poi si apre la finestra, che con i dati nuovi avvia l'analisi del tratto.

## v171 — 03/12/2026 — Registro gasolio, controllo dei consumi, accise e Dogane (schema 109)

Nuova funzione Strade «Gasolio» (permesso `str_gasolio`: titolare e magazzino in modifica, acquisti e capo cantiere in lettura), `lib/gasolio.php`.
- **Schema 109 (`gas_tabelle`)**: `gas_cisterne` (fisse, mobili, distributori esterni: capacità, codice ditta delle Dogane, matricola, comune/provincia, coordinate e raggio per il GPS, centro di costo, consuntivo Dogane, tolleranze ‰, scadenza della verifica), `gas_alias` (testi del software delle pompe → cisterna o mezzo/attrezzatura), `gas_badge` (badge → dipendente), `gas_movimenti` (carico, erogazione, travaso in cisterna mobile, calo, rettifica; mezzo o attrezzatura, operatore, km/ore, fornitore, DAS, documento, ordine, prezzo, anomalie, origine manuale/excel/software, chiave univoca per non duplicare), `gas_misure` (giacenze misurate), `mezzi_gasolio` (serbatoio, km o ore, consumo di riferimento, rimborso accise con titolo e periodo di possesso), `gas_dichiarazioni` (accise, Dogane, Trento: stato, protocollo, data d'invio e fotografia dei dati).
- **Importazione** (`gas_importa`, pagina e `aggiorna.php gas_importa`): Excel del software delle pompe; cisterne riconosciute dal testo (`gas_chiave_pompa`: «CISTERNA S. MICHELE POMPA 4 SX» = «S.MICHELE POMPA 4 SX», matricole MAT/MATR), create alla prima importazione (Ravenna IT00RAY00858M e Fiesso IT00ROY00544F con il consuntivo Dogane; Brennero in provincia di Trento); mezzi per codice Project, targa o testo abbinato; travasi nelle cisterne mobili; badge e operatori; DAS, documento, ordine e fornitore dai carichi; giacenze al 31/12 come misure.
- **Controlli** (`gas_controlla`): km/ore all'indietro o mancanti, litri oltre il serbatoio o fuori scala, consumo oltre il doppio del solito del mezzo, rifornimenti ravvicinati; con Record: km diversi dal contachilometri GPS, mezzo non passato dalla cisterna (coordinate della cisterna), nessun viaggio il giorno del rifornimento (solo se il GPS del mezzo funzionava in quei giorni).
- **Consumi** (`gas_consumi`): per mezzo sui tratti tra due rifornimenti con contatore coerente (l/100 km o l/ora secondo la categoria), storico del mezzo nei 12 mesi precedenti, riferimento, scostamento, km e l/100 km del GPS; dettaglio dei rifornimenti del mezzo.
- **Cisterne** (`gas_bilancio`): giacenza contabile (misura iniziale + carichi e travasi ricevuti − erogato, travasi fatti, cali), giacenze misurate, tolleranze.
- **Adempimenti**: rimborso accise trimestrale (`gas_accise`, prospetto mensile come «Cartel1» ed elenco mezzi come «Allegato 1», Euro 4 o inferiori segnalati), consuntivo annuale alle Dogane (`gas_dogane`, quattro fogli come il registro attuale: carico, scarico settimanale, riallineamento, riepilogo a…i con tolleranze), comunicazione annuale dell'erogato alla Provincia di Trento (`gas_trento`); Excel per l'invio e registrazione dell'invio.

## v170 — 03/12/2026 — Project: mezzi, attrezzature e dipendenti (schema 108)

- **Schema 108 (`prji_tabelle_5`)**: `mezzi_classi` (categorie catmezzi «C-», titoli di possesso tipimez «P-»), `mezzi_amm` e `attrezzature_amm` (chiave = id: categoria, possesso, centro di costo dell'officina FK `centri_costo`), `dipendenti_amm` (chiave = id: sede, codici e costi orari diurno/notturno da `costi`, voce di spesa, assunzione e cessazione di Project).
- **Corsa «mezzi»** (`prji_mezzi`): esistenti per codice Project (anche in attrezzature): si aggiornano solo costo, categoria e fine utilizzo di Project + estensione; descrizione, targa e stato del programma restano. Nuovi esclusi i generici/fittizi (tipo 11), la scorta d'officina, i dismessi e i «non utilizzare»; categorie AT01/ME01/MP01/TR01/RA01 → attrezzature; «TARGA_descrizione» divisa (targhe nella targa, altri codici nella matricola); divisione Strade.
- **Corsa «dipendenti»** (`prji_dipendenti`): abbinamento per codice Project (anche con l'apostrofo iniziale dell'importazione Excel), poi codice fiscale; per la stessa persona con più rapporti vale quello attivo o più recente. Si scrive il codice e si completano solo i dati vuoti (codice fiscale, nascita con correzione del secolo `prji_nascita`, indirizzo, CAP, comune, provincia, telefono) delle persone della divisione Strade; nomi e stato non si toccano. Avvisi per codice fiscale o nascita diversi e cessati in Project. Nuovi solo se attivi in Project (con `dip_scrivi`, cognome e nome divisi con il codice fiscale), nella divisione Strade; sede «Pulizie» nella divisione Facility (OK di Filippo). Dati mancanti completati per tutte le divisioni.
- Schede: mezzo/attrezzatura e dipendente con il riquadro «Dati da Project» (i costi orari solo con il permesso sugli importi).
- `aggiorna.php` `project_corsa_rapporto`: rapporto di una corsa (sola lettura).

## v169 — 03/12/2026 — dati amministrativi in due tabelle, articoli da Project (schema 107)

Richiesta di Filippo: dati aggiuntivi di clienti e fornitori in due tabelle distinte; articoli solo quelli usati nel 2026.
- **Schema 107 (`prji_tabelle_4`)**: `clienti_amm` (chiave `cliente_id`: codice Project, nazione, persona fisica, PA, pagamento, IVA, conto, banca d'appoggio, IBAN) e `fornitori_amm` (chiave `fornitore_id`: codice Project, nazione, persona fisica, regime fiscale, ritenuta, pagamento, IVA, conto, banca d'appoggio, REA; IBAN in `fornitori.iban`). I dati di `anagrafiche_amm` (v106) si copiano e la tabella si toglie solo se copiata tutta (in produzione era vuota).
- `articoli_classi` (classi u_classi «C-», sottoclassi u_subcls «S-», tipologie magcls «T-»), `articoli_amm` (chiave `articolo_id`: classe, sottoclasse, tipologia, voce di spesa, marca), `articoli_fornitori.data_prezzo`.
- **Corsa «articoli»** (`prji_articoli`): articoli di magart usati da `PRJI_ART_DAL` = 01/01/2026 (u_scarico, u_odlmag, u_carico, u_officina, movdotop o ultimo acquisto/vendita) o già presenti con lo stesso codice. Descrizione con lo stile IGSA, unità di misura (NR → n), categoria dalla classe (10/20 materiale, 30/40/50/80 attrezzatura, 60/70 servizio), DPI, attivo; nuovi nella divisione Strade; ultimo fornitore con prezzo e data (preferito se non ce n'è un altro).
- Scheda articolo: riquadro «Dati da Project». Elenchi di fornitori e articoli: divisioni lette con una sola query (`anag_div_mappa`) invece di una per riga.

## v168 — 03/12/2026 — Project: tabelle di base, clienti e fornitori (schema 106)

Comprende il lavoro preparato come v167 (non pubblicato da solo).
- **Schema 105 (`prji_tabelle_2`)**: tabelle di base dell'amministrazione, alimentate da Project con la corsa «basi»: `voci_spesa` (canvds, albero con `padre_id`), `pdc` (conti: natura, livello, padre, voce di spesa, analitica), `pagamenti` (pagament: modalità, condizioni, decorrenza, rate, giorni), `aliquote_iva` (aliquote: %, natura, indetraibile, esigibilità, split payment), `banche` (banche dell'azienda: IBAN, BIC, conto). Tutte con `azienda_id`, `codice` univoco per azienda, `attivo`, FK.
- **Schema 106 (`prji_tabelle_3`)**: `anagrafiche_amm`, una sola tabella di estensione per clienti e fornitori (esattamente uno dei due, vincolo CHECK; FK con cancellazione a cascata): codice Project (univoco per azienda), nazione, persona fisica, regime fiscale, ritenuta, pagamento, aliquota IVA, conto (FK verso le tabelle di base), banca d'appoggio, IBAN (clienti; per i fornitori resta `fornitori.iban`), REA. Le anagrafiche clienti/fornitori non cambiano struttura.
- **Corsa «soggetti»** (`prji_soggetti`): anagrafe C… → clienti, F… → fornitori. Abbinamento: codice Project già registrato → nota «Codice nel gestionale» → partita IVA univoca → codice fiscale univoco → ragione sociale. Project vince solo dove ha un valore; valori con «?» (carattere perso nella lettura) ignorati. Nuovi clienti nella divisione Strade, nuovi fornitori in tutte le divisioni dell'azienda. Ragione sociale = DESCRIZION + SUPRAGSOC unite senza ripetizioni (`prji_ragione`). IBAN da ISO+CIN UE+CIN+ABI/CAB+conto (o da banclist).
- **Stile**: `maiusc_luogo()` per indirizzi e località (Via Monzambano 10, Reggio nell'Emilia, SS 16); `MAIUSC_PAROLE` (san, de, sud…: parole brevi che non sono sigle).
- **Schede**: committente (Strade) e fornitore mostrano il riquadro «Dati amministrativi (da Project)» in sola lettura (`amm_json`).
- Pagina «Tabelle da Project» (`ptbApri`, endpoint `tabelle_base`) per consultare le tabelle di base.

## v166 — Avviso di modifiche non salvate più preciso; lavori in coda senza bloccare
- `modSporco`: si segna solo per modifiche fatte dall'utente (non da codice), fuori dai campi `data-libero` e di ricerca; si azzera dopo ogni salvataggio riuscito (qualsiasi chiamata POST, non solo il pulsante «Salva» del modulo); vale solo se il modulo è ancora visibile.
- Lavori in coda dopo la risposta di `notifiche` (stati dei dipendenti, promemoria, GPS Record, controlli Project): prima `session_write_close()` (la sessione non resta bloccata per le altre richieste, es. il cambio di azienda) e chiusura della risposta anche su LiteSpeed (`litespeed_finish_request`).

### v165 — Importazioni da Project nelle anagrafiche: AQ, attuativi, ODL, cantieri e centri di costo (schema 104)
- `lib/prjimporta.php`: corse di prova (rapporto senza scrivere) e definitive (in transazione), archiviate in `prj_corse` e `prj_corse_righe` (una riga per nuovo, aggiornato o scartato, con i campi prima → dopo o il motivo); nuova tabella `centri_costo` (v104).
- `prji_cdc()`: da `cdcedili`, codici di 12 cifre: livello 1 accordo quadro, 2 attuativo, 3 ODL, 4 cantiere. Esistenti: descrizione, CIG, importo, date, stato (STATOCDC 3 = concluso / cantiere non attivo) e collegamento al livello superiore se sbagliato, come in Project; coordinate del cantiere solo se mancano; codice Project sul cantiere. Il committente degli esistenti non cambia; lo stesso codice presente più volte nel programma (committenti diversi) si aggiorna su tutte le righe e i figli si collegano al padre dello stesso committente. Nuovi: committente dal cliente di Project (codice annotato nel cliente, P.IVA univoca o ragione sociale). Scarti con il motivo (cliente non indicato in Project, livello superiore scartato o assente).
- `prji_centri()`: codici con lettere di `cdcedili` → `centri_costo` (livello, padre, gruppo = prime 3 lettere, attivo, note).
- API `prjc_corse`, `prjc_corsa`, `prjc_corsa_righe`; `aggiorna.php` `project_corsa`, `project_dati`. Pagina «Collegamento Project» → «Importazioni nelle anagrafiche»: prova, definitiva (solo dopo una prova), rapporto con filtro ed esito.

### v164 — Agente Project 1.3.2: unità di rete e cartella non raggiungibile
- `percorso_rete()`: un percorso con lettera di unità che non esiste per la sessione (operazione pianificata, PowerShell da amministratore) si trasforma nel percorso UNC di `HKCU\Network\<lettera>\RemotePath`.
- Cartella assente o senza `.dbf`: errore del giro (inventario vuoto, `prj_fine` con errori generali → anomalia «errore»); con l'inventario vuoto niente anomalie «tabella sparita».
- Installazione: percorso di rete da `HKCU\Network`, poi da `Win32_MappedLogicalDisk`, altrimenti chiesto. Pagina: cartella usata dall'agente (`prj_cartella`).

### v163 — Collegamento Project: richiesta in attesa senza agente
- Se si chiede un giro ma nessun agente si è mai collegato, la pagina lo dice (al posto di «parte entro 15 minuti») e dopo 30 minuti c'è l'anomalia «Richiesta non eseguita» con la causa probabile. Nella pagina l'ultimo contatto di ogni agente.
- `aggiorna.php` azione `project_stato` (stato, ultimi giri con il registro, anomalie, contatti degli agenti; nessun codice) per la diagnosi a distanza.

### v162 — Documenti dei mezzi dentro «Mezzi e attrezzature»
- Tolta la pagina separata «Documenti dei mezzi» (vista `strmezzidoc`): i documenti stanno nella scheda del mezzo o dell'attrezzatura (`renderSrsEd`, area `#srsMz`, sotto l'anagrafica, fuori dal suo modulo) con scadenze, modello e manuali, eventi e albero dei documenti (`renderMzDocs`, `mzDocsCarica`).
- Nell'elenco: «📄 Riepilogo documenti» (griglia mezzi × tipi con scadenze colorate e filtri, `mzRiepilogo`/`renderMzRiep`) e «⚙ Tipi di documento» (`renderMzConf` nella stessa pagina).
- Eventi del modulo documenti delegati sul documento per le aree `.mzwrap`; il salvataggio dell'anagrafica risponde solo a `#srsForm`. I link `#strmezzo/m|a/<id>[/<tipo>]` (calendario) aprono la scheda in «Mezzi e attrezzature».
- `str_mz` restituisce anche la configurazione (tipi, modelli, campi di scadenza, modifica); `str_risorse` aperto anche a chi ha solo il permesso dei documenti dei mezzi (vista `#mezzi`).

### v161 — Registro archiviato delle acquisizioni da Project e anomalie (schema 103)
- v103 (`prj_tabelle_3`): `prj_sync_log` + origine (orario, richiesta, manuale, riserva), richiesto_da, righe lette, anomalie, registro dell'agente; `prj_sync_det` (una riga per tabella cambiata in ogni giro: lette, nuove, cambiate, eliminate, righe nella copia, secondi, esito); `prj_sync_anomalie` (anomalie ed eventi, una sola volta per chiave, vista da/il). Nessuna cancellazione automatica (prima i giri si cancellavano dopo 60 giorni).
- Anomalie: errore di una tabella o file illeggibile, righe della copia diverse da quelle lette, più del 20% di righe eliminate in un giro (oltre 50), tabella sparita da Project, accesso rifiutato (codice o indirizzo), giro non eseguito entro 90 minuti dall'orario, giro interrotto (più di 3 ore senza fine), richiesta non eseguita entro un'ora, agente che non si collega da 2 ore. Gli errori arrivano agli amministratori nelle notifiche (🔔). Le richieste «Allinea adesso» restano nel registro con l'utente.
- `prj_controlli()`: nel cron, alle richieste dell'agente e all'apertura della pagina. API `prjc_registro`, `prjc_anomalie_viste`.
- Agente 1.3: manda origine, righe lette e durata per tabella, il registro del giro e i file illeggibili.
- Pagina: «Anomalie da vedere» (segna come viste), «Registro delle acquisizioni» con filtri (periodo, tabella, solo anomalie), dettaglio per tabella e registro dell'agente per ogni giro, esportazione in Excel (giri, tabelle, anomalie).

### v160 — Collegamento Project: più agenti (principale e riserva)
- Agente 1.2: manda il nome del computer nella richiesta `ordine`. `prj_ordine($agente)`: un giro alla volta (nessun giro se un altro è in corso da meno di 3 ore); con un agente principale (`prj_principale`) gli altri fanno il giro solo se il principale non l'ha fatto entro 30 minuti dall'orario o dalla richiesta.
- Pagina: scelta dell'agente principale tra quelli che si sono collegati.
- Livelli dei cantieri di Project (codice di 12 cifre, 3 per livello): livello 1 `xxx000000000` = accordo quadro, livello 2 `xxxyyy000000` = attuativo, livello 3 `xxxyyyzzz000` = ODL, livello 4 = cantiere. Nei dati di produzione la corrispondenza c'è già: 138 AQ su 139, 201 attuativi su 202, tutti i 7.245 ODL e i 12.202 cantieri; i collegamenti AQ → attuativo → ODL rispettano i prefissi del codice.

### v159 — Collegamento Project: giri a orari, «Allinea adesso», indirizzi abilitati (schema 102)
- Agente 1.1: l'operazione pianificata lo avvia ogni 15 minuti ma fa solo una richiesta minima (`prjc_sync&fase=ordine`); il giro parte solo agli orari stabiliti (`prj_orari`, di base 06:30 e 13:30, ora italiana) o dopo «Allinea adesso» (`prj_richiesta`). A mano: `--subito`.
- Indirizzi abilitati per l'agente (`prj_ip`, vuoto = tutti con il codice); indirizzo di ogni giro in `prj_sync_log.ip` (v102). API `prjc_impostazioni`.
- `prj_inventario()` restituisce solo le tabelle presenti nell'inventario del giro (un file tolto da Project non dà errore).
- Installazione: utente Windows dedicato con sola lettura consigliato; cartella dell'agente modificabile solo da amministratori e sistema (l'utente dell'agente scrive solo stato e registro).

### v158 — Collegamento continuo con Project (schema 101)
- `lib/prjsync.php`: tabelle `prj_sync_tab`, `prj_rec`, `prj_sync_log` (v101); `prj_inventario()`, `prj_lotto()` (inserimento/aggiornamento per impronta, eliminazione logica), `prj_chiavi()`, `prj_fine()`, `prj_stato()`; codice dell'agente `prj_token_nuovo()` (impronta sha256 + copia cifrata con `posta_cifra`), pacchetto `prj_pacchetto()` (zip con agente, dbfread, installazione, impostazioni).
- API `prjc_sync` (senza sessione, `X-Token`, corpo JSON compresso gzip; fasi inventario, lotto, chiavi, fine), `prjc_stato`, `prjc_tab_salva`, `prjc_codice_nuovo`, `prjc_agente_scarica`, `prjc_dati` (solo amministratore). Prefisso `prjc_` perché `prj_stato` esiste già (analitica di Project).
- Agente `lib/modelli/prj_agente.py` e installazione `lib/modelli/prj_installa.ps1` (vedi docs/MIGRAZIONE_PROJECT.md); libreria `lib/modelli/prj_dbfread.zip` (dbfread 2.0.7, MIT).
- Pagina Amministrazione → «Collegamento Project» (`prjsync`).

### v157 — Programmazione: impegni dal calendario per persone e mezzi
- `sq_impegni($az, $dal, $al)` (lib/squadre.php): eventi non annullati del calendario per giorno, per dipendente (`str_evento_part`, esclusi gli assenti) e per mezzo (`str_evento_mezzi`), con titolo, orario e luogo; per i tipi sensibili senza permesso solo «evento riservato».
- `sq_squadre_json()`: avviso «📅 impegnato: …» su membri e mezzi della squadra, per tutti i giorni dalla data alla fine dei lavori (`sq_impegni_squadra()`, al massimo 14 giorni).
- `prog_dati`: `impegni` del giorno su dipendenti e mezzi; nella programmazione il segno 📅 negli elenchi da trascinare (`pgImp`) e l'avviso quando si mette in squadra una persona o un mezzo impegnati.

### v156 — Stile IGSA formalizzato (docs/STILE_IGSA.md) e testi già salvati senza tutto maiuscolo (schema 100)
- `lib/core.php`: `maiusc_frase()`, `maiusc_nome()`, `maiusc_ragione()` (sigle note in `MAIUSC_SIGLE`); `migra_maiuscole()` (v100) converte i valori tutti maiuscoli di dipendenti (cognome, nome), clienti e fornitori (ragione sociale), mezzi e attrezzature (descrizione) e registra prima/dopo in `conv_maiuscole`. Cognome e nome dei dipendenti e dei candidati si salvano con `maiusc_nome()` invece di `mb_strtoupper()`.
- assets/app.js: `nomeProprio()` e `ragione()` accanto a `frase()` (scelta per campo con `tipoTesto()`); asterisco sui campi obbligatori (`segnaObbligatori()`); avviso delle modifiche non salvate (`modificheAperte()` in `showView()` e `beforeunload`); barra di caricamento delle richieste (`apiBarra()`); intestazioni fisse di `table.simple`.
- Documentazione: `docs/STILE_IGSA.md` (testi, numeri e date, colori, elenchi, moduli, telefono, verifica prima del rilascio), richiamato da `docs/REGOLE_SVILUPPO.md` e dal README.

### v155 — Regole fisse di stile (docs/REGOLE_SVILUPPO.md)
- Testi: `frase()` e ascoltatore `change` globale: il testo tutto maiuscolo nei campi di testo diventa maiuscola solo all'inizio (esclusi campi di codici, `data-maiusc`, `text-transform:uppercase`, liste, cognome e nome del dipendente; mantenute parole con cifre e sigle di 2-3 lettere).
- Tabelle `table.simple` e `table.list`: righe e colonne alternate leggere (sovrapposte, non coprono i colori di stato; `table.nostripe` per escludere); righe alternate anche nella griglia ore.
- `azioniDoppie()`: nei moduli con 8 o più campi i pulsanti finali (salva, annulla, torna) ripetuti in cima (`.azioni-su`), senza i pulsanti di eliminazione.

### v154 — Documenti dei mezzi come l'anagrafica del personale, manuali per modello, eventi dei mezzi nel calendario (schema 99)
- `lib/mezzidoc.php`. Tipi documentali dei mezzi in `mezzi_doc_tipi` (per azienda; 21 tipi di base distinti: libretto, bollo, revisione, tachigrafo, assicurazione, conto proprio, autorizzazioni, carte, leasing, proprietà, verifiche gru, registro di controllo, CE, manuali, garanzia, foto, manutenzioni, sinistri, multe, comunicazioni, altro). Ogni tipo ha: gruppo (solo per ordinare), campi, rinnovo `aggiorna`/`nuovo`, validità, colonna nel riepilogo e scadenza collegata della scheda del mezzo (`campo_mezzo`: scad_bollo, scad_revisione, scad_tachigrafo, scad_assicurazione, scad_leasing). Ogni tipo è anche una sottocategoria della gestione documentale («Personale e mezzi › Mezzi e attrezzature › …»).
- Documenti nella testata unica `documenti` (genere `mezzo`) con l'estensione `documenti_mezzi` (mezzo o attrezzatura, tipo, prevista, origine), vista `v_mz_doc`, date precedenti nello storico `str_dip_doc_rinnovi` (per documento), file `allegati.tipo = 'str_mezzodoc'`. `mz_scrivi()` aggiorna la scadenza della scheda del mezzo se è più avanti.
- `mezzi.modello_cat_id` e `attrezzature.modello_cat_id`: modello / tipo di attrezzatura = cartella della gestione documentale sotto «Manuali e CE di attrezzature e macchine»; la scheda elenca i manuali del modello (scaricabili anche da chi ha solo il permesso dei documenti dei mezzi).
- Pagina «Anagrafiche → Documenti dei mezzi» (`strmezzidoc`, `#strmezzo/m|a/<id>[/<tipo>]`): riepilogo mezzi o attrezzature × tipi con le scadenze colorate e i filtri; scheda con dati del mezzo, scadenze, modello e manuali, eventi, albero gruppo → tipo → documento attuale e storico, rinnovo (stesso documento o nuovo), storico delle date, file; configurazione dei tipi. API `str_mz_dati`, `str_mz`, `str_mz_modello_salva`, `str_mzdoc_salva`, `str_mzdoc_elimina`, `str_mzdoc_rinnovo_elimina`, `str_mztipo_salva`, `str_mztipo_elimina`. Nuovo permesso `str_mezzi_doc`; dall'editor del mezzo il pulsante «Documenti, scadenze e manuali». I documenti dei mezzi compaiono nella gestione documentale.
- Calendario unico: `str_eventi.ambito` (`personale` | `mezzi`) e `mz_tipo_id`, mezzi dell'evento in `str_evento_mezzi` (documento collegato o creato «da fare» con la data prevista; esito = data dell'evento sul documento, date precedenti nello storico). Permessi separati `str_eventi` (eventi del personale) e `str_eventi_mezzi` (eventi dei mezzi): ognuno vede gli ambiti abilitati, con il filtro in alto se li vede entrambi. API `str_eventi_scadenze_mz` (mezzi con il documento scaduto o in scadenza).
- Importazione dalla cartella dei mezzi (Z:): `import_file` con `doc_id` facoltativo e `all_tipo`/`all_ref`/`categoria_id`/`scadenza` per i file diretti della gestione documentale; `mz_import_piano()` (`aggiorna.php personale_doc` con `mezzi`, avanzamento con `stato_mezzi`); `dip_doc_upload` sceglie l'allegato dal genere del documento. Caricati nel piano 3.345 documenti (6.223 file, 9,95 GB, 1.886 date nello storico) dei 392 mezzi in forza o da dismettere e 1.686 manuali in 171 modelli (6,49 GB); script `strumenti/carica_documenti_mezzi.ps1`, regole in `strumenti/mezzi_*.py`.
- Non si eliminano mezzi o attrezzature con documenti (controllo di integrità).

### v153 — Facility: tolta la voce «Dipendenti sui cantieri (previsti)»
- Tolto il pulsante della vista `dipendenti` dal menu Facility (le assunzioni sui cantieri si gestiscono dai contratti); la vista resta nel codice ma non è più raggiungibile dal menu.

### v152 — Anagrafica del personale della Facility uguale a quella dello stradale
- Le viste `strpersonale` e `strpersconf` diventano comuni (VISTE_COMUNI): nella Facility «Anagrafiche → Dipendenti» apre la stessa anagrafica completa (dati, documenti, formazione, stato dalle date) e «Impostazioni → Personale: tipi di documento, CCNL e tabelle» la stessa configurazione; resta «Dipendenti sui cantieri (previsti)» (pagina precedente con le assunzioni sui cantieri).
- API del personale con `pers_richiedi()` (Strade o Facility), `pers_vista()` (`v_dipendenti_strade` / `v_dipendenti_facility`) e `pers_div()`; i documenti nuovi prendono la divisione corrente; allegati `str_dipdoc` e `str_ccnl` visibili anche nella Facility.
- Permessi: `str_personale` e `str_dip_sensibili` anche tra le funzioni della Facility (di base: anagrafica al livello delle «Anagrafiche», dati sensibili al ruolo «personale»).

### v151 — Menu e nomi delle funzioni: editor a trascinamento
- Amministrazione → «Menu e nomi delle funzioni»: una azienda e divisione alla volta (scelta in alto). Barra con menu principali e voci dirette da riordinare trascinando; colonne per menu (nome modificabile, ✕ per toglierlo), «Voci dirette nella barra» e «Nascoste»; le funzioni si trascinano tra colonne e nell'ordine, con il nome scritto nella funzione. «+ Nuovo menu» crea menu principali propri (chiave `n:…` in `menu_cfg`), che `menuApplica()` aggiunge alla barra.

### v150 — Importazione dei documenti del personale dalla cartella di rete (schema 98)
- `import_file` (v98): file attesi del piano (chiave = sha1 del percorso, documento di destinazione, nome, dimensione, data, percorso; ricevuti, caricato, allegato).
- `dip_doc_import_piano()` (lib/personale.php): tipi nuovi (con le sottocategorie della gestione documentale), documenti nuovi (origine `cartella`, date precedenti nello storico per i tipi «aggiorna») o file allegati a documenti esistenti; ripetibile (un file già nel piano non ricrea il documento). Codice temporaneo `dip_doc_import_token()` (hash in impostazioni, scadenza).
- API `dip_doc_upload` (senza sessione, intestazione `X-Token`): GET = file ancora da caricare; POST = pezzo del file (`X-File`, `X-Offset`, `X-Totale`), alla fine allegato `str_dipdoc` al documento.
- `aggiorna.php` `personale_doc`: spazio sul server, blocchi del piano, codice temporaneo, avanzamento, importazione dei dipendenti mancanti (`str_personale_importa`, che ora ricalcola lo stato dalle date).
- `strumenti/carica_documenti.ps1` (script PowerShell per il PC, riprende da dove si è fermato) e `strumenti/personale_classi.py` (regole di riconoscimento dei tipi dal nome dei file).

### v149 — Menu e nomi delle funzioni per azienda e divisione (schema 97)
- Tabella `menu_cfg` (v97): per divisione (e azienda) la chiave della voce (vista, con `#sotto-filtro` e `@n` se ripetuta; `g:<nome>` per i menu), il nome, il menu padre (`''` = menu principale), l'ordine e se è nascosta. Si salvano solo le voci diverse dal menu di base.
- `pubblico()` restituisce `menu` della divisione corrente; `menuCatalogo()` ricava il menu di base da index.html (per Facility e Strade); `menuApplica()` ricompone la barra con gli stessi pulsanti (nomi, posizione, ordine, titoletti del menu di base per le voci rimaste nel loro menu); `aggiornaMenu()` nasconde voci e menu nascosti. I permessi non cambiano.
- Amministrazione → «Menu e nomi delle funzioni» (`menucfg`, solo amministratore generale; API `menu_cfg`, `menu_cfg_salva`): righe = menu e funzioni (prima colonna il nome di base e la chiave), colonne = aziende e divisioni con nome, menu principale / sottomenu, ordine e nascosta; «Menu di base» per tornare al menu standard.

### v148 — Data e ora di fine dei lavori della squadra (schema 96)
- `str_prog_squadre.fine_data`, `fine_ora` (v96). `prog_squadra_salva` con `fineData`/`fineOra`: senza data la fine è il giorno dell'inizio, o il giorno dopo se l'ora è prima di quella di inizio (turno notturno); errore se la fine è prima dell'inizio. Copiate con la squadra (stessa distanza in giorni dall'inizio).
- Scheda della squadra: «Fine dei lavori» (data e ora) accanto a «Inizio del cantiere»; mostrata nella mia giornata, nella stampa del programma e nella richiesta SIV.

### v147 — Stato dalle date del contratto per tutte le divisioni e le aziende
- `str_dip_stati_aggiorna()` senza filtro di divisione: tutti i dipendenti di ogni azienda con documenti del contratto (assunzione, cessazione) ricevono lo stato dalle date; chi non ne ha mantiene lo stato scritto a mano.
- Anagrafica dipendenti Facility: campi «Data di assunzione» e «Data di cessazione» (`dipendente_salva` → `dip_date_salva()`): scrivono gli stessi documenti del contratto della scheda Strade (`documenti` + `documenti_personale`, divisione Facility, origine `facility`; tipi creati per l'azienda se mancano con `dip_tipi_contratto()`). Con una data lo stato lo decidono le date e la casella «Dipendente attivo» sparisce; elenco con «assunzione programmata dal …» / «cessato il …». `dati` restituisce `stato`, `dataAssunzione`, `dataCessazione` (`dip_date_contratto()`).

### v146 — Stato del dipendente Strade dalle date del contratto (schema 95)
- `dipendenti.stato` con il nuovo valore `assunzione_programmata` (v95). `str_dip_stato_date()` (lib/personale.php): contratto in vigore = ultimo documento assunzione/variazione con data ≤ oggi; fine = data della cessazione o scadenza; nessun contratto in vigore e assunzione futura → assunzione programmata; contratto finito → cessato (o assunzione programmata se c'è una nuova assunzione futura); altrimenti in forza. Senza documenti del contratto lo stato resta quello scritto a mano.
- `str_dip_stati_aggiorna()` solo per i dipendenti della divisione Strade che non sono anche nella Facility; chiamata al salvataggio del dipendente, dei documenti del contratto (anche all'eliminazione), alla firma della lettera di assunzione, una volta al giorno (`str_dip_stati_giro`: richiesta «notifiche», `lib/cron.php`, apertura del personale) e dalla migrazione v95.
- Interfaccia: filtro e scheda con «Assunzione programmata»; nella scheda lo stato è bloccato («dalle date del contratto») se ci sono documenti del contratto. Programmazione: per chi ha l'assunzione programmata l'errore c'è solo nei giorni prima dell'assunzione.

### v145 — Contabilità del cantiere: costi «evasi», documento Contabilità, SAL, fattura con evasione libera (schema 94)
- Costi e contabilità: vista «Per giorno» (`str_costi_data`: cantieri con documenti prestazione, ore scelte o contabilità nel giorno, con costi, ricavi e stato della contabilità) accanto a «Per cantiere».
- Righe di costo con chiave stabile (`tipo|risorsa|giorno` per manodopera, mezzi, attrezzature; `riga|id` per materiali e noleggi). Nella contabilità di un giorno ogni riga si contabilizza in tutto o in parte (`str_cont_costi`: cantiere, giorno della contabilità, giorno del costo, chiave, quantità; controllo del residuo in `str_contabilita_salva`). Colonne «Contab. altre» e «In questa contabilità», «mostra le righe già contabilizzate», «aggiungi i costi non contabilizzati dei giorni precedenti» (120 giorni, `cont_precedenti`), «Contabilizza tutto il residuo».
- `str_contabilita_valida`: numero SAL, codice accordo quadro e codice attuativo (codice interno o del committente) devono coincidere con AQ e attuativo del cantiere, altrimenti errore e niente validazione (`cont_codice_coerente`). Le righe vanno nel documento CON aperto con lo stesso SAL/AQ/attuativo o in uno nuovo se quello è tutto evaso (`cont_documento`); `str_contabilita.md_riga_id` collega la riga di contabilità alla riga del documento; `str_cont_giorni` registra la validazione. `str_contabilita_riapri` toglie le righe se non sono in un SAL (testata vuota eliminata).
- Motore documenti: tipi CON «Contabilità» e SAL «Stato avanzamento lavori» (ciclo attivo, SAL evade CON, FT evade anche SAL); `md_teste.sal_numero`, `aq_id`, `att_id` in testata (copiati dal documento di origine, numero SAL modificabile con `md_sal_numero`), righe con il proprio cantiere (documenti di più cantieri). CON non si modifica né si annulla dall'editor: `md_con_sposta` sposta righe non ancora in un SAL in un altro CON con lo stesso AQ/attuativo o in uno nuovo con il SAL indicato (`md_con_dest` per le destinazioni).
- Evasione libera SAL → fattura (`md_ft_da_sal`, `cont_ft_da_sal`): gruppi di righe del SAL (con la quantità evasa) → una o più righe di fattura con articolo, descrizione, quantità e prezzo diversi; in ogni gruppo il totale deve coincidere. Collegamenti in `md_evasioni` (riga creata, riga di origine, gruppo, quota di quantità e di importo ripartite in proporzione); `md_ricalcola`, `md_aggiorna_origini`, `md_annulla` e `md_json` (origini, successivi, `da`/`a` per riga) li considerano. Una fattura con evasione libera non si riapre (si annulla e si rifà).
- Prezzi a 4 decimali e quantità a 3 nei documenti (`numero_dec_o_null`): prima il salvataggio arrotondava il prezzo netto a 2 decimali. Stampa del documento con SAL, AQ, attuativo e cantiere della riga.

### v144 — Mappa dei mezzi GPS: sfondo OpenStreetMap
- Il sito invia `Referrer-Policy: same-origin`, quindi le richieste delle immagini di OpenStreetMap partivano senza il sito di provenienza e OpenStreetMap le bloccava («Access blocked»). Ora `czTiles()` chiede le immagini con `referrerPolicy: strict-origin-when-cross-origin` (solo per lo sfondo della mappa); se le immagini danno errore passa a CARTO Voyager (dati OpenStreetMap).

### v143 — Pagina «Mezzi GPS (Record)» nel menu
- La gestione del GPS di Record diventa una pagina propria (`strgps`, permesso Control room) con le voci di menu «Mezzi GPS (Record)» in Operativo (dopo «Anomalie dei mezzi») e in Presenze (dopo la Control room); il pulsante della Control room porta alla pagina.

### v142 — Record (GPS dei mezzi) v2: posizioni, abbinamenti, viaggi, presenza sul cantiere, km nelle prestazioni, anomalie (schema 93)
- `lib/record.php`: API v2 di Record (`https://api.recorditalia.net`, intestazione `secret`, 5 chiamate/s): `rec_api`, `rec_aggiorna_mezzi` (flotte → dispositivi con ultima posizione; abbinamento al mezzo per targa/telaio/matricola, autisti abbinati ai dipendenti per nome; telaio e marca/modello del mezzo se vuoti), `rec_anomalie` (guasto, alimentazione mancante e batteria di riserva bassa se attuali, nessun segnale da 7 giorni per i mezzi programmati negli ultimi 30 giorni; una aperta per mezzo e tipo), `rec_storico`, `rec_elabora` (viaggi chiave inserita → tolta in `str_gps` con km dal contachilometri, ore, autista; presenza dei mezzi nella zona del cantiere delle squadre del giorno in `rec_presenze`), `rec_giro` (incrementale, da ieri alle 00:00, 24 ore per chiamata, con limite di tempo; riprende al giro dopo), `rec_km_prestazione`. Giro automatico ogni 15 minuti (richieste «notifiche» dopo la risposta e `lib/cron.php`). Connessione al database riaperta dopo le chiamate lunghe (`rec_db_viva`).
- Database v93 (`record_v2`): `rec_mezzi`, `rec_autisti`, `rec_presenze`; `str_gps` + servizio, inizio/fine UTC, km del contachilometri, coordinate, autista Record, fonte; `str_prest_righe.km`, `km_gps` (vista `v_str_prest_righe` aggiornata); `str_anomalie.fonte`, `rif`. Collegamento attivo se la chiave è salvata.
- API: `rec_v2_stato`, `rec_v2_aggiorna`, `rec_v2_elabora`, `rec_v2_abbina`, `rec_v2_cfg`; squadra: `risorse[].gps` (presenza, km, autisti, posizione attuale e distanza dal cantiere) con avvisi «guidato da …» e «non risulta arrivato sul cantiere»; prestazione: km per riga mezzo (dal GPS se vuoti, divisi tra le prestazioni del giorno in proporzione alle ore), proposta `kmProposta`; anomalie con `fonte`.
- Interfaccia: Control room → «🛰️ Mezzi GPS (Record)» (mappa, abbinamenti mezzi e autisti, aggiorna/elabora, distanza dal cantiere, chiave); scheda squadra con le righe GPS dei mezzi; prestazione con la colonna Km (anche nelle coppie persona-mezzo); anomalie con il segno «🛰️ GPS».
- `aggiorna.php`: `rec_giro` (prova e diagnosi dal server).

### v141 — SIV visibile per Autostrade per l'Italia (schema 92)
- v92: `siv_richiesto = 1` per i committenti con il portale Autostrade (Autostrade per l'Italia), che finora non l'avevano: per questo il campo SIV non compariva.
- Squadre già validate di un committente con SIV: sulla scheda il campo «numero SIV» e «📧 Richiedi SIV» (se manca), stato «validata · SIV mancante»; `prog_siv_richiesta` accettato anche per squadre validate o prese in carico.

### v140 — Email della richiesta SIV indicata dall'utente (schema 91)
- `str_committenti_cfg.siv_richiesto` (v91): il committente può richiedere il SIV anche senza un'email fissa; la validazione in due tempi vale se `siv_richiesto` o se c'è un'email.
- `prog_siv_richiesta`: destinatari `a` scelti nella finestra di invio (proposti quelli del committente), controllati; con `salva` (solo chi modifica le anagrafiche) diventano l'email proposta del committente.
- Scheda del committente: casella «Richiede il SIV» ed «Email proposta per la richiesta di apertura SIV».

### v139 — Strade dei committenti, SIV e validazione in due tempi, km sullo schema, barriere dello spartitraffico (schema 90)
- Database v90 (`strade_committenti`): `str_strade_committenti` (strada ↔ committente), `str_committenti_cfg` (portale Autostrade AGE sì/no, email per la richiesta SIV) — tabelle separate, l'anagrafica `clienti` non cambia; `str_prog_squadre` + `siv`, `siv_richiesta_il/da`, `prov_il/da` (stato `provvisoria`), `pos_tratto` MEDIUMTEXT; `str_prestazioni.siv`; `str_segn_righe.posizioni` (JSON: verso del traffico nel disegno e posizioni relative di «lavori in corso», ultima freccia della testata, punto di lavoro, fine) letto per F.1, F.2, F.3, F.13, F.14, F.16, F.18, F.19, F.48 («lavori in corso» e testata). Autostrade per l'Italia: portale AGE attivo e strade collegate (rami del portale o gestore ASPI).
- Strade: «Autostrade» diventa «Strade e autostrade», ogni strada ha i suoi committenti; nei campi di cantiere, programma e prestazione si vedono le strade del committente del cantiere (tutte se il committente non ne ha).
- Fonte delle coordinate per committente: portale Autostrade solo per i committenti con AGE; per gli altri «Coordinate dai km (OpenStreetMap)» (punti noti, come prima) e posizionamento manuale (niente analisi del tratto: `sg_punti` e `prog_posiziona` lo rifiutano).
- Validazione: per i committenti con email SIV `prog_valida` porta la squadra da bozza a `provvisoria`; `prog_siv_richiesta` prepara (anteprima modificabile) e invia l'email ad Autostrade (risposte al capo cantiere); `prog_siv_salva`; la definitiva (`validata`, richiesta al magazzino come prima) solo con il numero SIV. Il preposto vede la squadra sullo smartphone solo dopo la definitiva. Il SIV passa alla prestazione (modificabile) e va nella stampa.
- `age_punti()`: barriere del margine sinistro (spartitraffico, `T_LAT` centrale, stessa carreggiata) dal «lavori in corso» alla testata da `lanciaRecuperaListaBarriereGeom.php` (tipologico: NJ cls, guardrail a tripla/doppia onda, muro, varco…, codice, filare, posa, descrizione), salvate nei dati del tratto; mostrate nella finestra Segnaletica, nell'anteprima, nella stampa e nella «mia giornata».
- Anteprima: tolta la striscia disegnata; i km si scrivono sull'immagine dello schema scelto nelle posizioni dello schema, e a monte dello schema si aggiungono «favorire il rientro» e mezzo integrativo. Editor delle posizioni nella scheda dello schema (Tabelle → Schemi segnaletici: scegli il punto e clic sull'immagine).

### v138 — Punti del cantiere, testata prima degli ostacoli, cartelli veri nelle stampe (schema 89)
- Database v89 (`geo_punti`): su `cantieri`, `str_prog_squadre`, `str_prestazioni` la corsia interessata (`corsia`) e km + coordinate di punto di lavoro (`pkm_lavoro`…), «lavori in corso» (`pkm_lavori`…), «favorire il rientro» (`pkm_rientro`…), mezzo integrativo (`pkm_integrativo`…); testata e fine usano le colonne del tratto (`pkm_da`/`latitudine`…, `pkm_a`/`latitudine_fine`…). `str_segn_righe.dist_lavori`: distanza dal «lavori in corso» all'ultima freccia della testata, letta sugli schemi ASPI F.2, F.3, F.14, F.18 (804 m), F.15, F.35, F.49 (1164 m), F.16, F.19 (1320 m); le altre si scrivono nella scheda dello schema.
- `lib/segnaletica.php`: `GEO_PUNTI`, `geo_colonne()` (eredità cantiere → programma → prestazione), `km_testo()`, `geo_coord_leggi()`, `geo_punti_json()`, `geo_simbolo()`/`geo_punti_html()` (stampe); `sg_geo_input` accetta `corsia` e `punti`; nuovi parametri modificabili (Tabelle → Autostrade): fine cantiere 50 m, testata 200 m prima del lavoro, «lavori in corso» 800 m se lo schema non lo indica, rientro 1000 m, mezzo integrativo 200 m, ostacolo 400 m, cartelli 150 m; restano raggio minimo di curva, margine prima dell'ostacolo e spostamento massimo.
- `lib/age.php`: `age_punti()` sostituisce `age_posizionamento()`: testata = lavoro − 200 m; se un ostacolo (curva con raggio sotto il minimo, dosso, galleria, corsie di accelerazione/decelerazione) è a meno di 400 m prima della testata, la testata va prima dell'ostacolo meno il margine e si ripete; poi lavori in corso, rientro, mezzo integrativo; coordinate di tutti i punti; avvisi per i cartelli vicino agli ostacoli; piazzola per il mezzo integrativo; tratti senza emergenza uniti. Dati veloci: corsie (`lanciaManageCorsie` per rettangolo), gallerie (`lanciaRecuperaListaOpereAgeGeomBBOX`, km da ASPI), piazzole (`lanciaRecuperaHub` PSE), SIV per rettangolo, curve e dossi dalla rete intera (`lanciaRecuperaAutostrada` PLA_CUR/ALT_DOS, in un file per un giorno, raggio delle curve calcolato dalla geometria), km di un punto con `lanciaRecuperaKmaDaCoordCPer`. Tempo: 25-45 s (limite del server 55 s).
- API: `sg_punti` (calcolo per le schede cantiere e prestazione, non salva), `prog_posiziona` (salva punti, indicazioni e dati del tratto sulla squadra; distanza «lavori in corso» dagli schemi scelti), `prog_note_salva` con `punti`; `aut_elenco` con `corsieChiuse` e `puntiNomi`; JSON di cantiere e prestazione con `corsia` e `punti`; stampa del programma con la tabella dei punti e i simboli.
- Interfaccia: campi di posizione rifatti (autostrada, carreggiata, corsia interessata, punto di lavoro, pulsante «Calcola i punti», tabella dei punti) su cantiere e prestazione; sulla squadra versione compatta; nella finestra «Segnaletica» la tabella dei punti modificabile, l'anteprima con i cartelli veri (immagini prese dal disciplinare ASPI: `assets/segnale_favorire_rientro.png`, `assets/segnale_lavori_in_corso.png`; passaggio obbligatorio disegnato; segni neutri per punto di lavoro, fine e mezzo integrativo); nella proposta dello schema la corsia interessata viene dal cantiere o dalla squadra. Tolte le emoji ⚠️/📌 dalle indicazioni (etichette «sicurezza»/«posizionamento»).

### v137 — Un solo pulsante «Segnaletica»: schema proposto, posizionamento, anteprima (schema 88)
- Programma lavori: tolti i pulsanti «📍 Verifica» (verifica OpenStreetMap, superata dai dati del portale Autostrade) e «📝 Posizionamento»; resta «🚧 Segnaletica» con tre schede: Schema segnaletico, Posizionamento e sicurezza, Anteprima. Coordinate e km restano sulla squadra.
- All'apertura, se la squadra ha autostrada, carreggiata e km di inizio e il tratto non è ancora analizzato (o km/carreggiata sono cambiati: `pos_tratto.chiave`), parte da sola l'analisi dal portale (`prog_posiziona`).
- `lib/age.php`: `age_corsie()` legge il grafo corsie del portale (`lanciaManageCorsie.php?ACT=GET_BBOX_LIST`, tipi CRS_NEW_EMERG_SI/NO: numero di corsie, tipo di banchina, larghezza) della carreggiata (`C_PER` restituito ora da `age_km_coord`); `age_posizionamento()` restituisce `tratto` (corsie, emergenza sì/ridotta/no, larghezza, svincolo, galleria, area di servizio) e aggiunge le indicazioni su corsie di accelerazione/decelerazione, tratti senza emergenza e cambi del numero di corsie. `age_accedi()`/`age_json()` preparano la sessione dell'applicazione (GET /AGE/): senza, i servizi rispondono vuoti.
- Proposta dello schema (in pagina): criteri dal tratto (corsie, emergenza, svincolo, galleria → sede) e dalla descrizione dei lavori (corsia interessata: emergenza/marcia/centrale/sorpasso o «corsia N»; fisso o mobile), modificabili; punteggio sugli schemi dei documenti attivi (esclusi quelli incompatibili), i 6 migliori con il motivo.
- Indicazioni: colonna «Da usare» (`str_prog_note.scelta`); la proposta dal portale segna da usare le critiche e quelle di sicurezza e conserva le scelte fatte a mano. Stampa e «mia giornata» mostrano solo quelle da usare, ordinate per km nel verso di marcia.
- Anteprima: km del primo cartello e della testata, striscia della carreggiata nel verso di marcia con le indicazioni numerate, elenco, immagini degli schemi scelti; pulsante «Stampa».
- Database v88 (`geo_posizionamento_2`): `str_prog_squadre.pos_tratto`, `str_prog_note.scelta`.

### v136 — Indicazioni di posizionamento e sicurezza delle squadre (schema 87)
- Database (migrazione `geo_posizionamento`, v87): `str_prog_squadre` + `pos_primo`, `pos_testata` (km), `pos_il`, `pos_da`; nuova tabella `str_prog_note` (squadra_id FK cascade, km, testo, tipo posizionamento/sicurezza, origine auto/manuale, critico, ordine).
- `lib/age.php`: `age_elemento()` classifica gli oggetti del portale (curva da PLA, dosso/avvallamento/pendenza da ALT, svincolo SL, piazzola PSE/PSO della carreggiata giusta, ponte/viadotto/galleria da OPE_MAG/OPE_MIN, area di servizio VER_AS/ADS, PMV, cantiere SIV non concluso); `age_posizionamento()` calcola il primo cartello (testata − verso × presegnalamento), interroga gli oggetti intorno a testata, primo cartello e tratto, li proietta sull'asse primo→testata (km stimato, scarta quelli a più di 90 m dall'asse), propone gli spostamenti (anticipare il primo cartello; testata prima o dopo l'elemento) e aggiunge i cantieri SIV della zona.
- API: `prog_posiziona` (proposta dal portale: sostituisce solo le note automatiche) e `prog_note_salva` (km come 13+050); `pos` nel JSON della squadra (programma, «mia giornata»), nel programma stampato.
- Interfaccia: pulsante «📝 Posizionamento» sulla squadra e scheda «Indicazioni di posizionamento e sicurezza» nella finestra del capo cantiere; riquadro nella «mia giornata».
- `aggiorna.php age_test`: parametri `posiziona` e `grezzo` per le prove dal server.

### v135 — Portale Autostrade (AGE) e coordinate del tratto (schema 86)

- `lib/age.php`: collegamento al portale «Google Earth Enterprise per Autostrade» dal server (accesso con le credenziali delle impostazioni, password cifrata, sessione rinnovata da sola): elenco dei rami ASPI (`age_rami`, in memoria un giorno), **coordinate da progressiva** per carreggiata crescente/decrescente o asse (`age_km_coord`, servizio `lanciaRecuperaKma`), oggetti vicini a un punto (`age_vicino`: svincoli, barriere, curve, dossi, piazzole, segnali…), **cantieri SIV** in un'area (`age_siv`). Azioni di aggiorna.php per impostare le credenziali e provare i servizi.
- Coordinate dalla progressiva (`sg_pkm`): prima il portale Autostrade (per la carreggiata scelta), poi i punti noti di prima.
- Coordinate di **inizio e fine** del tratto su cantiere (`cantieri.latitudine_fine/longitudine_fine`), squadra del programma lavori e documento prestazione (nuove colonne), con il pulsante «📍 Coordinate dai km» e l'inserimento «lat, long»; il programma e il documento prestazione le ereditano dal cantiere (e il documento dalla squadra del giorno).
- Timbratura: confronto con il tratto (distanza dal segmento tra inizio e fine) della squadra programmata quel giorno o del cantiere; luogo fisso del dipendente invariato.

### v134 — Unione dei clienti doppi Basko e Nume; controllo doppioni (schema 85)

- `clienti_unisci()` (lib/riorganizza.php, azione `clienti_unisci` di aggiorna.php con backup automatico prima): il cliente che resta tiene i suoi dati e completa quelli vuoti con l'altro; passano al cliente che resta tutti i collegamenti con vincolo (trovati dal database), file collegati, contatti, storico, impostazioni, suggerimenti della posta e le colonne senza vincolo (`CLIENTI_SENZA_VINCOLO`: cliente di fatturazione dei contratti, analitica); l'unione resta nello storico del cliente.
- Uniti in produzione, tenendo i clienti della divisione Strade: #4 «Basko S.p.a.» in #37 «BASKO SPA Unipersonale», #5 «Nume S.r.l.» in #38 «NUME SRL Unipersonale» (ora abbinati a Facility e Strade).
- Controllo di integrità: non sono doppioni i committenti distinti del gestionale Strade con la stessa partita IVA (es. strutture territoriali ANAS), cioè i gruppi in cui tutti hanno il codice del gestionale.

### v133 — Riorganizzazione, fase 4C: registro unico delle ore (schema 85)

- `ore_registro`: ore lavorate e giustificativi per azienda, divisione, dipendente, cantiere e giorno, con `ore` (numero), `codice` (giustificativo), `valore` (com'è scritto nella griglia), `origine` (rilevazione Facility / documento prestazione Strade), `riga` della griglia o `prest_riga_id` della riga del documento; vincoli verso aziende, divisioni, dipendenti, cantieri e righe dei documenti.
- Facility: `celle_manuali` è confluita nel registro (469 celle in produzione, controllo di uguaglianza fatto); `ore_cella_scrivi()` scrive e toglie le celle, `ore_allinea_righe()` tiene il dipendente della cella uguale a quello della riga (previsti e righe del mese). Vista `v_celle_manuali` con le colonne di prima.
- Strade: le ore delle righe «personale» dei documenti prestazione stanno nel registro (`ore_prestazione_scrivi()` al salvataggio); la vista `v_str_prest_righe` dà la stessa quantità di prima (controllo di uguaglianza fatto). Costi, presenze e documenti invariati.
- Funzionamento invariato in entrambe le divisioni.

### v132 — Riorganizzazione, fase 4B: rilevazione Facility con i dipendenti per id (schema 84)

- `assenze_giornata`: `dipendente_id` (con vincolo) al posto del nome; chiave univoca azienda + dipendente + giorno.
- `celle_manuali`, `assunzioni`, `righe_mese`: tolta la colonna con il nome del dipendente (era una copia dell'anagrafica); le viste `v_celle_manuali` (dipendente dalla riga: assunzione o riga del mese), `v_assunzioni`, `v_righe_mese`, `v_assenze_giornata` danno lo stesso nome di prima. Cambiando il nome in anagrafica non serve più aggiornare righe, celle e assenze.
- Rilevazione: il giustificativo di giornata si registra e si toglie per id del dipendente della riga (`riga_dipendente_id`). Funzionamento invariato.

### v131 — Riorganizzazione, fase 4A: costi in una sola tabella (schema 83)

- `costi` (azienda, genere dipendente/mezzo/attrezzatura, riferimento, tipo mensile/orario, anno, mese, costo, aggiornato) sostituisce `costi_mensili` (Facility), `costi_orari` (Facility, non più usata dalla v21) e `str_costi_orari` (Strade). Viste `v_costi_mensili` e `v_costi_orari` per le letture; scritture dirette su `costi` (costi mensili del personale, tariffe orarie Strade, azzeramento).

### v130 — Riorganizzazione, fase 3D: RdA e documenti prestazione nel motore documenti (schema 82)

- RdA (tipo RDA): azienda, divisione (quella della richiesta), anno, numero, stato, oggetto, cantiere, area, creazione/aggiornamento nella testata; dati propri (richiedente, descrizione, data di esecuzione, fornitore proposto, magazzino, ritiro, passo di autorizzazione, totale…) in `rda`. Vista `v_rda`.
- Documenti prestazione (tipo PRE, stato «registrata»): anno, numero, data, cantiere, caposquadra, note, creazione/aggiornamento nella testata; dati propri (descrizione, autostrada e progressive, meteo, furgone, versione) in `str_prestazioni`. Vista `v_str_prestazioni`.
- Motore dei generi: divisione presa dal documento quando ce l'ha (RdA), altrimenti dalla divisione corrente. `TABELLE_AZIENDA` senza `str_prestazioni`. Azzeramento di RdA e prestazioni dalla testata.

### v129 — Prove complete delle funzioni riorganizzate e due correzioni (schema 81)

- Provate tutte le funzioni toccate dalla riorganizzazione (elenco nei resoconti). Correzioni:
  - posta in arrivo: un suggerimento salvato prima della rinumerazione dei cantieri (v121) puntava a un cantiere inesistente e lo smistamento come segnalazione si fermava: ora il cantiere si verifica e, se non c'è, la mail si riconosce di nuovo;
  - selezione del personale: il documento creato alla firma della lettera e all'invio della proposta prende l'id restituito da `dpers_scrivi` (prima lo ricavava dall'ultimo inserimento, giusto solo per coincidenza).

### v128 — Riorganizzazione, fase 3C: contratti e preventivi nel motore documenti (schema 81)

- `md_teste`: + `revisione` (nella chiave univoca: le revisioni dei preventivi hanno lo stesso numero), `oggetto` fino a 2000 caratteri.
- Contratti (tipo CTR) e preventivi (tipo PRV): anno, numero, (revisione), data, stato, cliente, oggetto, note, creazione/aggiornamento nella testata; dati propri (testi, sezioni, valori, modello, collegamenti, versione…) nelle loro tabelle. Viste `v_contratti`, `v_preventivi`; scritture con `gen_scrivi` (salvataggio con controllo delle modifiche concorrenti, stato, nuovo contratto anche da preventivo, revisione, spostamento del preventivo in un'altra azienda con il tipo di quell'azienda, eliminazione dalla testata). Numerazione unica di gruppo per anno come prima.
- Unione dei contratti e storico delle modifiche leggono la vista (lo storico legge `v_<tabella>` per le tabelle con testata).

### v127 — Riorganizzazione, fase 3B: richieste extra e rapportini nel motore documenti (schema 80)

- Richieste extra (tipo RIC): anno, numero, data, stato, cliente, cantiere, oggetto, aggiornamento nella testata `md_teste`; dati propri (destinazione, servizio, descrizione, categoria, importo, budget ore, cliente di fatturazione, origine e dati della mail) in `richieste_extra`. Vista `v_richieste_extra`.
- Rapportini (tipo RAP): stato, cantiere, note, creazione nella testata; l'azienda viene dal cantiere, anno e numero (nuovi) dalla data di creazione. Dati propri (richiesta, segnalazione, fatturazione, esecuzione, chiusura, manuale) in `rapportini`. Vista `v_rapportini`.
- `gen_scrivi` generalizzato: colonna data propria del genere, stato predefinito, azienda ricavata dal cantiere; numerazione con `gen_numero` (richiesta extra da preventivo, da segnalazione, dalla posta). Eliminazioni ed azzeramento passano dalla testata.
- `TABELLE_AZIENDA`: + `md_teste`, `documenti`; tolte `richieste_extra` (ora senza azienda propria) e `str_cantieri` (non esiste più dalla v121: il controllo prima di eliminare un'azienda dava errore).

### v126 — Riorganizzazione, fase 3A: testate dei documenti nel motore documenti; segnalazioni (schema 79)

- `md_teste` diventa la testata di tutti i documenti: + `divisione_id`, `oggetto`, `stato` fino a 30 caratteri. `md_tipi.genere`: «motore» per i documenti di magazzino/acquisti/vendite, un tipo per ogni altro genere (SEG Segnalazione…), creato per azienda quando serve (`gen_tipo`). Il motore documenti (elenchi, configurazione, riepilogo del cantiere, azzeramento) considera solo il genere «motore».
- Segnalazioni: anno, numero, data, stato, cliente, cantiere, oggetto, note e date di creazione/aggiornamento nella testata; nella tabella `segnalazioni` restano i dati propri (`testa_id`, ora, segnalato da, canale, destinazione, tipo, priorità, descrizione, scadenza, responsabile, a carico del cliente, richiesta, causa, azione, risolta/chiusa il, versione). Stessi id. Vista `v_segnalazioni`; scritture con `gen_scrivi('segnalazione', …)` (salvataggio, stato, posta in arrivo); eliminando la testata si elimina la segnalazione.

### v125 — Riorganizzazione, fase 2C: collegamenti dei file (schema 78)

- `documenti_link` rinominata `allegati_link`: collega un file a uno o più oggetti (cliente, cantiere, dipendente, contratto…); `oggetto` diventa testo libero (non più elenco fisso) e il collegamento si elimina con il file. Aggiornati archivio documentale, unione dei contratti, azzeramento, controllo di integrità.

### v124 — Riorganizzazione, fase 2B: documento unico con i dati propri (schema 77)

- `documenti`: tabella unica dei documenti (azienda, divisione, genere, categoria, descrizione, data, scadenza, stato, numero, note, creato/aggiornato). Nasce dalla tabella dei documenti del personale (stessi id: rinnovi, lettere di assunzione ed eventi restano collegati).
- `documenti_personale`: dati propri dei documenti del personale (dipendente, tipo, documento collegato, data prevista, ore, livello, rischio, tronco, AQ/attuativo, contratto del cliente, CCNL, giudizio, limitazioni, origine, tag); la categoria del documento è quella del suo tipo.
- `documenti_clienti`: dati propri dei documenti dei clienti (cliente, inizio, fine, rinnovo, ISTAT); i file dei documenti dei clienti puntano al nuovo id.
- Viste `v_str_dip_doc` e `v_documenti_cliente` con i nomi usati finora; scritture con `dpers_scrivi()` e `dcli_scrivi()` (scheda dipendente, visite con ordine di servizio, selezione e lettere, eventi formativi, importazione del personale, documenti del cliente).

### v123 — Riorganizzazione, fase 2A: archivio unico dei file (schema 76)

- `allegati`: ogni file ha l'azienda (obbligatoria) e la divisione dell'oggetto a cui appartiene, ricavate dall'oggetto per i file esistenti (`ALL_PROPRIETARI`); divisione vuota per i file comuni a tutte le divisioni (articoli, fornitori, mezzi). I nuovi file le ricevono al caricamento (`all_ctx`), anche quelli dalla posta e dall'importazione degli schemi segnaletici.
- Categoria unica: il tipo di allegato delle richieste extra e dei rapportini (`tipo_allegato_id`) è confluito in `categoria_id`; vincoli verso aziende, divisioni e categorie dei documenti.
- L'archivio documentale legge solo i file dell'azienda e della divisione (prima scorreva tutti i file).

### v122 — Riorganizzazione, fase 1E: via le tabelle della struttura precedente (schema 75)

- Eliminate (restano nei backup): `ruoli`, `permessi`, `utenti_programmi` (sostituite da ruoli e permessi per divisione), `tipi_allegato` (ora sottocategorie dei documenti), `attivita_extra` (ora richieste extra), `str_bt`, `str_bt_righe`, `str_rmag`, `str_rmag_righe` (ora nel motore documenti). L'aggiornamento elimina una tabella solo se è vuota o se i dati sono già stati trasferiti.
- Tolto il codice che le usava: vecchie funzioni dei BT (`bt`, `bt_salva`, `bt_elimina`, `mag_bt_crea`), permessi e ruoli globali, finestra nascosta dei tipi di allegato, gruppo «BT e movimenti» dell'azzeramento; l'analisi dei dati legge le viste dei cantieri.

### v121 — Riorganizzazione, fase 1D: anagrafica unica dei cantieri (schema 74)

- `cantieri` è ora la tabella unica dei cantieri di tutte le divisioni (dalla tabella dei cantieri Strade, id conservati), con `divisione_id`; i 33 cantieri Facility aggiunti con nuovi id (vecchio id + 12202) e codice = codice Project oppure «FM-numero riga». Codice univoco per azienda e divisione.
- Dati propri della divisione in tabelle di estensione: `cantieri_facility` (riga, tipologia, servizio, festivi, ore, canone, fatturazione, conto, centri di costo Project) e `cantieri_strade` (AQ, attuativo, ODL, importo stimato). Nomi unificati: descrizione, cliente, date effettive.
- Riferimenti Facility rinumerati (rilevazione, budget, canoni, rate, analitica, rapportini, richieste extra, chiavi delle paghe, storico, collegamenti documenti); 25 vincoli ricreati verso la tabella unica.
- Viste `v_cantieri_strade` e `v_cantieri_facility` con i nomi usati finora; scritture con `cant_scrivi()` (salvataggio, importazioni, cantieri generali Project, copia in altra azienda). L'importazione Facility elimina solo cantieri Facility.
- Corretta la copia di un dipendente in un'altra azienda (colonna calcolata `nominativo`; abbinamento alla divisione Facility).

### v120 — Riorganizzazione, fase 1C: anagrafica unica dei dipendenti (schema 73)

- `dipendenti` è ora l'anagrafica unica delle persone dell'azienda (dalla tabella del personale Strade, con gli id conservati); le 23 persone della Facility sono state aggiunte con nuovi id (vecchio id + 460) e cognome/nome separati (con il codice fiscale quando c'è; altrimenti il cognome è la prima parola, con le particelle De, Di, La…). Colonne `nominativo` (calcolata da cognome e nome) e `nominativo_norm`.
- `dipendenti_divisioni`: abbinamento persona-divisione con i dati che dipendono dalla divisione (area, caposquadra), tolti dall'anagrafica.
- Riferimenti Facility rinumerati (assunzioni, righe del mese, costi mensili/orari, analitica, chiavi «dipendente|cantiere» delle paghe preparate, storico); vincoli ricreati verso l'anagrafica unica.
- Viste `v_dipendenti_strade` e `v_dipendenti_facility` (persone abbinate alla divisione con area, caposquadra, «attivo»): il programma legge dalle viste e scrive sulle tabelle (`dip_scrivi`, `dip_div_scrivi`). Eliminando una persona da una divisione resta nelle altre.
- Aggiornamento dello schema: dalla v72 la catena storica non si ripete; i passi nuovi sono in `migra_dopo_72()`.

### v119 — Riorganizzazione, fase 1B: mezzi e attrezzature dell'azienda (schema 72)

- `str_mezzi` → `mezzi`, `str_attrezzature` → `attrezzature` (rinominate all'inizio dell'aggiornamento con `riorg_rinomine()`, anche nello storico delle modifiche; i vincoli seguono le tabelle).
- `mezzi_divisioni`, `attrezzature_divisioni`: abbinamento alle divisioni (i mezzi esistenti alla divisione Strade); elenchi di mezzi e attrezzature filtrati sulla divisione corrente; i nuovi si abbinano a Strade.

### v118 — Riorganizzazione del database, fase 1A: anagrafiche abbinate alle divisioni (schema 71)

- `clienti_divisioni`, `fornitori_divisioni`, `articoli_divisioni`: tabelle di collegamento tra l'anagrafica (unica per azienda) e le divisioni in cui si usa; eliminata la colonna `clienti.divisioni` (testo «facility,strade»). Funzioni `in_div()`, `cli_div_sql()`, `anag_div()`, `anag_div_salva()` (lib/riorganizza.php).
- Migrazione: i clienti dalle divisioni scritte nel testo (e Facility se hanno cantieri Facility); fornitori e articoli abbinati a tutte le divisioni della loro azienda (come erano visibili finora).
- Fornitori e articoli: ogni divisione vede quelli abbinati; nella scheda «Divisioni in cui si usa»; i nuovi si abbinano alla divisione corrente.
- `destinazioni.cliente_id` (obbligatorio): la destinazione è una sede del cliente (assegnata dal cliente dei cantieri che la usano); scheda con il cliente, nel cantiere Facility si scelgono le sedi del suo cliente, controllo al salvataggio; importazione con la colonna «Cliente».
- aggiorna.php: `analisi_unificazione` (sola lettura) e `backup_db_scarica` per provare le migrazioni su una copia fedele del database.

### v117 — La mia giornata: scelta del giorno; correzione dell'accesso alle prestazioni

- «La mia giornata» ha il campo data con le frecce ‹ › (e «Oggi»): si vedono la programmazione, i documenti e la prestazione del giorno scelto, si prende in carico e si crea o apre la prestazione di quel giorno (la timbratura resta quella di oggi).
- Correzione: chi compila le prestazioni senza accesso alle anagrafiche (caposquadra) riceveva «Non hai accesso alle anagrafiche della divisione» creando la prestazione; ora `str_dati` restituisce i cantieri (della sua area) anche a chi ha la funzione «Documenti prestazione».

### v116 — Tolti i «livelli usati» dei committenti (schema 70)

- Accordo quadro, attuativo e ODL sono tre elenchi separati e il cantiere ha tre campi indipendenti e facoltativi: la scelta dei livelli usati da ogni committente non serviva più. Tolti dalla scheda e dall'elenco dei committenti, dai filtri di accordi/attuativi/ODL e del cantiere; eliminata la colonna `clienti.livelli_str`.

### v115 — Parametri della verifica della testata modificabili

- Tabelle → Autostrade → «Parametri della verifica della testata»: zona di presegnalamento prima della testata, zona della testata dopo l'inizio, zona di rientro dopo la fine, margine oltre l'elemento critico, raggio minimo di curva, allungamento massimo proposto (metri, con minimo e massimo; «Valori di base»). Si salvano per azienda (impostazione `sg_parametri_<azienda>`, `sg_parametri()`) e valgono per le verifiche successive; l'esito mostra i parametri usati.

### v114 — Cantierizzazioni: schemi segnaletici, autostrade e progressive, verifica della testata, registro delle prese in carico (schema 69)

**Programma lavori**: ogni squadra ha data e ora di inizio del cantiere, autostrada, carreggiata (verso km crescenti / decrescenti / entrambe) e progressive di inizio e fine (km + hm), latitudine e longitudine dell'inizio. Si prendono dal cantiere quando si sceglie il cantiere e si possono modificare; compaiono nella stampa del programma e nella «mia giornata». Le copie del giorno prima le riportano.

**Autostrada e progressive** anche su cantiere (con «Coordinate dalla progressiva di inizio») e documento prestazione (preso dalla squadra programmata del giorno o dal cantiere). Latitudine e longitudine sono sempre quelle dell'inizio del cantiere.

**Tabelle → Autostrade** (`str_autostrade`): elenco di partenza delle autostrade italiane; «Aggiorna da internet» legge nomi e gestori dalle relazioni stradali di OpenStreetMap; «Scarica i cippi» prende i cippi chilometrici (`str_autostrade_cippi`). Le coordinate di una progressiva si calcolano dai punti noti: cippi e inizi di cantieri e squadre con progressiva e coordinate (`sg_ancore`).

**Tabelle → Schemi segnaletici** (`str_segn_doc`, `str_segn_righe`): per cliente un documento con allegati i documenti del cliente e nelle righe gli schemi con codice, descrizione, pagina, immagine (allegato `str_segn_img`) e campi di raggruppamento: tipo di cantiere (fisso, mobile, tavola generale), sede (carreggiata, rami di svincolo, stazione, area di servizio, galleria), corsie della carreggiata, corsie interessate, tipo di intervento, durata (≤ / > 7 giorni), condizioni particolari (emergenza ridotta, presegnalamento solo in destra, prerestringimento, personale a terra, veicolo di protezione pesante, lunghezza della galleria, impianto freccia/croce…), gruppo libero. Caricati i 168 schemi del disciplinare ASPI rev. 03/2025 (F, S, M, G e tavole generali) con le immagini e il PDF in 4 parti.

**Programmazione → finestra «Segnaletica» del capo cantiere**: schemi filtrabili con anteprima, scelta e collegamento alla squadra (`str_prog_segn`). Scheda «Posizione e verifica della testata»: inizio sulla mappa (OpenStreetMap) o dalla posizione del telefono; la verifica scarica dal browser i dati di OpenStreetMap intorno all'inizio (Overpass, più server in alternativa), ricostruisce la carreggiata nel verso di marcia e cerca nella zona di presegnalamento e testata (1 km prima, 150 m dopo) e di rientro (300 m dopo la fine) curve con raggio < 600 m, svincoli, uscite (decelerazione) ed entrate (accelerazione), gallerie, piste di esazione, aree di servizio; propone di allungare inizio e/o fine («Applica»), con Street View e mappa (`sg_verifica_elabora`).

**La mia giornata**: inizio, autostrada e progressive, schemi segnaletici con le immagini. Documenti e schemi si aprono tramite `prog_apri`, che registra l'apertura: il preposto può prendere in carico solo dopo aver aperto tutti gli allegati e gli schemi della squadra.

**Operativo → Registro prese in carico** (`str_prog_log`): aperture dei documenti, prese in carico e tentativi non consentiti con data e ora, persona, utente, IP e dispositivo; esportazione Excel. Nuova funzione di permesso `str_segnaletica`. `db(true)` riapre la connessione dopo attese lunghe.

### v113 — Anagrafica magazzini sotto Tabelle

- L'anagrafica dei magazzini si apre da **Tabelle → Magazzini** (vista `strmaganag`); in Operativo resta «Magazzini: da evadere e giacenze» con le schede «Da evadere» e «Giacenze».

### v112 — Prestazione: scarico del furgone al cantiere e lista di rientro al magazzino (schema 68)

- Al salvataggio della prestazione (`md_prestazione_documenti`) il materiale usato dal furgone diventa un documento **SF** «Scarico furgone al cantiere» (causale `USO_CANT`, mezzo → cantiere, già evaso), uno per furgone, con le quantità indicate. Sostituisce i vecchi movimenti diretti della prestazione.
- Il materiale che resta sul furgone diventa una **LR** «Lista di rientro» per il magazziniere (furgone → magazzino dell'ultimo carico, altrimenti magazzino dell'area o centrale), nella scheda Magazzino → «Da evadere». Il magazziniere la conferma con «Conferma il rientro (reso)», che genera il **RS** (reso dal furgone, mezzo → magazzino) anche parziale; la LR diventa evasa.
- Risalvando la prestazione SF e LR si riscrivono; se il rientro è già stato registrato la LR non si aggiorna e compare un avviso. Eliminando la prestazione i documenti collegati si annullano (non se il rientro è già registrato).
- `md_teste.prestazione_id` collega i documenti alla prestazione; nella prestazione compare il riquadro «Documenti di magazzino» con i link.

### v111 — Merce riservata ai cantieri; ordini cliente collegati a cantieri e importi (schema 67)

- **Merce riservata**: nelle righe dei documenti passivi e dei carichi c'è «Riservata al cantiere» (`md_righe.riservata`); l'ordine generato da una RdA con cantiere la propone già segnata e il DDT fornitore la eredita. Si possono avere entrambi i casi: merce riservata al cantiere oppure nella giacenza normale.
- `md_riservate()`: per magazzino, articolo e cantiere, i carichi riservati meno le uscite dal magazzino verso quel cantiere successive al primo carico riservato. Giacenze: colonne «Riservata ai cantieri» (con il dettaglio) e «Libera». Nei documenti che escono dal magazzino si vede la giacenza **libera** (senza la merce riservata ad altri cantieri); nella verifica RdA la giacenza del centrale è quella libera per il cantiere della RdA.
- **Ciclo attivo collegato al cantiere**: ordini, DDT e fatture al cliente richiedono il cantiere; il cliente è il committente del cantiere se non indicato. Nelle righe dell'ordine si sceglie la voce dell'elenco prezzi valido per il cantiere (`md_righe.voce_id`, prezzo con il ribasso del listino; `md_voci`).
- **Economia del cantiere** (Costi → «Tutto il cantiere»): riquadro «Ordini e documenti del cantiere» con importo stimato, ordinato dal cliente, fatturato, da fatturare, stimato non ancora ordinato; ordinato, ricevuto e fatturato dai fornitori; elenco dei documenti (`md_cantiere_riepilogo`).
- Il salvataggio usa la causale proposta dal tipo quando non è indicata.

### v110 — Motore dei documenti: tipi configurabili, testa/righe, evasione, causali di magazzino (schema 66)

**Struttura** (`lib/motore_doc.php`)
- `md_tipi`: tipi di documento configurabili per ciclo (attivo, passivo, magazzino, richieste interne), intestatario, causali ammesse, valorizzazione (prezzi, sconti, IVA, totali), «si genera evadendo» (tipi di origine, anche la RdA) e destinazione proposta.
- `md_teste` / `md_righe`: testa (numero per tipo e anno, stato, causale, intestatario, luogo di origine e di destinazione, cantiere, caposquadra, squadra, RdA, riferimento esterno) e righe (articolo o descrizione, quantità, quantità evasa, prezzi, riga di origine o riga di RdA di origine).
- `md_causali`: da dove esce e dove va il materiale (magazzino, mezzo, cantiere, esterno). Alla conferma la causale genera i movimenti (`str_movimenti`, `doc_tipo = 'md'`); annullando o riaprendo si tolgono.
- Evasione riga per riga: il documento successivo prende le quantità residue (anche parziali); l'origine diventa «evasa in parte» o «evasa»; «chiudi il residuo» chiude a mano. Non si annulla un documento già evaso da altri.
- Tipi di base: OC, DDT, FT (attivo); OF (da RdA), DF (causale carico di magazzino o consegna diretta al cantiere), FF (passivo); RM richiesta al magazzino, LP lista di prelievo (da RM o RdA), SM scarico di magazzino e carico del furgone (da LP o RM), CM carico, RS reso dal furgone, TM trasferimento, RI rettifica.

**Magazzini**: area principale, aree secondarie, magazzino centrale (Ravenna) e magazzinieri di riferimento (`str_magazzino_aree`, `str_magazzino_utenti`). Le richieste della programmazione vanno al magazzino dell'area del cantiere (o della squadra), altrimenti al centrale. Scheda «Da evadere» con i documenti dei propri magazzini e i pulsanti per generare lista di prelievo e scarico.

**RdA**: sempre al magazzino centrale. In verifica il magazzino vede la giacenza del centrale e «Proponi dalla giacenza»; alla verifica la quantità disponibile diventa una lista di prelievo nel centrale; il resto si ordina con «Genera ordine al fornitore» (fornitore e prezzi dalle offerte scelte; destinazione magazzino o cantiere). L'evasione delle righe RdA (`rda_righe.qta_evasa`) conta solo i documenti generati direttamente dalla RdA.

**Programmazione**: il materiale della squadra diventa un documento RM (sostituisce `str_rmag`, che resta solo come archivio); ritirando la validazione la RM non ancora lavorata si annulla.

**Migrazione**: BT, carichi e resi (`str_bt`) diventano SM / CM / RS con i loro movimenti; le richieste al magazzino diventano RM (+ LP collegate). Le tabelle vecchie restano come archivio.

**Parametri**: Tabelle → «Tipi di documento e causali di magazzino» con il riepilogo dei documenti per tipo; Acquisti → «Documenti: ordini, DDT, fatture, magazzino». Permessi `str_documenti` e `str_doc_config`. Azzera: nuovo gruppo dei documenti.

### v109 — Materiale della squadra → richiesta al magazzino → lista di prelievo → BT (schema 65)

- Programmazione: pulsante 📦 sulla squadra per le righe del materiale necessario (articolo di magazzino con U.M., oppure descrizione libera; quantità e note) in `str_prog_materiali`. La copia dal giorno prima copia anche il materiale.
- Alla validazione si crea (o si aggiorna, se ancora da preparare) la **richiesta al magazzino** `str_rmag` / `str_rmag_righe` con cantiere, caposquadra (preposto) e furgone proposto (mezzo «furgone» della squadra, del preposto o guidato da lui). Ritirando la validazione la richiesta ancora da preparare si annulla; se è già in prelievo o evasa si avvisa.
- Magazzini → «Richieste dalla programmazione»: il magazziniere sceglie magazzino, furgone e caposquadra, vede le giacenze, crea la **lista di prelievo** (stampabile), segna le quantità prelevate e crea il **BT** (magazzino → furgone) con `mag_bt_crea`; le righe fuori magazzino non entrano nel BT. Eliminando il BT la richiesta torna in prelievo.
- Stati: da preparare, in prelievo, evasa (BT), annullata. Azzera: le richieste stanno nel gruppo «BT e movimenti di magazzino», il materiale delle squadre nel gruppo della programmazione.

### v108 — Documento prestazione: persona e mezzo sulla stessa riga

- La sezione «Personale e mezzi» ha una riga per persona: Dipendente | Ore | Mezzo usato | Ore mezzo | Note. Il mezzo scelto prende le ore della persona (seguono le sue modifiche); se le ore del mezzo si scrivono a mano restano quelle («↺ come persona» per riallinearle).
- Il mezzo abbinato è la riga mezzo con operatore = la persona (`operatore_id`, `ore_da_dip` per l'eredità delle ore). Sotto restano «Altri mezzi (senza persona)» e le attrezzature.
- Su smartphone ogni cella ha la sua etichetta.

### v107 — Timbratura: il cantiere scelto chiude la lista

- Nella pagina di timbratura, scelto il cantiere dalla ricerca, la lista si chiude e resta solo il cantiere scelto (con «cambia»): il pulsante «Timbra INIZIO» è subito sotto. All'apertura è già proposto l'ultimo cantiere usato (o quello programmato).

### v106 — Documento prestazione: mezzo collegato al dipendente con le sue ore (schema 64)

- Nella riga del dipendente si sceglie «+ collega un mezzo / attrezzatura»: si aggiunge la riga del mezzo con quel dipendente come operatore e le **stesse ore**, che seguono ogni modifica delle ore del dipendente (anche se il dipendente cambia). Nella riga del mezzo le ore non si scrivono a mano: «sgancia» le rende di nuovo libere.
- Nuova colonna `str_prest_righe.ore_da_dip`; al salvataggio il server ricalcola le ore dei mezzi collegati. Togliendo il dipendente si chiede se togliere anche i mezzi collegati.
- Il documento creato dalla programmazione collega già i mezzi a chi li guida.

### v105 — Ruoli Caposquadra e Operaio; squadra, documenti e segnalazioni dal link personale (schema 63)

- Nuovi ruoli della divisione stradale: **Caposquadra** (documenti prestazione in modifica, anomalie dei mezzi in lettura: vede e invia le proprie) e **Operaio** (anomalie in lettura). Il resto è «nessun accesso»; si possono cambiare in Permessi.
- Con un utente collegato al dipendente, «La mia giornata» (`#strgiornata`) mostra programmazione, timbratura, documento prestazione (per il preposto), documenti della squadra e segnalazioni. Il proprio link di timbratura si apre anche se il dipendente è fuori dall'area dell'utente.
- **Link personale** (senza utente): oltre alla timbratura mostra la squadra programmata e validata del giorno (cantiere, lavori, preposto, colleghi, mezzi), i documenti allegati alla squadra (`tb_allegato`) e il modulo per segnalare un problema a un mezzo con foto (`tb_anomalia`, fino a 6 immagini da 15 MB).
- Anomalie: chi non le gestisce vede solo le proprie (anche quelle inviate dal link) e quelle dei mezzi della sua area.

### v104 — Anagrafica mezzi completa con gru, programmazione delle squadre, anomalie dei mezzi, schede «3 minuti» in PDF (schema 62)

**Mezzi e attrezzature** (`lib/squadre.php`, Anagrafiche → Mezzi e attrezzature)
- Tutti i campi dell'Elenco Mezzi IGSA: dati tecnici, scadenze (bollo, revisione, assicurazione, tachigrafo, leasing), dati utili (proprietà, valori), dati Project (codice, categoria, costo, fine utilizzo); stato (in forza, non in forza, da demolire/vendere).
- Area principale e aree secondarie (`str_risorsa_aree`), come per i dipendenti: decidono quali capi cantiere li vedono nella programmazione.
- Le gru sono mezzi collegati sotto il mezzo su cui sono montate (`padre_id`), con portata massima e diagramma di portata (`portate`).
- «Cosa serve per guidarlo»: patente con categoria e abilitazioni (già esistenti), proposte all'importazione dalla tipologia.
- Importazione dall'Excel (`importa_strade` con `risorse`): 479 mezzi (470 con codice Project), 32 gru, 1.449 attrezzature; colonna CANTIERE → area (create GHEMME, BUSTO, BRENNERO, A14, A31, ORTE, ALFONSINE, GLORIE, NEVE E45). Script in `deploy/prepara_mezzi.py`.
- Elenco ad albero con filtri (stato, area, tipologia, scadenze entro 30 giorni), esportazione Excel, documenti del mezzo.

**Programmazione delle squadre** (Operativo → Programmazione squadre; `str_prog_squadre`, `str_prog_membri`, `str_prog_risorse`)
- Tre colonne (cantieri da cercare, persone dell'area, mezzi e attrezzature dell'area) da trascinare nel programma del giorno; il mezzo lasciato sulla persona è guidato da lei; la gru segue il mezzo.
- Controlli: contratto (assunzione, scadenza, cessazione), idoneità, documenti scaduti, formazione generale e specifica, permesso a manovre per il contratto del cantiere, BAW di cantiere e mezzi, ruoli con attestati validi; mezzi: stato, scadenze, anomalie aperte o mezzo fermo, abilitazioni di chi lo guida; persone o mezzi in più squadre.
- Ruoli parametrizzabili (preposto obbligatorio e unico, primo soccorso, antincendio) collegati ai tipi di documento.
- Validazione (con avviso sulle incongruenze), copia dal giorno prima, stampa come il foglio «programma lavori», documenti allegati alla squadra (`str_prog`).
- Smartphone (La mia giornata): il preposto vede la programmazione, la prende in carico, vede i documenti dei colleghi (abilitazioni, formazione, guida, permessi, ordine di servizio; mai i dati sensibili) e crea il documento prestazione già compilato con persone e mezzi programmati.
- Timbrature: chi è programmato sceglie solo tra i cantieri della programmazione validata del giorno.

**Anomalie dei mezzi** (`str_anomalie`, foto `str_anomalia`): segnalazione da smartphone (targa, descrizione, foto, mezzo fermo) e gestione da PC (stati aperta / in lavorazione / risolta, note).

**Schede «3 minuti»** (Operativo → Schede «3 minuti»): elenco con filtri, PDF che ricostruisce i moduli cartacei con le risposte (`sic_pdf`), invio per email.

**Correzione v104.1**: in produzione l'apertura della programmazione dava «Illegal mix of collations» (data passata come testo confrontata con date di default scritte come testo nella ricerca dei cantieri proposti): ora le date sono convertite con `CAST(? AS DATE)`.

**Permessi e azzera**: nuovi `str_programma`, `str_anomalie`, `str_sicurezza`; nuovo gruppo di azzera «Programmazione delle squadre e anomalie dei mezzi» (le anagrafiche restano).

### v103 — Collegamento al GPS Record tramite API (schema 61)

- Nuovo `lib/record.php`: in Personale → Control room, pulsante «📡 Collegamento Record» con indirizzo delle API, metodo, tipo di accesso (chiave nell'intestazione o nell'indirizzo, utente e password basic, utente e password → token), parametri del periodo e formato delle date. Chiavi e password sono cifrate in `impostazioni` (`str_record_<azienda>`) e non tornano mai al browser.
- «Prova» chiama Record senza salvare e mostra la risposta, i campi trovati e l'abbinamento (targa, data, inizio, fine, km, autista); «Scarica e salva» importa un periodo (al massimo 31 giorni).
- Lettura di risposte JSON (anche annidate, con date ISO, italiane o timestamp, convertite in ora italiana) e CSV; i campi si riconoscono da soli o si indicano a mano.
- Scaricamento automatico ogni 2 ore di ieri e oggi (giorni indietro modificabili), da `lib/cron.php` o dalle richieste degli utenti. L'esito dell'ultimo scaricamento resta visibile.
- L'importazione da file e quella da Record usano la stessa funzione `gps_salva` (riscaricare lo stesso viaggio lo sostituisce, non lo duplica).

### v102 — Magazzini e BT, prestazione da smartphone, timbrature geolocalizzate, control room e presenze (schema 61)

**Magazzini e BT** (`lib/presenze.php`, menu Operativo → Magazzini BT e giacenze)
- Anagrafica `str_magazzini` con Ravenna, Olgiate Olona, Romagnano Sesia, Valsamoggia, Fiesso Umbertiano (aggiungibili altri).
- Documenti `str_bt` / `str_bt_righe`: carico (entra in magazzino), BT (scarica il magazzino e carica il furgone/caposquadra), reso. Ogni riga genera movimenti in `str_movimenti`; le giacenze si calcolano dai movimenti per magazzino, mezzo e cantiere.

**Documento prestazione**
- Caposquadra e furgone in testata; sezione «Materiale sul furgone» con giacenza e quantità usata: l'uso scarica il furgone e carica il cantiere.
- Mezzi con operatore (le ore si ereditano dal dipendente, modificabili) e attrezzature con ore.
- Costi: personale dalla tabella costi mensili (se manca il mese, il primo mese precedente), mezzi e attrezzature dal nuovo campo `costo_orario` (se vuoto, il costo mensile).
- Sezione foto; editor utilizzabile da smartphone.
- Meteo dalle coordinate della timbratura di inizio del caposquadra (`meteo_fonte`), altrimenti dal cantiere.

**Timbrature** (`str_timbrature`)
- Pagina mobile con link personale (token, senza account): cerca cantiere, Timbra INIZIO, Timbra FINE, con posizione GPS.
- Se il dipendente ha il flag «luogo fisso» con lat/lon, il riferimento è quello; altrimenti le coordinate del cantiere. Oltre il raggio (parametro) la timbratura è segnalata «fuori».
- Il caposquadra all'inizio deve compilare «3 minuti per la sicurezza» e la «Checklist 3 minuti» (`str_sic_schede`, `str_sic_risposte`), collegate alla prestazione.
- Dalla scheda dipendente: utente collegato, caposquadra, luogo fisso, link di timbratura (copia, WhatsApp, rigenera). Voce Operativo → La mia giornata.

**GPS mezzi, control room e presenze**
- Importazione del file esportato da Record Italia (`str_gps`): targa → mezzo, autista → dipendente, ore e km.
- Control room: per dipendente e giorno confronta ore della prestazione, delle timbrature (nette della pausa automatica: oltre 6,5 h si toglie 1 h, parametri modificabili) e del mezzo; se coincidono (tolleranza) va bene, altrimenti si sceglie. Le ore scelte (`str_ore_scelte`) sostituiscono quelle della prestazione nei costi di cantiere.
- Rilevazione presenze: griglia mensile delle ore scelte con esportazione Excel, base per le paghe.

**Permessi e azzera**
- Nuovi permessi `str_magazzino`, `str_controlroom`, `str_presenze`.
- Azzera: nuovi gruppi «Timbrature, schede, GPS e ore scelte» e «BT e movimenti di magazzino»; azzerare le prestazioni toglie anche i movimenti dei materiali usati. Le anagrafiche e i parametri restano.

### v101 — Menu Personale e Operativo, listino fornitore sotto i corsi, selezione e assunzioni (schema 60)

**Menu**
- Nuovo menu **Personale**: Anagrafica dipendenti, Calendario, Corsi e pagamenti, Selezione e assunzioni, Modelli di lettere e moduli.
- Nuovo menu **Operativo**: Richieste all'ufficio personale (per il capo cantiere). Le voci sono state tolte da Anagrafiche.

**Corsi e pagamenti: listino del fornitore ad albero sotto il costo**
- Nuova tabella `str_forn_listino` per le voci del fornitore (codice, descrizione, U.M., prezzo), gestita con il pulsante «Listino del fornitore».
- Sotto ogni corso (▸ voci) si aggiungono righe dal listino o righe libere (`str_evento_costi`). La quantità proposta per le voci a persona è il numero di partecipanti.
- Il totale da pagare del corso è la somma delle righe. Le righe compaiono anche nell'RP.

**Selezione e assunzioni** (`lib/hr.php`)
- Nuovi permessi:
  - `str_selezione`: Operativo, al capo cantiere di default;
  - `str_hr`: ufficio personale;
  - `str_hr_autorizza`: datore di lavoro, con la propria firma.
- Richieste (`str_hr_richieste`), dall'Operativo o dall'ufficio personale stesso:
  - **valutazione di un CV**: il candidato diventa dipendente con stato **potenziale** e il CV viene allegato al documento «Curriculum vitae» con i tag;
  - **ricerca e selezione**: ruolo, numero di persone, descrizione;
  - sono registrati data, utente che richiede, area e note.
- Stati della richiesta: inviata, presa in carico, colloquio programmato (con data e ora), colloquio fatto, preparazione proposta, chiusa, annullata. Chi ha richiesto riceve un'email a ogni cambio di stato; l'ufficio personale riceve un'email per ogni nuova richiesta.
- Candidati (`str_hr_candidati`) con stato, data del colloquio e note. Si aggiungono dipendenti esistenti o nuovi potenziali con il CV.
- Storico completo di stati, date e utenti (`str_hr_storico`) per richieste, candidati e lettere.
- Dipendenti: nuovo stato «potenziale» (filtro Stato nel riepilogo). Nuovo campo **tag** dei documenti, con la ricerca «Cerca nei CV» per esperienze e abilità. Nuovi tipi di documento «Curriculum vitae» e «Proposta di assunzione».
- **Modelli** (`str_hr_modelli`) collegati ai CCNL:
  - proposte e lettere di assunzione: titolo, intestazione, articoli numerati, chiusura, accettazione ex art. 1341, ricevuta, con segnaposto `{{…}}`;
  - **moduli della qualità**: di testo (consenso al trattamento dei dati, DUD 04 candidati, comunicazione cedolini web) oppure PDF (detrazioni 2026, TFR3, decreto trasparenza solo per l'agricoltura), con «sempre nell'assunzione».
  - I modelli di partenza sono ricavati dai documenti di IGSA (`lib/modelli/hr_modelli.json`).
- **Proposta** (`str_hr_lettere`, numero P-anno-n): si crea dal candidato o direttamente per un dipendente, scegliendo CCNL, livello e modello.
  - Dati del contratto: tempo pieno/parziale, determinato/indeterminato, decorrenza, scadenza, durata, validità, luogo di lavoro, categoria, qualifica, livello, mansione, retribuzione, ore, giornate, prova, esigenze, luogo e data.
  - Il testo è modificabile per la singola lettera, con l'avviso dei dati mancanti nell'anagrafica.
- Flusso: bozza → da autorizzare (email a chi autorizza) → autorizzata dal datore di lavoro, con la firma stampata (immagine caricata in «La mia firma») → inviata → accettata/rifiutata. Una modifica la riporta in bozza.
  - Invio per email, con la lettera in Word e il link.
  - Invio per WhatsApp: si apre wa.me con il messaggio e il link pubblico alla lettera (`hr_doc`, token valido 30 giorni).
  - La proposta inviata va tra i documenti del candidato.
- **Lettera di assunzione** (A-anno-n) dalla proposta accettata, con modello del CCNL e moduli proposti in base al CCNL.
  - Stampa: lettera e moduli di testo in un unico documento. Il «Pacchetto (ZIP)» contiene il Word e i moduli PDF.
  - «Firmata»: crea il documento «Assunzione» nella scheda (decorrenza, scadenza, tipo di contratto, livello, lettera allegata), il dipendente passa in forza e la richiesta viene chiusa.
- Stampe: pagina HTML stampabile (scritta BOZZA finché non è autorizzata) e Word con intestazione IGSA (`lib/modelli/lettera_hr.docx`).
- Azzera dati (Strade): nuovo gruppo «Selezione e assunzioni». Il Personale non si azzera se restano lettere.

### v100 — Calendario dell'ufficio personale, avvisi ai dipendenti, corsi e pagamenti, RP (schema 59)

**Calendario personale** (Strade → Anagrafiche → Calendario personale; permesso `str_eventi`)
- Viste giorno, settimana e mese come Outlook. Si clicca su un orario libero per creare l'evento, su un evento per aprirlo (finestra con tutti i dati).
- Dati dell'evento: documento da fare/aggiornare (tipo di documento), descrizione, data, ora di inizio e di fine, fornitore (dall'anagrafica), luogo, DPI e attrezzatura occorrente, note.
  - Il campo DPI e attrezzatura viene dal nuovo campo `occorrente` del tipo di documento (Tabelle → Tipi di documento) e si può adattare all'evento.
- Partecipanti: si aggiungono uno per uno, oppure con «Suggeriti», che elenca i dipendenti in forza con il documento scaduto o in scadenza (default 60 giorni; anche chi non ce l'ha) non ancora programmati.
- Collegamento ai documenti: ogni partecipante ha il documento del tipo collegato e la sua **data prevista di acquisizione** diventa la data dell'evento.
  - Tipi «aggiorna»: si usa il documento esistente.
  - Tipi «nuovo»: si usa un documento ancora da fare, altrimenti se ne crea uno «Da fare».
  - Se si toglie un partecipante o si annulla l'evento, il documento creato e mai compilato si elimina; altrimenti si toglie la data prevista.
- Esito (dal giorno dell'evento): si spuntano i presenti.
  - Presenti: il documento prende la data del corso e la scadenza dalla validità del tipo. Per i tipi «aggiorna» le date precedenti vanno nello storico.
  - Assenti: si toglie la data prevista.
- Stampa del giorno o della settimana: tutti i dati degli eventi e l'elenco dei partecipanti con colonna per la firma.

**Avvisi ai dipendenti** (`lib/eventi.php`), con email e telefono dall'anagrafica del dipendente
- Al salvataggio: conferma ai nuovi partecipanti. Se cambiano data, ora o luogo, variazione a chi c'era già. Se l'evento è annullato, avviso di annullamento.
- Promemoria 7, 3 e 1 giorno prima, con un messaggio standard che chiede di avvisare il 3402308459 (numero modificabile) se non si può partecipare.
  - Si invia il promemoria più vicino già dovuto, una volta sola, e solo a chi era iscritto prima di quel giorno.
- Canali:
  - email (sempre, disattivabile);
  - WhatsApp con l'API Cloud di Meta: modello «Utilità» da far approvare, 7 variabili, circa 2-3 centesimi a messaggio;
  - oppure SMS (smshosting.it, circa 6-8 centesimi).
  - Le impostazioni sono in ⚙ Avvisi del calendario; token e secret sono cifrati e c'è un invio di prova. Ogni avviso è registrato in `str_evento_avvisi` ed è visibile per partecipante.
- I promemoria partono da `lib/cron.php` (cron di Hostinger, ogni ora: `/usr/bin/php …/public_html/lib/cron.php`). In mancanza del cron partono, al massimo una volta l'ora, dalle richieste degli utenti collegati (dopo la risposta di `notifiche`).

**Corsi e pagamenti** (Strade → Anagrafiche → Corsi e pagamenti)
- Elenco per anno con filtri. Colonne: documento da fare/aggiornare e descrizione, data del corso, fornitore, partecipanti, stato del corso, **totale da pagare** (inserito dall'utente), stato (da pagare, con l'eventuale data della richiesta, oppure pagato), RP.
- Con le righe selezionate:
  - «Chiedi pagamento all'amministrazione»: email all'indirizzo impostato, con elenco, totale e link al programma;
  - «Segna pagati» / «Rimetti da pagare», con nuovo permesso `str_pagamenti` per l'amministrazione;
  - «Genera RP»: documento di prefatturazione `RP-anno-numero` per un solo fornitore, con le righe, i partecipanti e il totale imponibile, stampabile. Si usa per il controllo della fattura del fornitore.
- Azzera dati (Strade): nuovo gruppo «Calendario personale e RP».

### v99 — Personale: rinnovo dei documenti «nuovo documento» o «aggiorna lo stesso documento» (schema 58)

- Nuovo parametro del tipo di documento, «Al rinnovo» (`str_doc_tipi.rinnovo`):
  - **nuovo**: alla scadenza si aggiunge un nuovo documento, una riga per ciascuno (es. visita medica). Il precedente va nello storico con i suoi allegati.
  - **aggiorna**: alla scadenza si aggiornano lo stesso documento e le sue date e si carica un nuovo allegato (es. formazione sicurezza). Gli allegati si accumulano sulla stessa riga.
- Ogni volta che cambiano data o scadenza di un documento «aggiorna», le date precedenti (con numero, ore, livello, stato) vanno nella nuova tabella `str_dip_doc_rinnovi`. Nella scheda del documento compaiono come «Storico delle date»; una riga inserita per errore si può togliere.
- Valori iniziali: **aggiorna** per Formazione, Abilitazioni e Guida (patente, safety car). **Nuovo** per visita medica, ordine di servizio, assunzione e variazioni, permesso di soggiorno, categorie protette, permessi a manovre. Si cambiano in Tabelle → Tipi di documento.
- Nella scheda del dipendente:
  - il pulsante «🔁 Rinnova» sul documento attuale apre il rinnovo sotto la riga, secondo il parametro del tipo (nuove date e nuovo allegato sulla stessa riga, oppure nuovo documento con i dati utili già compilati);
  - accanto a ogni tipo è indicato come si rinnova;
  - per i tipi «aggiorna» che hanno già un documento non compare più «+ Nuovo», salvo quelli distinti per tronco.
- Corretto: in v98 la nuova versione di aggiorna.php aveva tolto per errore le azioni integrita, diagnosi, importa_strade e struttura. Sono state ripristinate identiche alla v97.

### v98 — Azzera dati: gruppi Strade e copia completa del database prima di ogni azzeramento

- Nella divisione Strade si possono azzerare anche:
  - Prestazioni e contabilità: prestazioni, righe, meteo e contabilità dei cantieri;
  - Cantieri, con i loro allegati;
  - Personale: dipendenti con aree, documenti, file e costi orari dei dipendenti;
  - Accordi quadro, attuativi e ODL, con i loro allegati.
- Le dipendenze sono controllate prima di cancellare. Per esempio non si azzerano i cantieri se restano prestazioni, né gli AQ se restano cantieri o permessi del personale collegati.
- Non vengono mai toccate tabelle di configurazione, parametri e tipi (impostazioni, utenti, permessi, aree, flussi, tabelle, tipi documento, categorie, listini, voci, CCNL, alloggi, mezzi, attrezzature, abilitazioni, festivi). Restano anche committenti e clienti.
- Prima di ogni azzeramento (qualsiasi divisione) viene fatta una copia completa del database in `allegati/backup_db`. Se la copia non riesce, non si cancella nulla. A fine operazione l'utente vede i nomi delle due copie (database e dati cancellati).
- La copia del database è ora in `lib/backup_db.php`, condivisa con l'azione `backup_db` di aggiorna.php.

### v97 — Personale: dettagli mansione e aree scelti e aggiunti dall'utente

- Nella scheda dipendente i dettagli mansione e le aree non sono più elencati tutti con le caselle di spunta: si vedono solo quelli assegnati, come etichette con ✕ per toglierli.
- Il menu "+ aggiungi dettaglio…" / "+ aggiungi area…" propone solo i valori non ancora assegnati.
- L'area principale è sempre compresa tra le aree del dipendente.

### v96 — Personale: documenti ad albero con storico, campi sensibili dell'anagrafica, vista estesa (schema 57)
- **Documenti ad albero** nella scheda del dipendente: gruppo → tipo di documento → documenti. Per ogni tipo: stato attuale (colorato), numero di documenti attuali e nello storico, «+ Nuovo» per aggiungerne altri dello stesso tipo (es. più visite mediche). I documenti **attuali** (l'ultimo per tipo; per permessi a manovre uno per contratto, per l'induction uno per tronco) sono sempre visibili, quelli **passati** nello «Storico». Gruppi e tipi si aprono e chiudono (Apri tutto / Chiudi tutto), lo stato resta mentre si lavora.
- **Campi sensibili dell'anagrafica** (Tabelle → Campi sensibili dell'anagrafica): codice fiscale, sesso, data e luogo di nascita, cittadinanza, email, telefono, indirizzo di residenza, alloggio, mansione, taglie, note. Quelli scelti sono visibili solo con il permesso «dati sensibili»: per gli altri il server non li manda (scheda «riservato», riepilogo, filtri ed Excel vuoti) e non li possono modificare.
- Nuovi campi **indirizzo di residenza** (indirizzo, CAP, comune, provincia).
- Il riepilogo si apre nella **vista estesa** (la compatta resta a scelta).
- Pubblicata il 01/12/2026 dopo il backup `db_20261201_123307_schema56.sql.gz`.

### v95 — Riepilogo del personale: filtri avanzati e viste salvate
- **Filtri avanzati**: si aggiungono solo i campi che servono («+ Aggiungi un filtro»), ognuno con più valori (basta uno dei valori; «escludi» per il contrario); più filtri insieme valgono tutti. Campi: area (principale o aggiuntiva), mansione, dettagli mansione, alloggio, cittadinanza, comune/stato di nascita, sesso, fascia d'età, contatti mancanti, taglie; categoria di patente valida, tipo di contratto, CCNL, livello/qualifica, termine del contratto (indeterminato, entro 30/90 giorni, passato); permesso a manovre valido per accordo quadro / attuativo; per **ogni tipo di documento** lo stato (valido, in scadenza, scaduto, da fare, mancante). Ricerca tra i valori quando sono molti.
- **Viste salvate** (filtri e colonne) nel browser, da richiamare con un clic.
- Barra dei filtri più snella (restano ricerca, area, gruppo di colonne e scadenze); nella vista compatta il nome del dipendente va a capo.

### v94 — Riepilogo del personale compatto, scelta delle colonne, esportazione Excel completa
- Le colonne c'erano tutte (42) ma la tabella era larga oltre 7.000 pixel: ora la **vista compatta** (predefinita) ha intestazioni verticali e celle brevi (date gg/mm/aa, categorie della patente, numero di permessi validi, ⚠ per le limitazioni; dettagli nel suggerimento), con nome e area fissi; la vista estesa resta disponibile. Barra di scorrimento orizzontale anche sopra la tabella.
- Pulsante **«Colonne»**: si scelgono le colonne da mostrare, per gruppo (scelta ricordata nel browser).
- **Esporta in Excel**: foglio «Riepilogo» con tutta l'anagrafica (CF, nascita, cittadinanza, contatti, mansione e dettagli, aree, alloggio, taglie, stato) e le colonne visibili; foglio «Documenti» con tutti i documenti, una riga ciascuno con tutti i campi. Rispetta i filtri e i permessi sui dati sensibili.

### v93 — Tabelle del personale: modifica sotto la riga
- In Tabelle → tipi di documento, alloggi e CCNL il modulo di modifica si apre **sotto la riga** scelta (il nuovo elemento sotto il pulsante «+ Nuovo»), senza tornare in cima alla pagina.

### v92 — Personale: documento in modifica sotto la sua riga
- Nella scheda del dipendente il documento da modificare (o da aggiungere, o la proroga di un'assunzione) si apre **direttamente sotto la sua riga**, non più in cima alla pagina; la pagina non salta. Dopo il salvataggio di un nuovo documento resta aperto per allegare il file. I documenti sono fuori dal modulo dell'anagrafica (niente moduli annidati).

### v91 — Strade: menu Tabelle, nuovi tipi di documento, documenti del personale nella gestione documentale (schema 56)
- Nuovo menu **Tabelle** nella divisione Strade: tipi di documento (formazione, abilitazioni, contratti…), contratti (CCNL, livelli e qualifiche), alloggi, mansioni e dettagli mansione, cittadinanze e comuni di nascita, taglie. Prima erano raggiungibili solo dal pulsante della pagina Personale.
- Pulsante **«+ Nuovo tipo di documento»**: tutti i tipi di documento si creano e si parametrizzano (campi, gruppo, validità, sensibile, colonna nel riepilogo), compresi quelli di sistema.
- **Gestione documentale**: gli allegati dei documenti del personale compaiono nei Documenti della divisione Strade, ognuno nella sottocategoria del suo tipo (sotto «Personale e mezzi», create e tenute allineate da sole: `str_doc_tipi.categoria_id`), con data e scadenza del documento, collegati al dipendente e apribili nella sua scheda; i tipi sensibili solo per chi ha il permesso. Anche i testi dei CCNL. Nuovo oggetto «Dipendente» per collegare all'archivio qualsiasi documento.
- Pubblicata il 01/12/2026 dopo il backup `db_20261201_114415_schema55.sql.gz`.

### v90 — Strade: personale, documenti, abilitazioni e permessi a manovre (schema 55)
- **Anagrafica del personale Strade** (`str_dipendenti`), separata dai dipendenti della Facility per non toccarla: codice Project, cognome, nome, sesso, codice fiscale, data e comune/stato di nascita e cittadinanza (tabellati), email, telefono, mansione e dettagli mansione (tabellati, più valori), alloggio aziendale (`str_alloggi`), area principale e **più aree** (`str_dip_aree`: decidono quali capi cantiere vedono il dipendente), taglie di scarpe, giubbotto, maglia e pantaloni (tabellate), stato in forza / cessato. Le righe dei documenti prestazione e i costi orari ora puntano a questa anagrafica (migrazione dei dipendenti già usati).
- **Documenti del dipendente con storico** (`str_dip_doc`) e **tipi di documento configurabili** (`str_doc_tipi`: gruppo, campi, validità in mesi che calcola la scadenza, sensibile, colonna nel riepilogo): patente con categorie e loro scadenze, CQC e ADR, stato (valida, ritirata, da convertire); safety car; assunzione (data, termine, tipo di contratto, CCNL con variante territoriale + livello + qualifica) con proroghe / trasformazioni / cessazione collegate; permesso di soggiorno; categorie protette; visita medica (giudizio e limitazioni) che **genera l'ordine di servizio** stampabile; induction e ASPI Ri-formiamoci per tronco; tutte le formazioni e abilitazioni della tabella (data, scadenza, data prevista di acquisizione, ore, livello, rischio); **permessi a manovre** per accordo quadro o attuativo con numero e scadenza. Allegati su ogni documento; CCNL con testo allegato.
- **Riepilogo come il foglio Excel** (Anagrafiche → Personale): una riga per dipendente e una colonna per tipo di documento, colori per scaduto / entro 60 giorni / da fare, filtri per area, mansione, categoria di patente, gruppo di colonne e scadenze; clic su nome o cella per aprire scheda e documenti in un'altra pagina del browser (`#strdip/id/tipo`); esportazione in Excel.
- **Dati sensibili**: nuovo permesso `str_dip_sensibili`; i tipi segnati come sensibili (visita medica, categorie protette) e i loro allegati sono visibili solo a chi lo ha; gli altri vedono l'ordine di servizio con le sole limitazioni operative. Nuovo permesso `str_personale` (titolare modifica, capo cantiere in lettura e solo per le sue aree).
- **Abilitazioni richieste da mezzi e attrezzature** (`str_risorsa_abilitazioni`): tipo di documento ed eventuale categoria di patente; nei documenti prestazione si indica l'**operatore** del mezzo o dell'attrezzatura e il programma verifica i documenti alla data (patente e categoria, scadenze, idoneità sanitaria) e segnala gli avvisi.
- **BAW e convalidatore** su accordi quadro e attuativi.
- **Importazione** del foglio «SOLO PERSONALE IN FORZA» (`strumenti/prepara_personale.py` + `importa_strade.py personale`): 459 dipendenti, 10.149 documenti (di cui 5.838 permessi a manovre), 33 aree, 13 alloggi, 12 CCNL, BAW di 13 contratti; 113 valori non interpretabili scartati (elenco consegnato). Permessi dei contratti senza corrispondenza: salvati con il codice del cliente, da collegare all'accordo quadro/attuativo.
- Pubblicata il 01/12/2026 dopo il backup `db_20261201_113009_schema54.sql.gz`.

### v89 — Strade: costi orari, vista del capo cantiere, contabilità e analisi costi/ricavi (schema 54)
- **Costi orari** (Costi → Costi orari): costo orario di ogni dipendente, mezzo e attrezzatura per mese e anno (`str_costi_orari`); griglia per anno con i 12 mesi, «→» per copiare un valore nei mesi successivi; di base si vedono quelli usati nei documenti prestazione dell'anno o già con costi, oppure tutti gli attivi.
- **Costi e contabilità dei cantieri** (Costi → Costi e contabilità dei cantieri), la vista del capo cantiere: a sinistra i cantieri (ricerca per codice, descrizione, ODL o rapportino del cliente; filtro "solo cantieri con costi registrati"); al centro i giorni con costi, con ore, costi e ricavi del giorno (e «Tutto il cantiere»); a destra il dettaglio: manodopera persona per persona, mezzi, attrezzature (ore × costo orario del mese), materiali e noleggi (dal costo unitario dei documenti), con totali e subtotali di ore e importi, costi mancanti evidenziati e link ai documenti prestazione.
- **Contabilità** sulle voci di elenco prezzi del listino del cantiere (`str_contabilita`, per giorno): il capo cantiere sceglie voce e quantità; prezzo e ribasso si copiano dal listino al salvataggio; importo netto e totale ricavi. Pulsante «Proponi con AI» predisposto per la fase 4.
- **Analisi costi / ricavi** del giorno e del cantiere: ricavi, costi per categoria, margine e % di margine.
- Nuove funzioni di permesso `str_costi` e `str_tariffe` (titolare in modifica; capo cantiere modifica i costi e la contabilità e vede i costi orari; acquisti in lettura).
- Pubblicata il 01/12/2026 dopo il backup `db_20261130_233827_schema53.sql.gz`.

### v88 — Strade: documenti prestazione con meteo, mezzi e attrezzature (schema 53)
- **Mezzi e attrezzature** (Anagrafiche → Mezzi e attrezzature): codice, descrizione, targa o matricola, tipo, attivo (`str_mezzi`, `str_attrezzature`).
- **Documenti prestazione** (Anagrafiche → Esecuzione → Documenti prestazione, e dalla scheda del cantiere con "+ Nuovo documento prestazione"): uno o più per giorno e cantiere, mai su più giorni; numero P anno/progressivo. Righe (`str_prest_righe`): personale (dipendente e ore), mezzi e attrezzature (ore), materiali (scarico da magazzino o da mezzo, da ordine o DDT del fornitore, con articolo di magazzino o descrizione, quantità, U.M., costo unitario, fornitore e riferimento del documento) e noleggi; totali di ore e importi per sezione; foto e documenti allegati; "Copia su un altro giorno".
- **Meteo del giorno** da **Open-Meteo** con latitudine e longitudine del cantiere (archivio storico per le date oltre 60 giorni fa, analisi/previsioni per le recenti e fino a 15 giorni avanti): condizioni, temperatura minima e massima, pioggia, vento, grafico orario, link alla pagina del giorno; si scarica al salvataggio (o con "aggiorna") e si conserva tra i documenti una **scheda meteo SVG** come istantanea. Verificato il collegamento dal server di produzione.
- Nuova funzione di permesso `str_prestazioni` (titolare, capo cantiere e magazzino in modifica; acquisti in lettura).
- Pubblicata il 01/12/2026 dopo il backup `db_20261130_233111_schema52.sql.gz`.

### v87 — Strade: riferimenti tra livelli, cantieri dal gestionale, elenco prezzi e listini (schema 52)
- **Riferimenti**: l'attuativo richiama l'accordo quadro (`str_attuativi.aq_id`) e l'ODL richiama l'attuativo (`str_odl.att_id`); negli elenchi si vede il livello richiamato.
- **Cantiere**: scegliendo l'ODL si compilano da soli attuativo e accordo quadro; gli elenchi si filtrano a cascata; accanto a ogni campo il **codice del cliente** (es. numero ODL del cliente); se gli elementi sono troppi si cerca per codice. Nell'elenco cantieri i tre livelli con i codici del cliente, ricerca anche per ODL o rapportino del cliente; si mostrano al massimo 500 righe (filtri e ricerca per le altre).
- **"+ Crea cantiere"** dall'accordo quadro, dall'attuativo e dall'ODL (anche dalla riga dell'elenco): il nuovo cantiere ha già committente e livelli, e il codice proposto come nel gestionale (codice dell'ODL + progressivo).
- **Importazione dal gestionale** (`lib/strade.php`, pulsante "Importa dal gestionale" in Cantieri; `strumenti/importa_strade.py` per l'importazione da qui): committenti (per codice del gestionale o ragione sociale identica; non si uniscono per partita IVA perché nel gestionale clienti diversi la condividono), accordi quadro / attuativi / ODL con codici di 12 cifre del gestionale, ODL del cliente, cantieri dal livello 4 (rapportino) con il numero di rapportino del cliente. Ripetibile, non cancella nulla. Importato `elencocantieri.xlsx`: 19.773 righe → 30 committenti nuovi (1 cliente esistente abilitato alla divisione Strade), 138 accordi quadro, 201 attuativi, 7.245 ODL, 12.202 cantieri.
- **Elenco prezzi e listini** (nuova pagina in Strade): voci di elenco prezzi distinte dagli articoli di magazzino (`str_voci`), listini con **% di ribasso** e prezzo netto (`str_listini`, `str_listino_righe`), importazione dei prezzi da Excel (codice, descrizione, U.M., prezzo), collegamento ad accordi quadro / attuativi / ODL (`listino_id`); il cantiere usa il listino dell'ODL, altrimenti dell'attuativo, altrimenti dell'accordo quadro. Importato l'EPU PI0394-02-PE-DTA-001 (131 prezzi, listino `EPU-L9-ATT2`) collegato all'accordo quadro 063 "Gara europea Lotto 9 DT3", ribasso da impostare.
- Pubblicata il 01/12/2026 dopo il backup `db_20261130_232029_schema51.sql.gz`.

### v86 — Tolto il SAL dal cantiere stradale; le mail possono diventare segnalazioni (schema 51)
- **Strade**: tolto il campo SAL dal cantiere (colonna `str_cantieri.sal` eliminata, insieme alla colonna in elenco, al filtro e all'Excel).
- **Posta in arrivo (Facility)**: per ogni mail si sceglie **cosa creare**: una *Richiesta extra* (da controllare, come prima) o una *Segnalazione*, e l'azienda. La segnalazione nasce aperta, con canale Email, segnalato da = mittente, cliente, cantiere e destinazione riconosciuti dalla mail, e con la mail .eml e gli allegati tra i suoi documenti; il riconoscimento è nelle note interne. Serve il permesso di modifica sulle segnalazioni. In `posta_arrivo` le nuove colonne `creata_come` e `segnalazione_id`.
- Pubblicata il 30/11/2026 dopo il backup `db_20261130_222739_schema50.sql.gz`.

### v85 — Strade: accordi quadro, attuativi e ODL separati, campo SAL (schema 50)
- **Tolto l'albero** accordo quadro → attuativo → ODL. Ora ci sono **tre tabelle separate** (`str_accordi_quadro`, `str_attuativi`, `str_odl`), con gli stessi campi di prima: codice, codice del committente, descrizione, CIG, CUP, importo, stipula, inizio, scadenza, stato e note. La tabella `str_contratti` non esiste più.
- **Cantiere**: tre campi indipendenti (`aq_id`, `att_id`, `odl_id`), ognuno da scegliere tra quelli del committente del cantiere, più il nuovo campo **SAL** (`sal`, da SAL1 a SAL20). In elenco ci sono le colonne "AQ · Attuativo · ODL" e "SAL" e i filtri per elemento e per SAL. Anche l'Excel dei cantieri ha la colonna SAL.
- La pagina "Accordi quadro, attuativi e ODL" ha tre schede (Accordo quadro / Attuativo / ODL), con elenchi per committente, cantieri collegati e residuo. Il committente continua a indicare quali dei tre usa.
- Documenti: gli allegati e i collegamenti dell'archivio usano i tipi `str_aq`, `str_att`, `str_odl` al posto di `str_nodo` / `str_contratto`. Controlli di integrità e storico sono aggiornati.
- **Migrazione**: i dati di prova sono stati trasferiti mantenendo gli stessi id, e i cantieri sono stati collegati ai tre livelli risalendo il vecchio albero. La divisione Facility non è stata toccata.
- Pubblicata il 30/11/2026 dopo il backup `db_20261130_221310_schema49.sql.gz`.

### v84 — Posta in arrivo ridotta
- Nella pagina Richieste extra la posta in arrivo è ridotta a una riga ("✉ Posta in arrivo · n mail da smistare") e si apre con **Espandi** (o con il pulsante "Posta in arrivo" in alto); "Riduci" la richiude. Se non ci sono mail da smistare la riga non compare. Tolto lo spazio vuoto tra la posta in arrivo e l'elenco delle richieste.

### v83 — Casella email unica con posta in arrivo da smistare (schema 49)
- **Causa del mancato funzionamento della v82**: in entrambe le aziende l'indirizzo della casella era vuoto (il campo mostrava solo l'esempio "ticket@igsafm.it"), quindi il programma non si collegava mai e non registrava l'esito.
- **Casella unica fuori dalle aziende**: la configurazione è una sola (impostazione `posta_in`, migrata da `posta_in_1/2`) ed è in **Amministrazione → Richieste da email** (solo amministratore generale), con lo stato ben visibile (manca indirizzo, manca password, ultimo controllo ed esito). L'esito viene sempre salvato; non si può attivare la casella senza indirizzo e password.
- **Posta in arrivo** (nuova tabella `posta_arrivo`): le mail scaricate non diventano più subito richieste ma finiscono in un elenco comune a tutte le aziende, nella pagina Richieste extra (pulsante "Posta in arrivo (n)"). Per ogni mail il programma riconosce cliente e cantiere **in ogni azienda con la divisione Facility** e **suggerisce l'azienda** (★) in base alla forza del riconoscimento (mittente esatto, dominio, cantiere citato). Si sceglie l'azienda e "Crea richiesta": nasce la richiesta **da controllare** in quell'azienda (divisione Facility) con la mail .eml e gli allegati; l'AI facoltativa lavora solo sull'azienda scelta. "Scarta" toglie le mail che non sono richieste (ripristinabili). Per smistare in un'azienda serve l'accesso in modifica alla sua divisione Facility.
- Diagnosi in `aggiorna.php` estesa alla posta in arrivo.
- Pubblicata il 30/11/2026 dopo il backup `db_20261130_214049_schema48.sql.gz`.

### v82 — Azzera dati per divisione, richieste extra da email (schema 48)
- **Azzera dati di prova per divisione**: agisce solo sull'azienda e sulla divisione su cui si lavora (prima cancellava in tutte le aziende). Gruppi calcolati dal server (`azzera_gruppi()`): Facility = Rilevazione ore, Richieste extra, Segnalazioni, Richieste d'acquisto, Archivio documenti; Strade = Richieste d'acquisto, Archivio documenti. Conteggi per gruppo, copia di sicurezza JSON + file, cancellazione per id, pulizia dei collegamenti rimasti. Voce anche nel menu Strade (solo amministratore).
- **Richieste extra da email** (`lib/posta.php`): la casella dedicata dell'azienda (es. ticket@igsafm.it) è letta in POP3 su SSL senza estensioni PHP particolari, quando si apre la pagina delle richieste (al massimo ogni 5 minuti) o con "Controlla la posta adesso". Ogni mail diventa una richiesta **da controllare** con la mail allegata (.eml, sottocategoria "Email ricevuta") e i suoi allegati (esclusi loghi e firme). Riconoscimento a regole: mittente originale anche da inoltro di Outlook (nel testo o come allegato), cliente da email/PEC/contatti o dominio, cantiere da nomi, destinazioni e codici project citati, oggetto e descrizione puliti; se il cliente non si riconosce si usa un cliente segnaposto "DA ASSEGNARE" e la richiesta non si conferma finché non si sceglie il cliente. AI facoltativa (API Anthropic, chiave cifrata nelle impostazioni): sceglie cliente e cantiere tra quelli in anagrafica e riassume. Configurazione in Impostazioni → Tabelle e parametri → Richieste extra da email; nella richiesta il riquadro "da controllare" con il riconoscimento e il pulsante Conferma.
- Pubblicata il 30/11/2026 dopo il backup `db_20261130_191036_schema47.sql.gz`.

### v81 — Storico modifiche, cliente di fatturazione dal cantiere, categorie documenti uniche (schema 47)
- **Storico delle modifiche alle anagrafiche** (`lib/storico.php`, tabella `storico_modifiche`): per clienti, fornitori, dipendenti, destinazioni, cantieri, contratti, utenti, articoli, cantieri Strade, piano dei conti, servizi, frequenze e giustificativi registra chi, quando, operazione (creato/modificato/eliminato) e per ogni campo il valore prima e dopo. Funziona senza toccare le singole azioni: `storico_apri()` legge il record prima, `json_out()` chiama `storico_chiudi()` dopo il salvataggio riuscito. Password e testi lunghi del contratto: solo "cambiato". Pulsante **Storico** nelle schede; pagina Amministrazione → **Storico modifiche** con ricerca.
- **Cliente di fatturazione pilotato dal cantiere**: nelle richieste extra con cantiere è quello del cantiere (non modificabile lì); nel contratto è quello dei suoi cantieri (`contratto_cliente_fatt()`, allineato a ogni salvataggio) e un contratto non può avere cantieri con clienti di fatturazione diversi. Le rate usano il cliente di fatturazione del cantiere. Nuovi controlli in Controllo integrità (in produzione: nessun caso).
- **Categorie dei documenti in un'unica sezione** (Impostazioni → Categorie dei documenti, o Documenti → Categorie): categorie e sottocategorie dell'archivio più due gruppi, *Documenti dei clienti* (tipi con "dati contratto") e *Allegati delle richieste extra* (tipi con "in fatturazione"). Migrazione: `tipi_allegato` → sottocategorie di `doc_categorie` (colonne `ambito`, `in_fatturazione`, `campi_contratto`, `tipo_vecchio_id`); `allegati.tipo_allegato_id` e `documenti_cliente.tipo_allegato_id` puntano alle nuove voci con nuovi vincoli. Nell'archivio documenti dei clienti e allegati delle richieste stanno nella loro sottocategoria.
- Pubblicata il 30/11/2026 dopo il backup `db_20261130_184249_schema46.sql.gz`.

### v80 — Integrità dei dati
- Nuovo `lib/integrita.php`. `USI_RECORD` elenca, per ogni tabella, dove può essere usato un record; `verifica_eliminabile()` blocca la cancellazione e dice dove è usato (es. "usato in 14 cantieri, 2 contratti, 3 rate fatturate"). Applicato a clienti, cantieri, dipendenti, destinazioni, contratti, listini, utenti, fornitori, articoli, servizi, frequenze, piano dei conti, tipi di allegato, richieste extra, segnalazioni, preventivi, elementi e cantieri Strade. Prima alcune cancellazioni passavano e il database cancellava a cascata o scollegava dati storici (es. rapportini del cantiere).
- Controlli al salvataggio: partita IVA e codice fiscale con carattere di controllo, codice SDI, IBAN, email/PEC; partita IVA, codice fiscale e ragione sociale non ripetuti nella stessa azienda (clienti e fornitori); nome del cantiere univoco nell'azienda; email dell'utente univoca. I valori già salvati e non modificati non vengono ricontrollati.
- Messaggi chiari per gli errori del database (valore duplicato, record usato, riferimento mancante).
- Amministrazione → **Controllo integrità** (admin generale): doppioni, collegamenti rotti, dati non validi, date incoerenti in tutte le aziende. Stesso controllo, solo conteggi, dall'azione `integrita` di `aggiorna.php`. In produzione al 30/11/2026: nessun problema.
- Nessun cambio dello schema (resta 46).

### Documentazione del database
- Nuovo `docs/DATABASE.md`: le 78 tabelle dello schema 46 divise per area, con colonne, chiavi, vincoli, relazioni logiche e diagrammi; generato da `strumenti/doc_database.py` dalla struttura letta in produzione (azione `struttura` di `aggiorna.php`, solo struttura senza dati).

### v79 — Dipendente aggiunto su una riga di budget (schema 46)
- Nella rilevazione, se il cantiere ha budget separati, aggiungendo un dipendente nel mese si sceglie la **riga di budget** su cui conta (`righe_mese.budget_id`), oppure *Altre righe*. Il dipendente compare in quel gruppo e entra nel suo A − P; la scelta si può cambiare modificando la riga.
- Pubblicata il 30/11/2026 dopo il backup `db_20261130_173352_schema45.sql.gz`.

### v78 — Budget ore "insieme" o separati (schema 45)
- Ogni budget ore ha l'impostazione *In rilevazione*: **Separato** (riga propria, con i suoi dipendenti) oppure **Insieme a** un altro budget dello stesso cantiere (`budget_ore.insieme_a`).
- In rilevazione i budget insieme sono una sola riga col totale e lo scostamento A−P sul totale; il dettaglio dei singoli budget si apre con ▸ (chiuso di default). Se tutti i budget del cantiere sono insieme, il dettaglio si apre dalla riga *Budget previsto*.
- La copertura nel budget e i budget sommati dai dipendenti seguono lo stesso raggruppamento.
- `aggiorna.php`: nuova azione `backup_db` (copia completa del database compressa in `allegati/backup_db`, ultime 30), eseguita prima di ogni cambio di schema; verificata con un ripristino di prova (tabelle identiche).
- Pubblicata il 30/11/2026 tramite aggiornamento remoto, dopo il backup `db_20261130_172010_schema44.sql.gz`.

### v77 — Aggiornamento remoto
- Nuovo `aggiorna.php`: pubblica i file del programma via HTTPS con una chiave segreta (azioni `stato`, `leggi`, `scrivi`, `backup`, `ripristina`). Copia di sicurezza dei file sostituiti in `allegati/backup_aggiornamenti/<data_ora>/`, controllo sha1, blocco dopo 10 chiavi errate in un'ora, registro delle operazioni.
- Percorsi consentiti solo per i file del programma; mai `config.php`, `.htaccess`, `installato.lock`, allegati.
- Amministrazione → Aziende e divisioni: riquadro per generare/disattivare la chiave (solo admin generale).

### v76 — Excel ore e canoni, resa oraria, gestore
- Excel dei contratti (fogli Canoni, Budget, Assunzioni, Note) con totali a formula; dal contratto, dalla pagina dei budget e dall'elenco (selezionati).
- Resa oraria = canone mensile ÷ ore budget medie del mese (ore del mese teorico di 28 gg × 365,25/12/28), nel PDF con canone e nell'Excel; nel totale solo i canoni con importo.
- Nei report il ruolo **gestore** non vede mai i dati economici (anche se ha il permesso sugli importi).

### v75 — Report con e senza canone
- Report PDF in due versioni: *ore* (budget e assunzioni) e *ore + canone* (canone mensile, frequenza, valori del contratto, cliente di fatturazione, maggiorazione).
- Pulsanti report/invio anche nella pagina dei canoni-budget-dipendenti del contratto; scelta della versione nell'invio email.

### v74 — Maggiorazione delle rate non piene (schema 44)
- Quota parte + percentuale per costi non frazionabili, mai oltre il canone mensile.
- Parametro per azienda (Impostazioni → Tabelle e parametri, base 15%), riproposto e modificabile su ogni contratto (`contratti.magg_parziale`).

### v73 — Contratti uniti, fatturazione per contratto, rate in quota parte (schema 43)
- `contratti.cliente_fatt_id`: cliente di fatturazione del contratto (prevale su quello del cantiere) usato da rate e analitica; una fattura non può contenere rate di clienti di fatturazione diversi.
- Strumento **Unisci contratti** (stesso cliente e stesso cliente di fatturazione) e spostamento di un canone su un altro contratto.
- Migrazione: uniti i contratti automatici di Alimenta; quelli di Sogegros raggruppati per cliente di fatturazione.
- Canone sempre mensile: nei mesi parziali quota = canone ÷ ore di budget del mese × ore di budget dei giorni coperti (mese teorico P e regola festivi del cantiere; senza budget, sui giorni di calendario). Calcolo visibile in rate, anteprima, Excel e salvato con la rata (`rate_fatturazione.calcolo`). Anche l'analitica usa la quota parte.

### v72 — Report senza dati economici
### v71 — Budget Mat/Att sotto il menu Operativo
### v70 — Contratti come testata di canoni, budget e assunzioni (schema 41–42)
- Anagrafica cantieri separata dalla parte contrattuale; menu Commerciale rinominato Operativo (con gli extra).
- Canoni, budget ore e assunzioni sotto un contratto numerato; un contratto può avere più cantieri; contratto automatico per ogni cantiere esistente.
- Report PDF sintetico del contratto (e di più contratti) e invio per email con allegato.
- Tolto il limite giornaliero di ore sul budget; conto di ricavo analitica obbligatorio sul canone.
- Gestione documentale in tutte le aziende e divisioni.

### v69 — Budget sommati (schema 40)
- Un dipendente può essere collegato a più budget ore insieme (ore sommate), con sottogruppi nel modulo di rilevazione.

### v68 — Aree in Amministrazione (schema 39)
- Aree definite per azienda e divisione nel pannello amministrativo.

### v64–v67 — Divisioni, Strade e autostrade, acquisti (schema 36–38)
- Aziende → divisioni con ruoli, permessi e flussi autorizzativi propri.
- Divisione Strade e autostrade: committenti, accordi quadro/attuativi/ODL, cantieri.
- Acquisti: fornitori, articoli, richieste d'acquisto con offerte, eventi, chat e notifiche.

## Storia dello schema del database

Ogni numero di schema corrisponde a una migrazione automatica in `lib/core.php` (`if ($v < NN)`).

| Schema | Cosa introduce |
|---|---|
| 2 | attività extra (sostituita in v3, serve solo per la conversione) |
| 3 | tabelle di supporto |
| 26 | mese e anno di competenza dell'importo (colonne "Mese" e "Anno" dell'export di Project) |
| 27 | cantieri "generali" (raccolgono i costi comuni dei centri di costo di livello superiore di Project) |
| 28 | un cantiere può essere collegato a più centri di costo di Project (elenco separato da virgole) |
| 29 | preventivi (offerte tecnico-economiche) con revisioni, stati e allegati |
| 30 | versioni del modello del preventivo, ognuna valida da una data (decorrenza) |
| 31 | progressivo unico per tutte le aziende (i preventivi si possono spostare tra aziende): numero/revisione unici nell'anno, se i dati lo permettono |
| 32 | segnalazioni (reclami, non conformità, guasti...) con stati, tipi, allegati e ore collegate tramite rapportino |
| 33 | contratti (con modello a versioni, allegati scritti e file, stati) e collegamento ai preventivi accettati |
| 34 | un preventivo accettato si evade con un contratto oppure con una richiesta extra |
| 35 | gestione documentale (categorie a due livelli, date e scadenze, collegamenti a più oggetti) |
| 36 | aziende -> divisioni (Facility Management, Strade e autostrade); ruoli, permessi e accessi per azienda e divisione; flussi autorizzativi |
| 37 | divisione Strade e autostrade: committenti (clienti dell'azienda con le divisioni in cui si usano), fornitori, contatti, accordi quadro / attuativi / ODL, cantieri stradali |
| 38 | acquisti: tipologie dei fornitori, articoli con codici fornitore / schede / DPI, richieste d'acquisto (RdA) con offerte, eventi, chat e notifiche |
| 39 | aree (gruppi di visibilità) di ogni azienda e divisione, gestite in Amministrazione |
| 40 | un previsto (assunzione) può essere sommato ad altri budget ore oltre al suo (gruppi di budget sommati) |
| 41 | canoni (con budget e assunzioni) sotto la testata di un contratto |
| 42 | gestione documentale in ogni divisione (archivio e categorie della divisione) |
| 43 | cliente di fatturazione sul contratto; rate con calcolo della quota parte (mesi parziali) e contratto |
| 44 | maggiorazione % sulle rate non piene (costi non frazionabili): parametro dell'azienda, riproposto e modificabile sul contratto |
| 49 | posta in arrivo (`posta_arrivo`) della casella unica delle richieste da email, smistata nell'azienda scelta |
| 50 | Strade: tre tabelle separate per accordi quadro, attuativi e ODL; sul cantiere tre campi di collegamento e il SAL (SAL1…SAL20) |
| 51 | tolto il SAL dal cantiere stradale; posta in arrivo: creata_come (richiesta o segnalazione) e segnalazione_id |
| 52 | Strade: aq_id sull'attuativo, att_id sull'ODL, voci di elenco prezzi, listini con ribasso e righe, listino_id su AQ / attuativi / ODL |
| 53 | Strade: mezzi, attrezzature, documenti prestazione con righe e meteo |
| 54 | Strade: costi orari per mese (dipendenti, mezzi, attrezzature) e contabilità del cantiere sulle voci di elenco prezzi |
| 55 | Strade: personale (anagrafica, aree, documenti con tipi configurabili, CCNL, alloggi, tabelle), abilitazioni di mezzi e attrezzature, operatore e avvisi nelle prestazioni, BAW su AQ/attuativi |
| 56 | Strade: tipi di documento del personale come sottocategorie della gestione documentale; oggetto «Dipendente» nei collegamenti dell'archivio |
| 57 | Personale Strade: indirizzo di residenza (indirizzo, cap, comune, provincia) |

## Tutte le versioni

| Versione | Data | Schema DB | File modificati |
|---|---|---|---|
| v96 | 01/12/2026 15:10 | 57 | api.php, assets/app.js, index.html, lib/core.php, lib/personale.php |
| v97 | 01/12/2026 | 57 | assets/app.js, index.html |
| v98 | 01/12/2026 | 57 | aggiorna.php, api.php, assets/app.js, index.html, lib/backup_db.php |
| v99 | 01/12/2026 | 58 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/personale.php |
| v100 | 01/12/2026 | 59 | api.php, assets/app.js, assets/app.css, index.html, lib/core.php, lib/eventi.php, lib/cron.php |
| v101 | 01/12/2026 | 60 | api.php, assets/app.js, index.html, lib/core.php, lib/eventi.php, lib/hr.php, lib/modelli/(hr_modelli.json, lettera_hr.docx, PDF moduli) |
| v102 | 01/12/2026 | 61 | api.php, assets/app.js, assets/app.css, index.html, lib/core.php, lib/strade.php, lib/presenze.php |
| v103 | 01/12/2026 | 61 | api.php, assets/app.js, index.html, lib/core.php, lib/cron.php, lib/record.php |
| v104 | 01/12/2026 | 62 | aggiorna.php, api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/hr.php, lib/integrita.php, lib/pdf.php, lib/presenze.php, lib/squadre.php |
| v105 | 01/12/2026 | 63 | api.php, lib/core.php, lib/presenze.php |
| v106 | 01/12/2026 | 64 | api.php, assets/app.js, index.html, lib/core.php, lib/squadre.php |
| v107 | 01/12/2026 | 64 | lib/presenze.php |
| v108 | 01/12/2026 | 64 | assets/app.js, assets/app.css, index.html |
| v109 | 01/12/2026 | 65 | api.php, assets/app.js, index.html, lib/core.php, lib/squadre.php |
| v110 | 01/12/2026 | 66 | api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/motore_doc.php, lib/squadre.php |
| v111 | 01/12/2026 | 67 | api.php, assets/app.js, index.html, lib/core.php, lib/motore_doc.php |
| v112 | 01/12/2026 | 68 | api.php, assets/app.js, index.html, lib/core.php, lib/motore_doc.php |
| v113 | 01/12/2026 | 68 | assets/app.js, index.html |
| v114 | 01/12/2026 | 69 | aggiorna.php, api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/hr.php, lib/integrita.php, lib/segnaletica.php, lib/squadre.php |
| v115 | 01/12/2026 | 69 | api.php, assets/app.js, lib/segnaletica.php |
| v116 | 01/12/2026 | 70 | api.php, assets/app.js, lib/core.php, lib/strade.php |
| v117 | 02/12/2026 | 70 | api.php, assets/app.js |
| v118 | 02/12/2026 | 71 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/posta.php, lib/riorganizza.php, lib/strade.php |
| v119 | 02/12/2026 | 72 | aggiorna.php, api.php, lib/core.php, lib/integrita.php, lib/motore_doc.php, lib/presenze.php, lib/record.php, lib/riorganizza.php, lib/squadre.php, lib/strade.php |
| v120 | 02/12/2026 | 73 | aggiorna.php, api.php, lib/core.php, lib/eventi.php, lib/hr.php, lib/integrita.php, lib/motore_doc.php, lib/personale.php, lib/record.php, lib/riorganizza.php, lib/squadre.php, lib/strade.php |
| v121 | 02/12/2026 | 74 | api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/motore_doc.php, lib/posta.php, lib/presenze.php, lib/riorganizza.php, lib/segnaletica.php, lib/squadre.php, lib/storico.php, lib/strade.php |
| v122 | 02/12/2026 | 75 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/motore_doc.php, lib/riorganizza.php, lib/squadre.php |
| v123 | 02/12/2026 | 76 | api.php, lib/core.php, lib/integrita.php, lib/posta.php, lib/riorganizza.php, lib/segnaletica.php |
| v124 | 02/12/2026 | 77 | api.php, lib/core.php, lib/eventi.php, lib/integrita.php, lib/personale.php, lib/riorganizza.php |
| v125 | 02/12/2026 | 78 | aggiorna.php, api.php, lib/core.php, lib/integrita.php, lib/riorganizza.php |
| v126 | 02/12/2026 | 79 | api.php, lib/core.php, lib/integrita.php, lib/motore_doc.php, lib/posta.php, lib/riorganizza.php |
| v127 | 02/12/2026 | 80 | api.php, lib/core.php, lib/integrita.php, lib/posta.php, lib/riorganizza.php |
| v128 | 02/12/2026 | 81 | api.php, lib/core.php, lib/integrita.php, lib/motore_doc.php, lib/posta.php, lib/riorganizza.php, lib/storico.php |
| v129 | 02/12/2026 | 81 | api.php, lib/posta.php |
| v130 | 02/12/2026 | 82 | api.php, lib/core.php, lib/integrita.php, lib/motore_doc.php, lib/presenze.php, lib/riorganizza.php, lib/squadre.php, lib/strade.php |
| v131 | 02/12/2026 | 83 | api.php, lib/core.php, lib/integrita.php, lib/riorganizza.php, lib/strade.php |
| v132 | 02/12/2026 | 84 | api.php, lib/core.php, lib/integrita.php, lib/riorganizza.php |
| v133 | 02/12/2026 | 85 | api.php, lib/core.php, lib/integrita.php, lib/motore_doc.php, lib/riorganizza.php, lib/strade.php |
| v134 | 02/12/2026 | 85 | aggiorna.php, lib/integrita.php, lib/riorganizza.php |
| v135 | 02/12/2026 | 86 | aggiorna.php, api.php, assets/app.js, index.html, lib/age.php, lib/core.php, lib/presenze.php, lib/riorganizza.php, lib/segnaletica.php |
| v136 | 02/12/2026 | 87 | aggiorna.php, api.php, assets/app.js, index.html, lib/age.php, lib/core.php, lib/riorganizza.php, lib/squadre.php |
| v137 | 02/12/2026 | 88 | api.php, assets/app.js, index.html, lib/age.php, lib/core.php, lib/riorganizza.php, lib/squadre.php |
| v138 | 02/12/2026 | 89 | aggiorna.php, api.php, assets/app.css, assets/app.js, assets/segnale_favorire_rientro.png, assets/segnale_lavori_in_corso.png, index.html, lib/age.php, lib/core.php, lib/riorganizza.php, lib/segnaletica.php, lib/squadre.php |
| v139 | 02/12/2026 | 90 | api.php, assets/app.css, assets/app.js, index.html, lib/age.php, lib/core.php, lib/riorganizza.php, lib/segnaletica.php, lib/squadre.php |
| v140 | 02/12/2026 | 91 | api.php, assets/app.js, index.html, lib/core.php, lib/riorganizza.php, lib/segnaletica.php |
| v141 | 02/12/2026 | 92 | api.php, assets/app.js, index.html, lib/core.php, lib/riorganizza.php |
| v142 | 02/12/2026 | 93 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/record.php, lib/riorganizza.php, lib/squadre.php |
| v143 | 02/12/2026 | 93 | assets/app.js, index.html |
| v144 | 02/12/2026 | 93 | assets/app.js, index.html |
| v145 | 02/12/2026 | 94 | api.php, assets/app.js, index.html, lib/contabilita.php, lib/core.php, lib/motore_doc.php, lib/riorganizza.php, lib/strade.php |
| v146 | 02/12/2026 | 95 | api.php, assets/app.js, index.html, lib/core.php, lib/cron.php, lib/personale.php, lib/riorganizza.php, lib/squadre.php |
| v147 | 02/12/2026 | 95 | api.php, assets/app.js, index.html, lib/personale.php |
| v148 | 02/12/2026 | 96 | api.php, assets/app.js, index.html, lib/core.php, lib/riorganizza.php, lib/squadre.php |
| v149 | 02/12/2026 | 97 | api.php, assets/app.js, index.html, lib/core.php, lib/riorganizza.php |
| v150 | 03/12/2026 | 98 | aggiorna.php, api.php, lib/core.php, lib/personale.php, lib/riorganizza.php |
| v151 | 03/12/2026 | 98 | assets/app.css, assets/app.js, index.html |
| v152 | 03/12/2026 | 98 | api.php, assets/app.js, index.html, lib/core.php, lib/personale.php |
| v153 | 03/12/2026 | 98 | index.html |
| v154 | 03/12/2026 | 99 | aggiorna.php, api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/mezzidoc.php, lib/riorganizza.php |
| v155 | 03/12/2026 | 99 | assets/app.css, assets/app.js, index.html |
| v156 | 03/12/2026 | 100 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/riorganizza.php |
| v157 | 03/12/2026 | 100 | api.php, assets/app.js, index.html, lib/squadre.php |
| v158 | 03/12/2026 | 101 | api.php, assets/app.js, index.html, lib/core.php, lib/prjsync.php, lib/riorganizza.php, lib/modelli/prj_* |
| v159 | 03/12/2026 | 102 | api.php, assets/app.js, index.html, lib/core.php, lib/prjsync.php, lib/riorganizza.php, lib/modelli/prj_* |
| v160 | 03/12/2026 | 102 | api.php, assets/app.js, index.html, lib/prjsync.php, lib/modelli/prj_agente.py |
| v161 | 03/12/2026 | 103 | api.php, assets/app.js, index.html, lib/core.php, lib/cron.php, lib/prjsync.php, lib/riorganizza.php, lib/modelli/prj_agente.py |
| v162 | 03/12/2026 | 103 | api.php, assets/app.js, index.html, lib/core.php |
| v163 | 03/12/2026 | 103 | aggiorna.php, assets/app.js, index.html, lib/prjsync.php |
| v164 | 03/12/2026 | 103 | assets/app.js, index.html, lib/prjsync.php, lib/modelli/prj_agente.py, lib/modelli/prj_installa.ps1 |
| v165 | 03/12/2026 | 104 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/prjimporta.php, lib/riorganizza.php |
| v166 | 03/12/2026 | 104 | api.php, assets/app.js, index.html |
| v168 | 03/12/2026 | 106 | api.php, assets/app.js, index.html, lib/core.php, lib/prjimporta.php, lib/riorganizza.php |
| v169 | 03/12/2026 | 107 | api.php, assets/app.js, index.html, lib/core.php, lib/prjimporta.php, lib/riorganizza.php |
| v170 | 03/12/2026 | 108 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/prjimporta.php, lib/riorganizza.php |
| v171 | 03/12/2026 | 109 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/gasolio.php, lib/riorganizza.php |
| v172 | 04/12/2026 | 110 | api.php, assets/app.js, index.html, lib/core.php, lib/riorganizza.php, lib/segnaletica.php |
| v173 | 04/12/2026 | 110 | assets/app.js, index.html |
| v174 | 04/12/2026 | 110 | api.php, assets/app.js, index.html, lib/strade.php |
| v175 | 04/12/2026 | 111 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/riorganizza.php, lib/squadre.php, lib/squadretipo.php |
| v176 | 04/12/2026 | 112 | aggiorna.php, api.php, app/*, assets/app.js, index.html, lib/app.php, lib/core.php, lib/presenze.php, lib/riorganizza.php |
| v177 | 04/12/2026 | 112 | assets/app.js, index.html, lib/core.php |
| v178 | 05/12/2026 | 113 | aggiorna.php, api.php, app/*, assets/app.js, index.html, lib/app.php, lib/core.php, lib/riorganizza.php |
| v179 | 05/12/2026 | 114 | aggiorna.php, api.php, app/*, app/lingue/*, assets/app.js, index.html, lib/app.php, lib/core.php, lib/riorganizza.php |
| v180 | 05/12/2026 | 114 | app/*, app/lingue/*, lib/app.php, lib/segnaletica.php |
| v190 | 05/12/2026 | 120 | api.php, assets/app.js, index.html, lib/core.php, lib/posta.php |
| v191 | 05/12/2026 | 121 | aggiorna.php, api.php, assets/app.js, assets/xlsx, pdf-lib, leaflet, index.html, lib/core.php, lib/integrita.php, lib/presenze.php, lib/riorganizza.php, lib/vincoli.php |
| v192 | 05/12/2026 | 121 | aggiorna.php, api.php, app/ (1.8.0), index.html, lib/app.php, lib/backup_cifra.php, lib/backup_db.php, lib/core.php |
| v193 | 05/12/2026 | 122 | api.php, assets/app.js, index.html, lib/app.php, lib/core.php, lib/funzdiv.php, lib/riorganizza.php, lib/vincoli.php |
| v194 | 05/12/2026 | 122 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/funzdiv.php |
| v195 | 06/12/2026 | 123 | api.php, index.html, lib/app.php, lib/core.php, lib/riorganizza.php, lib/squadretipo.php, lib/vincoli.php |
| v196 | 06/12/2026 | 123 | api.php, assets/app.js, index.html, lib/core.php |
| v197 | 06/12/2026 | 124 | api.php, assets/app.js, index.html, lib/core.php, lib/funzdiv.php, lib/integrita.php, lib/listini.php, lib/prjimporta.php, lib/riorganizza.php, lib/stocont.php, lib/strade.php, lib/vincoli.php |
| v198 | 06/12/2026 | 125 | api.php, app/ (1.9.0), assets/app.js, index.html, lib/app.php, lib/core.php, lib/funzdiv.php, lib/organigramma.php, lib/riorganizza.php, lib/vincoli.php |
| v199 | 06/12/2026 | 125 | api.php, index.html, lib/core.php |
| v200 | 06/12/2026 | 126 | api.php, assets/app.js, index.html, lib/core.php, lib/dbstudio.php, lib/riorganizza.php |
| v201 | 06/12/2026 | 126 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/docaz.php, lib/modelli/rilasci.json |
| v202 | 06/12/2026 | 127 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/docaz.php, lib/docaz_proc.php, lib/docaz_priv.php, lib/riorganizza.php, lib/vincoli.php |
| v203 | 06/12/2026 | 127 | index.html, lib/core.php, lib/docaz.php, lib/docaz_io.php, lib/docaz_proc.php |
| v204 | 06/12/2026 | 127 | assets/app.css, assets/app.js, index.html, lib/core.php |
| v205 | 06/12/2026 | 128 | api.php, app/app.js, app/lingue/*.json, assets/app.js, index.html, lib/app.php, lib/core.php, lib/cron.php, lib/formazione.php, lib/modelli/formazione_*.json, lib/riorganizza.php, lib/vincoli.php |
| v206 | 06/12/2026 | 128 | aggiorna.php, api.php, app/app.js, assets/app.js, index.html, lib/core.php, lib/formazione.php, lib/modelli/formazione_*.json, lib/modelli/formazione_doc_*.json, lib/modelli/fi_sch_*.jpg, lib/modelli/fi_fig_*.svg |
| v207 | 06/12/2026 | 129 | api.php, assets/app.js, index.html, lib/core.php, lib/formazione.php, lib/riorganizza.php, lib/vincoli.php, lib/modelli/formazione_*.json, lib/modelli/formazione_doc_*.json, lib/modelli/fi_sch_*.jpg |
| v208 | 06/12/2026 | 130 | api.php, assets/app.js, index.html, lib/core.php, lib/doctipi.php, lib/mezzidoc.php, lib/riorganizza.php, lib/squadre.php |
| v209 | 06/12/2026 | 131 | api.php, assets/app.js, assets/app.css, index.html, lib/core.php, lib/eventi.php, lib/mezzidoc.php, lib/riorganizza.php, lib/squadre.php, lib/squadretipo.php |
| v210 | 06/12/2026 | 132 | api.php, assets/app.js, index.html, lib/core.php, lib/docaz_proc.php, lib/funzdiv.php, lib/listini.php, lib/riorganizza.php |
| v211 | 06/12/2026 | 132 | api.php, assets/app.js, index.html, lib/core.php, lib/segnaletica.php, lib/squadre.php |
| v212 | 06/12/2026 | 133 | api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/motore_doc.php, lib/riorganizza.php |
| v213 | 06/12/2026 | 134 | api.php, assets/app.js, index.html, lib/core.php, lib/docaz_proc.php, lib/flussi.php, lib/funzdiv.php, lib/listini.php, lib/motore_doc.php, lib/riorganizza.php, lib/strade.php |
| v214 | 06/12/2026 | 135 | api.php, assets/app.js, index.html, lib/core.php, lib/eventi.php, lib/motore_doc.php, lib/riorganizza.php, lib/vincoli.php |
| v215 | 06/12/2026 | 136 | api.php, assets/app.js, index.html, lib/core.php, lib/flussi.php, lib/funzdiv.php, lib/motore_doc.php, lib/passivo.php, lib/riorganizza.php |
| v216 | 06/12/2026 | 137 | api.php, assets/app.js, index.html, lib/core.php, lib/docaz_io.php, lib/fatture.php, lib/riorganizza.php |
| v217 | 06/12/2026 | 137 | api.php, assets/app.js, index.html, lib/core.php, lib/funzdiv.php, lib/motore_doc.php |
| v218 | 07/12/2026 | 138 | api.php, assets/app.css, assets/app.js, index.html, lib/analitica.php, lib/core.php, lib/funzdiv.php, lib/modelli/analitica_strade.json, lib/motore_doc.php, lib/riorganizza.php |
| v219 | 07/12/2026 | 139 | api.php, assets/app.js, index.html, lib/analitica.php, lib/core.php, lib/motore_doc.php, lib/riorganizza.php |
| v220 | 07/12/2026 | 140 | api.php, assets/app.js, index.html, lib/analitica.php, lib/core.php, lib/riorganizza.php |
| v221 | 07/12/2026 | 141 | api.php, app/app.css, app/app.js, app/index.html, app/sw.js, assets/app.js, index.html, lib/analitica.php, lib/app.php, lib/core.php, lib/funzdiv.php, lib/notespese.php, lib/riorganizza.php |
| v222 | 07/12/2026 | 141 | assets/app.css, assets/app.js, index.html, lib/core.php |
| v223 | 07/12/2026 | 142 | api.php, app/app.js, app/index.html, app/sw.js, assets/app.css, assets/app.js, index.html, lib/alloggi.php, lib/analitica.php, lib/app.php, lib/core.php, lib/flussi.php, lib/funzdiv.php, lib/integrita.php, lib/motore_doc.php, lib/personale.php, lib/riorganizza.php |
| v224 | 07/12/2026 | 143 | api.php, assets/app.js, index.html, lib/core.php, lib/docaz_proc.php, lib/modelli/contratto_modello.json, lib/modelli/preventivo_modello.json, lib/riorganizza.php |
| v225 | 07/12/2026 | 144 | index.html, lib/core.php, lib/riorganizza.php |
| v226 | 07/12/2026 | 144 | assets/app.js, index.html, lib/core.php |
| v227 | 07/12/2026 | 145 | app/app.js, app/index.html, app/sw.js, index.html, lib/core.php, lib/ferie.php, lib/riorganizza.php |
| v228 | 07/12/2026 | 145 | index.html, lib/core.php, lib/organigramma.php |
| v229 | 07/12/2026 | 145 | assets/app.css, assets/app.js, index.html, lib/core.php |
| v230 | 07/12/2026 | 146 | api.php, app/app.js, app/index.html, app/sw.js, assets/app.css, assets/app.js, index.html, lib/app.php, lib/core.php, lib/funzdiv.php, lib/pec.php, lib/riorganizza.php |
| v231 | 07/12/2026 | 147 | api.php, app/app.js, app/index.html, app/jsqr.js, app/sw.js, assets/app.js, assets/qrcode.min.js, index.html, lib/app.php, lib/core.php, lib/docaz_proc.php, lib/formazione.php, lib/modelli/acc_registro_m015.json, lib/modelli/P15*.docx, lib/organigramma.php, lib/presenze.php, lib/riorganizza.php, lib/sollevamento.php, lib/squadre.php, lib/vincoli.php |
| v232 | 07/12/2026 | 148 | api.php, index.html, lib/core.php, lib/organigramma.php, lib/riorganizza.php |
| v233 | 07/12/2026 | 149 | api.php, assets/app.js, index.html, lib/age.php, lib/app.php, lib/core.php, lib/riorganizza.php, lib/segnaletica.php, lib/squadre.php |
| v234 | 07/12/2026 | 150 | api.php, assets/app.js, index.html, lib/core.php, lib/formazione.php, lib/riorganizza.php, lib/segnaletica.php |
| v235 | 07/12/2026 | 151 | api.php, assets/app.js, index.html, lib/visite.php, lib/core.php, lib/riorganizza.php, lib/squadre.php, lib/app.php, lib/docaz_proc.php, lib/vincoli.php, app/app.js, app/app.css, app/index.html, app/sw.js |
| v189 | 05/12/2026 | 120 | aggiorna.php, api.php, assets/app.js, index.html, lib/app.php, lib/articoli.php, lib/core.php, lib/integrita.php, lib/prjimporta.php, lib/riorganizza.php, lib/stocont.php, lib/strade.php |
| v188 | 05/12/2026 | 119 | api.php, app/*, assets/app.css, assets/app.js, index.html, lib/app.php, lib/backup_db.php, lib/core.php, lib/ferie.php, lib/riorganizza.php |
| v187 | 05/12/2026 | 118 | api.php, app/*, assets/app.js, index.html, lib/app.php, lib/core.php, lib/doctipi.php, lib/mezzidoc.php, lib/riorganizza.php |
| v186 | 05/12/2026 | 117 | api.php, assets/app.css, assets/app.js, index.html, lib/app.php, lib/core.php, lib/doctipi.php, lib/hr.php, lib/mezzidoc.php, lib/personale.php, lib/riorganizza.php, lib/squadre.php |
| v185 | 05/12/2026 | 116 | aggiorna.php, api.php, app/*, assets/app.js, index.html, lib/app.php, lib/core.php, lib/riorganizza.php, lib/segnaletica.php, lib/squadre.php |
| v184 | 05/12/2026 | 115 | app/app.css, app/app.js, app/index.html, app/sw.js |
| v183 | 05/12/2026 | 115 | assets/app.css, assets/app.js, index.html, lib/core.php |
| v182 | 05/12/2026 | 115 | api.php, assets/app.js, index.html, lib/core.php, lib/squadre.php |
| v181 | 05/12/2026 | 115 | aggiorna.php, api.php, app/*, assets/app.js, index.html, lib/app.php, lib/core.php, lib/presenze.php, lib/record.php, lib/riorganizza.php, lib/segnaletica.php, lib/squadre.php, lib/squadretipo.php |
| v95 | 01/12/2026 14:30 | 56 | assets/app.js, index.html |
| v94 | 01/12/2026 14:00 | 56 | assets/app.js, index.html |
| v93 | 01/12/2026 13:35 | 56 | assets/app.js, index.html |
| v92 | 01/12/2026 13:20 | 56 | assets/app.js, index.html |
| v91 | 01/12/2026 13:00 | 56 | api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/personale.php |
| v90 | 01/12/2026 12:45 | 55 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/personale.php, lib/strade.php |
| v89 | 01/12/2026 01:40 | 54 | api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/strade.php |
| v88 | 01/12/2026 01:00 | 53 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/strade.php |
| v87 | 01/12/2026 00:35 | 52 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php, lib/strade.php |
| v86 | 30/11/2026 23:30 | 51 | api.php, assets/app.js, index.html, lib/core.php, lib/posta.php |
| v85 | 30/11/2026 23:15 | 50 | api.php, assets/app.js, index.html, lib/core.php, lib/integrita.php |
| v84 | 30/11/2026 23:00 | 49 | assets/app.js, index.html |
| v83 | 30/11/2026 22:45 | 49 | aggiorna.php, api.php, assets/app.js, index.html, lib/core.php, lib/posta.php |
| v77 | 30/11/2026 16:58 | 44 | aggiorna.php, api.php, assets/app.js, index.html |
| v76 | 30/11/2026 15:41 | 44 | api.php, assets/app.js, index.html, lib/core.php |
| v75 | 30/11/2026 14:49 | 44 | api.php, assets/app.js, index.html |
| v74 | 30/11/2026 13:47 | 44 | api.php, assets/app.js, index.html, lib/core.php |
| v73 | 30/11/2026 13:40 | 43 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v72 | 30/11/2026 13:04 | 42 | api.php |
| v71 | 30/11/2026 12:55 | 42 | index.html |
| v70 | 30/11/2026 12:29 | 42 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/pdf.php |
| v69 | 30/11/2026 12:08 | 40 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v68 | 29/11/2026 18:22 | 39 | api.php, assets/app.js, index.html, lib/core.php |
| v67 | 29/11/2026 18:11 | 38 | assets/app.js, index.html |
| v66 | 28/11/2026 23:43 | 38 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v65 | 28/11/2026 22:43 | 37 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v64 | 28/11/2026 21:39 | 36 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v63 | 27/11/2026 20:00 | 35 | index.html |
| v62 | 27/11/2026 19:34 | 35 | assets/app.css, assets/app.js, index.html |
| v61 | 27/11/2026 19:26 | 35 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v60 | 27/11/2026 19:05 | 34 | api.php, assets/app.js, index.html, lib/core.php |
| v59 | 27/11/2026 18:52 | 33 | api.php, index.html, lib/core.php |
| v58 | 27/11/2026 18:45 | 33 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/modelli/contratto.docx, lib/modelli/contratto_modello.json |
| v57 | 27/11/2026 17:32 | 32 | api.php, index.html |
| v56 | 27/11/2026 15:22 | 32 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v55 | 27/11/2026 13:00 | 31 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v54 | 27/11/2026 11:44 | 30 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v53 | 27/11/2026 11:22 | 29 | api.php, index.html, lib/core.php |
| v52 | 27/11/2026 11:12 | 29 | api.php, assets/app.js, index.html, lib/core.php |
| v51 | 27/11/2026 11:03 | 29 | assets/app.js, index.html |
| v50 | 27/11/2026 10:43 | 29 | assets/app.css, assets/app.js, index.html |
| v49 | 27/11/2026 10:31 | 29 | assets/app.css, assets/app.js, index.html |
| v48 | 27/11/2026 10:21 | 29 | assets/app.js, index.html |
| v47 | 27/11/2026 10:05 | 29 | assets/app.css, assets/app.js, index.html |
| v46 | 27/11/2026 09:53 | 29 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v45 | 27/11/2026 09:38 | 29 | assets/app.css, assets/app.js, index.html |
| v44 | 27/11/2026 09:17 | 29 | assets/app.css, index.html |
| v43 | 26/11/2026 22:42 | 29 | api.php, assets/app.css, assets/app.js, assets/logo_documenti.jpg, index.html, lib/core.php, lib/modelli/preventivo.docx, lib/modelli/preventivo_modello.json |
| v42 | 26/11/2026 22:03 | 28 |  |
| v41-completo | 26/11/2026 22:03 | 28 | 9 file (pacchetto completo) |
| v29 | 26/11/2026 08:11 | 22 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v28 | 25/11/2026 19:23 | 21 | api.php, assets/app.js, index.html |
| v27 | 25/11/2026 18:19 | 21 | api.php, assets/app.js, index.html, lib/core.php |
| v26 | 25/11/2026 00:01 | 20 | api.php, assets/app.js, index.html, lib/core.php |
| v25 | 24/11/2026 23:46 | 19 | api.php, assets/app.js, lib/core.php |
| v24 | 24/11/2026 23:29 | 18 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v23 | 24/11/2026 23:01 | 17 | api.php, assets/app.js, index.html, lib/core.php |
| v22 | 24/11/2026 22:54 | 16 | LEGGIMI_INSTALLAZIONE.txt, api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v21 | 24/11/2026 22:46 | 15 | api.php, assets/app.css, assets/app.js, index.html |
| v20 | 24/11/2026 22:32 | 15 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v19 | 24/11/2026 22:25 | 14 | api.php, assets/app.js, lib/core.php |
| v18 | 24/11/2026 21:57 | 14 | assets/app.css, assets/app.js |
| v17 | 24/11/2026 21:51 | 14 | assets/app.js |
| v16 | 24/11/2026 21:25 | 14 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v15 | 24/11/2026 21:18 | 13 | api.php, assets/app.js, lib/core.php |
| v14 | 24/11/2026 20:21 | 12 | api.php, assets/app.css, assets/app.js, lib/core.php |
| v13 | 24/11/2026 20:08 | 11 | api.php, assets/app.js |
| v12 | 24/11/2026 20:01 | 11 | api.php, assets/app.css, assets/app.js, lib/core.php |
| v11 | 24/11/2026 19:44 | 10 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v10 | 24/11/2026 19:10 | 9 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v9 | 24/11/2026 18:58 | 8 | LEGGIMI_INSTALLAZIONE.txt, api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v8 | 24/11/2026 10:31 | 7 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v7 | 24/11/2026 10:16 | 6 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v6 | 24/11/2026 09:26 | 5 | assets/app.css, assets/app.js, index.html |
| v5.1 | 24/11/2026 09:13 | 5 | assets/app.css, assets/app.js, index.html |
| v5 | 24/11/2026 09:04 | 5 | LEGGIMI_INSTALLAZIONE.txt, api.php, assets/app.css, assets/app.js, index.html, lib/core.php |
| v4 | 24/11/2026 08:21 | 4 | LEGGIMI_INSTALLAZIONE.txt, api.php, assets/app.css, assets/app.js, config.sample.php, index.html, install.php, lib/core.php |
| v2 | 23/11/2026 20:14 | 2 | api.php, assets/app.css, assets/app.js, index.html, lib/core.php, lib/schema.sql |
| v1 | 23/11/2026 19:22 |  |  |
