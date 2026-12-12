# Riorganizzazione del database

Obiettivo: un database ordinato, senza doppioni per divisione, secondo le regole dei database relazionali (una informazione in un solo posto, chiavi esterne vere, niente valori separati da virgola, niente colonne «di un'altra divisione» sempre vuote). Ogni anagrafica, documento, allegato e ora è distinto per **azienda** e, dove serve, per **divisione**; ogni divisione mostra solo i campi che usa.

## Decisioni (02/12/2026)

| Tema | Decisione |
|---|---|
| Metodo | Per fasi, ognuna rilasciata da sola con backup prima e controllo dei conteggi dopo; il programma resta sempre funzionante. Migrazioni anche di giorno, avvisando prima. |
| Cantieri | Tabella unica `cantieri` (azienda, divisione, campi comuni) + estensioni 1:1 `cantieri_facility` e `cantieri_strade`. Codice univoco per azienda **e divisione**. Cantieri Facility senza codice: codice Project, altrimenti «FM-numero». |
| Dipendenti | Persona unica per azienda (codice fiscale univoco) abbinata alle divisioni in cui lavora; dati propri per divisione in estensioni. Abbinamento automatico per codice fiscale o codice Project; casi con solo il nome uguale in un elenco da confermare. |
| Clienti | Unici per azienda; la divisione passa dal testo «facility,strade» alla tabella di abbinamento `clienti_divisioni`. |
| Destinazioni | Comuni alle divisioni e **sedi del cliente** (`destinazioni.cliente_id`); nel cantiere si scelgono le sedi del cliente. |
| Fornitori, articoli | Comuni per azienda con abbinamento alle divisioni (`fornitori_divisioni`, `articoli_divisioni`). |
| Mezzi, attrezzature | Comuni per azienda con abbinamento alle divisioni. |
| Tabelle vecchie | ruoli, permessi, utenti_programmi, tipi_allegato, attivita_extra, str_bt(_righe), str_rmag(_righe): si verifica che i dati siano nelle tabelle nuove, poi si eliminano (restano nei backup). |
| Allegati | Tabella unica dei file (azienda, divisione, categoria/sottocategoria, descrizione, data, scadenza) + tabella dei collegamenti a uno o più oggetti. Documenti con dati propri (personale: formazione, visite, patenti, rinnovi; cliente: inizio/fine/rinnovo) = documenti dell'archivio unico + tabella dei dati propri. |
| Documenti | Tutti nel motore documenti (testa/righe comuni, tipi configurabili, evasione): contratti, preventivi, richieste extra, rapportini, RdA, prestazioni, segnalazioni, BT; dati propri in tabelle collegate. |
| Ore | Registro unico delle ore (azienda, divisione, giorno, persona o mezzo, cantiere, ore, tipo, origine); ogni funzione lavora come oggi ma scrive lì; paghe, costi e analitica leggono lì. Costi orari in una tabella sola. |

## Situazione dei dati in produzione (02/12/2026)

- Dipendenti: 23 Facility, 460 Strade. Nessuna persona in comune nella stessa azienda (un solo omonimo, ma in aziende diverse): l'unione non richiede conferme.
- Destinazioni: 21, ognuna usata da un solo cliente → assegnazione automatica al cliente.
- Cantieri: 33 Facility (nessuno con codice Project → «FM-numero»), 12.202 Strade.
- Clienti: 40 (31 solo Strade, 8 solo Facility, 1 entrambe).
- Documenti: 8 contratti, 2 preventivi, 4 richieste extra, 2 rapportini, 1 segnalazione, nessuna RdA, prestazione, BT o documento del motore.
- Allegati 198; documenti del personale 10.155; celle della rilevazione 469.
- Tabelle vecchie: str_bt, str_rmag, attivita_extra, documenti_link, documenti_cliente vuote.

## Principio (indicazione di Filippo, 02/12/2026)

Si uniforma **la base dati**, non le funzioni né le visibilità: i funzionamenti diversi tra una divisione e l'altra o tra un'azienda e l'altra (schermate, flussi, permessi, campi esposti, regole) **restano esattamente come sono**. Ogni fase cambia dove e come sono salvati i dati; il programma legge e scrive la nuova struttura mantenendo lo stesso comportamento.

## Avanzamento

- 1A (v118, schema 71): clienti, fornitori e articoli abbinati alle divisioni; destinazioni sedi del cliente. ✔
- 1B (v119, schema 72): mezzi e attrezzature dell'azienda con abbinamento alle divisioni. ✔
- 1C (v120, schema 73): anagrafica unica dei dipendenti, `dipendenti_divisioni` (area, caposquadra), viste `v_dipendenti_strade` / `v_dipendenti_facility`. ✔
- 1D (v121, schema 74): anagrafica unica dei cantieri con `divisione_id`, estensioni `cantieri_facility` / `cantieri_strade`, viste `v_cantieri_strade` / `v_cantieri_facility`. ✔
- 1E (v122, schema 75): eliminate le tabelle della struttura precedente (ruoli, permessi, utenti_programmi, tipi_allegato, attivita_extra, str_bt, str_rmag con le righe). ✔
- 2A (v123, schema 76): allegati con azienda (obbligatoria) e divisione dell'oggetto proprietario, categoria unica (tolto `tipo_allegato_id`), vincoli verso aziende, divisioni e categorie. ✔
- 2B (v124, schema 77): documento unico `documenti` (azienda, divisione, genere, categoria, descrizione, data, scadenza, stato, numero, note) con i dati propri in `documenti_personale` (ex `str_dip_doc`, stessi id) e `documenti_clienti` (ex `documenti_cliente`); viste `v_str_dip_doc` e `v_documenti_cliente`, scritture con `dpers_scrivi` / `dcli_scrivi`. ✔
- 2C (v125, schema 78): `documenti_link` → `allegati_link` (collegamenti di un file a uno o più oggetti, oggetto libero). Modello finale: file in `allegati` (azienda, divisione, categoria, proprietario, metadati del file d'archivio) + `allegati_link`; documenti strutturati in `documenti` + estensioni. **Fase 2 completa.** ✔
- 3A (v126, schema 79): testate dei documenti in `md_teste` (+ `divisione_id`, `oggetto`, stato fino a 30 caratteri) con un tipo per genere (`md_tipi.genere`; il motore documenti mostra solo il genere «motore»). Prime: le segnalazioni (`segnalazioni` = dati propri + `testa_id`, vista `v_segnalazioni`, scritture con `gen_scrivi`). ✔
- 3B (v127, schema 80): richieste extra (tipo RIC) e rapportini (tipo RAP: azienda dal cantiere, anno e numero nuovi dalla data di creazione) con la testata in `md_teste`; viste `v_richieste_extra`, `v_rapportini`; motore dei generi generalizzato (colonna data propria, stato predefinito, azienda dal cantiere). ✔
- 3C (v128, schema 81): contratti (tipo CTR) e preventivi (tipo PRV) con la testata in `md_teste` (+ `revisione` nella chiave univoca, `oggetto` fino a 2000 caratteri); viste `v_contratti`, `v_preventivi`; numerazione unica di gruppo per anno mantenuta. ✔
- 3D (v130, schema 82): RdA (tipo RDA, divisione propria della richiesta, data e numero dalla RdA) e documenti prestazione (tipo PRE, stato «registrata») con la testata in `md_teste`; viste `v_rda`, `v_str_prestazioni`. **Fase 3 completa.** ✔
- 4A (v131, schema 83): `costi` unica (azienda, genere dipendente/mezzo/attrezzatura, riferimento, tipo mensile/orario, anno, mese, costo) al posto di `costi_mensili`, `costi_orari`, `str_costi_orari`; viste `v_costi_mensili`, `v_costi_orari`. ✔
- 4B (v132, schema 84): rilevazione Facility con i dipendenti per id: `assenze_giornata.dipendente_id` al posto del nome; tolto il nome ripetuto da `celle_manuali`, `assunzioni`, `righe_mese` (si legge dall'anagrafica con le viste `v_assenze_giornata`, `v_celle_manuali`, `v_assunzioni`, `v_righe_mese`). ✔
- 4C (v133, schema 85): registro unico `ore_registro` (azienda, divisione, dipendente, cantiere, giorno, ore, codice, valore, origine rilevazione/prestazione, riga della griglia o riga del documento): sostituisce `celle_manuali` e contiene le ore del personale dei documenti prestazione; viste `v_celle_manuali`, `v_str_prest_righe`. **Fase 4 completa.** ✔

- Odoo-1 (v325, schema 196): tabelle di conversione per entità (`cv_*`) con chiave esterna composta e storico per validità; registro delle verifiche della migrazione (`ver_*`). Il codice Project di clienti e fornitori resta in `clienti_amm`/`fornitori_amm` finché la verifica conferma che le conversioni sono identiche, poi si toglie. ✔

- Odoo-2 (v326, schema 197): tipi di fattura di Project come tipi documento (`md_tipi.fiscale`), FT e FF non più usati per i nuovi documenti; conversione `cv_tipi` (tipo → registro IVA di Odoo). ✔

- Odoo-3 (v328, schema 198): righe Odoo da attribuire (`ol_movimenti`), attribuzioni con storico (`ol_attribuzioni`), voce per conto generale (`an_conti_vds`), testate di analitica «odoo». ✔

- Odoo-4 (v329, schema 199): note di credito legate alla fattura stornata (`md_teste.storno_di_id`, `md_righe.storno_riga_id`), evasione libera come parametro del tipo (`md_tipi.evasione_libera`). ✔

- Odoo-5 (v330, schema 200): prima nota mandata a Odoo (`ol_prima_nota`, `ol_pn_righe`), conversioni dei dipendenti (`cv_dipendenti`, `cv_dip_conti`). ✔

- Avvio-1 (v331, schema 201): copia da Project di movimenti di analitica e ore di persone e mezzi dal 2025 (`prj_sync_tab`, `prj_rec`), base per l'importazione mensilizzata e le prestazioni. ✔

- Avvio-2 (v332, schema 202): frontiera Project → analitica (`an_prj_vds`, `an_prj_cdc`), movimenti di Project (`an_prj_mov`), `an_righe.prj_mov_id`, testate «project». ✔

- Avvio-3 (v334, schema 203): legame righe di prestazione ↔ ore di Project (`str_prest_prj`). ✔

- Articoli-1 (v335, schema 204): indizi per riconoscere gli articoli (`art_indizi`, allegati `art_indizio`), pezzi da riconoscere dell'inventario (`mag_inventario_righe.indizio_id`). ✔

- Articoli-2 (v336, schema 205): fonti e codici imparati degli indizi (`art_indizi.fonte`, `codice_imparato`, `rif`), parametri `art_cfg_<azienda>`. ✔

- Odoo-6 (v341, schema 207): decisioni della migrazione (`odoo_mig_mappa`) senza numeri interni di Odoo: conti per codice, imposte per nome e uso; destinazione della migrazione nelle impostazioni (`odoo_mig_url`, `odoo_mig_db`, `odoo_mig_utente`, `odoo_mig_chiave`, `odoo_mig_controllo`). Nessuna tabella nuova. ✔

- Servizio-1 (v342, schema 208): manutenzione del programma (`man_finestre`, `man_coinvolti`) e sessioni del gestionale per gli utenti connessi (`sessioni_web`). ✔

- Servizio-2 (v349, schema 209): secondo fattore con app di autenticazione (`utenti.totp_segreto`, `totp_attivo_dal`, `totp_passo`; `utenti_codici_emergenza`). ✔
- Officina-1 (v350, schema 210): `off_officine` (interne legate al magazzino, esterne al fornitore, raggio; CHECK sulle combinazioni), `off_mezzi` (garanzia, proprietario per leasing e noleggio), `off_letture` (km e ore, annullamento con motivo), `mezzi_classi.proprietario_*` (proprietario sul titolo di possesso), chiavi uniche (id, azienda) su `str_magazzini` e `mezzi`; magazzini «Officina Ravenna» e «Officina Alfonsine» sulle aree esistenti; ruoli capo officina e meccanico. ✔
- Officina-2 (v351, schema 211): titolo di possesso solo da Project (`mezzi_amm.possesso_id`): tolti `mezzi.proprieta` e `mezzi_gasolio.titolo_possesso` (copie in `conv_proprieta`, `conv_gas_titolo`); nuovi `mezzi.ren_noleggi`, `mezzi.revisione_sospesa` + `revisione_sospesa_motivo` (CHECK: motivo solo e sempre con la sospensione), `mezzi_classi.manutenzioni_utilizzatore`; tolto `off_mezzi.garanzia_fino` (la data è la scadenza del documento Garanzia). ✔
- Officina-3 (v352, schema 212): prestazione comune a stradale e officina: `str_prestazioni` tiene testata, descrizione, versione e `genere` (strada/officina); autostrada, progressive, punti, meteo, SIV e furgone in `str_prest_strade` (1:1, copiati con verifica colonna per colonna); `v_str_prestazioni` con le stesse colonne di prima; `gen_scrivi` scrive l'estensione. Le righe restano sulla prestazione. ✔
- Officina-4 (v353, schema 213): ordini di lavoro `off_odl` (documento ODO del motore, 1:1 con la testata), `off_odl_ritiro` (storico della data prevista), `off_odl_eventi`, `off_cause`, `off_lavorazioni` + `off_lav_categorie` (categorie di Project), interventi = `str_prestazioni` genere officina (documento INT) + `off_interventi` + `off_int_lavorazioni`; `str_anomalie.odl_id`, `off_letture.testa_id` (CHECK: solo le letture dei documenti), `off_officine.cantiere_id` e `centro_costo_id`; cantieri OFF-RAVENNA e OFF-ALFONSINE (committente IGSA SRL). ✔
- Officina-5 (v354, schema 214): documento RO «Ricambi montati in officina» (causale USO_OFF: magazzino → consumo, destinazione il mezzo), righe «materiale» dell'intervento; `off_odl_lavorazioni` (budget ore per lavorazione), `off_odl_scostamenti`, `off_motivi`. Nessuna giacenza sotto zero (parametro `mag_no_negativo`, controllo unico in `mag_movimenti`; conferma e annullamento dei documenti in transazione). ✔
- Revisione-3 (v370, schema 227): `fornitori_tipi` al posto della lista fornitori.tipi; arc_cartelle con padre NULL e chiave esterna; md_tipi.evadibile_da/evasione_libera/causali restano liste di codici di configurazione, controllate dal controllo di integrità. ✔
- Revisione-2 (v369, schema 226): tolte 5 colonne obsolete; mezzi.immatricolazione DATE con CHECK di coerenza con anno_imm; controllo degli orfani per i riferimenti «per tipo» (allegati, contatti, costi), che non possono avere chiave esterna. ✔
- Revisione-1 (v368, schema 225): tolti 8 indici doppi. Proposte da decidere nel resoconto della revisione (docs/progetti/REVISIONE_2026-12-12.md): arc_cartelle.padre_id 0 → NULL con chiave esterna, liste in campi verso tabelle di collegamento, immatricolazione come data, cinque colonne obsolete. ✔
- Articoli-simili (v367, schema 224): `art_sostituzioni` (registro, una sola sostituzione attiva per articolo, CHECK vecchio ≠ nuovo), `art_sostituzioni_righe` (ogni riga cambiata o aggiunta, per il ritorno indietro), `art_simili_esclusi` (coppie non simili, CHECK a < b). Nessuna colonna nuova sugli articoli: «non in uso» è `articoli.attivo`, il sostituto si legge dal registro. I documenti chiusi non si riscrivono. ✔
- Articoli-web-3 (v366, schema 223): nessuna tabella nuova. La nota di Project va nel campo esistente `articoli.note`, solo se vuoto: Project non sovrascrive le note scritte nel gestionale. Le note ripetute sono calcolate, non salvate. ✔
- Articoli-web-2 (v364, schema 222): classe dell'articolo per la ricerca in rete in `art_web_classe` (una riga per articolo, classe identificabile o generico con CHECK, fonte automatica o manuale: la scelta a mano non viene più sovrascritta). Le proposte trovate in rete stanno in `art_web_proposte` (codice del fornitore, scheda tecnica, scheda di sicurezza; stato proposta, applicata, scartata) legate alla ricerca e, se applicate, all'allegato. Le schede si allegano anche al codice del fornitore (`articoli_fornitori`) con i tipi `artf_tecnica` e `artf_sicurezza`: nessuna colonna nuova, il file resta in `allegati`. Una riga fornitore con schede non si può togliere; l'articolo cancellato porta via anche le schede dei suoi fornitori. Il salvataggio dell'articolo aggiorna le righe fornitore mantenendo gli id. ✔
- Articoli-web-1 (v362, schema 221): `art_web` con l'esito di ogni ricerca (CHECK sull'esito), i controlli del programma e il costo; l'indizio creato resta in `art_indizi`, senza copie. ✔
- Acquisti-portali-2 (v361, schema 220): `forn_portale_prezzi.foto_url`; disponibilità e foto lette dal portale, mai copiate sull'articolo; la foto diventa indizio validato solo per abbinamenti certi. ✔
- Acquisti-portali (v359, schema 219):
  - l'abbinamento usa `articoli_fornitori.codice`, già esistente, senza tabella nuova;
  - il catalogo è una copia del listino esterno e si sostituisce per marca;
  - lo storico dei prezzi del portale entra nella vista unica dei prezzi d'acquisto;
  - la password è cifrata nella riga del portale e non si rivede. ✔
- Officina-9 (v358, schema 218): solleciti configurabili per azienda. I ruoli destinatari stanno in una tabella di collegamento, non in una lista dentro un campo. Gli invii sono registrati con una chiave unica, così non partono due volte. Posizione ed esiti sono calcolati, non salvati. ✔
- Officina-8 (v357, schema 217): consegna, ritiro e collaudo come genere di documento (`passaggio_off`, testata in `md_teste`). Dotazioni e foto sono legate a voci configurabili (`off_controlli`); le foto restano in `allegati`, collegate alla voce in `off_pass_foto`, senza colonne nuove. Km e ore stanno solo nella lettura del documento. La posizione del mezzo è copiata da Record come prova del momento della firma. I ricambi all'officina esterna usano il documento RO collegato alla RdA. ✔
- Officina-7 (v356, schema 216): officina esterna senza documenti nuovi. La RdA ha `odl_id`. Le righe di lavorazione sono in `off_rda_righe` (estensione di `md_righe`, nessuna colonna nuova nella tabella generica). Le ore offerte sono in `rda_offerte.ore`. Il flusso `officina_esterna` sta in `flussi`. L'OF va sul mezzo, coerente con l'officina dell'ordine (controllo alla conferma e di integrità). ✔
- Officina-6 (v355, schema 215): funzione dell'app `app_officina` ai ruoli capo officina e meccanico (il meccanico solo app), voce di menu «Officina: tempario». ✔

## Fase 1 — anagrafiche

Struttura di arrivo:

- `clienti_divisioni (cliente_id, divisione_id)`; si toglie `clienti.divisioni`.
- `destinazioni`: + `cliente_id` (FK), azienda obbligatoria.
- `cantieri`: id, azienda_id, divisione_id, codice (univoco per azienda+divisione), codice_project, codice_committente, descrizione, descrizione_lunga, cliente_id (committente), cliente_fatt_id, destinazione_id, area_id, latitudine, longitudine, autostrada_id, carreggiata, pkm_da, pkm_a, date (prev/prog/eff inizio e fine), note, attivo, versione, aggiornato.
- `cantieri_facility (cantiere_id)`: id_riga, tipologia, servizio_id, gestione_festivi, ore, canone_mensile, frequenza_id, fatturazione, conto_ricavo_id, cdc_project.
- `cantieri_strade (cantiere_id)`: aq_id, att_id, odl_id, importo_stimato.
- `dipendenti` (persona): id, azienda_id, codice_project, cognome, nome, codice_fiscale (univoco per azienda), nascita, cittadinanza, contatti, indirizzo, utente_id, stato, note.
- `dipendenti_divisioni (dipendente_id, divisione_id)` e le estensioni per divisione (dati Strade: mansione, CCNL, caposquadra, timbratura, taglie…).
- `fornitori_divisioni`, `articoli_divisioni`, `mezzi` e `attrezzature` (da str_mezzi e str_attrezzature) con `mezzi_divisioni` / `attrezzature_divisioni`.
- Tutte le tabelle che puntano a `str_cantieri` / `str_dipendenti` passano a `cantieri` / `dipendenti` (gli id dei cantieri e dei dipendenti Strade si conservano; quelli Facility si rinumerano dopo).

Ordine di lavoro: script di migrazione provato su una copia della struttura di produzione con i dati, controllo dei conteggi e delle chiavi, adeguamento del programma (api, app, librerie), prove complete in locale, backup, pubblicazione.

## Fasi successive

2. Allegati e archivio documentale unico (file + collegamenti + dati propri):
   - 2A `allegati` = archivio unico dei file: ogni file ha azienda e divisione (nulla = comune a tutte le divisioni, es. schede di articoli, fornitori, mezzi), la categoria, l'oggetto proprietario (`tipo`, `ref_id`: chi lo contiene e ne decide permessi ed eliminazione).
   - 2B `documenti` = documento unico (azienda, divisione, categoria, descrizione, data, scadenza, stato, numero, note) a cui appartengono i file; `documenti_link` collega il documento a uno o più oggetti (cliente, cantiere, dipendente, contratto…); dati propri in tabelle di estensione: `documenti_personale` (da `str_dip_doc`: tipo, rinnovi, ore, livello, giudizio…), `documenti_clienti` (da `documenti_cliente`: inizio, fine, rinnovo, ISTAT). I file dell'archivio (oggi allegati di tipo «documento» con i metadati sul file) diventano documenti con i loro file.
   - 2C i collegamenti file → oggetti in `allegati_link`. I file d'archivio restano file con i loro metadati (categoria, descrizione, data, scadenza) e collegamenti: un documento strutturato (`documenti`) serve solo dove ci sono dati propri.
3. Documenti nel motore (scelta A di Filippo: testate unificate, schermate invariate): ogni documento ha la testata in `md_teste` (tipo per genere, anno, numero, data, stato, cliente/fornitore, cantiere, azienda, divisione, oggetto, note, creato/aggiornato) e i dati propri nella sua tabella con `testa_id`; viste `v_<tabella>` con i nomi di prima; scritture con `gen_scrivi(genere, …)`.
   - 3A segnalazioni ✔ · 3B richieste extra e rapportini ✔ · 3C contratti e preventivi ✔ · 3D RdA e documenti prestazione ✔.
4. Ore e costi (scelta A di Filippo: tabella unica delle ore).
   - 4A costi in una tabella ✔ · 4B dipendenti per id nella rilevazione ✔ · 4C ✔ registro unico delle ore lavorate e delle assenze (`ore_registro`: azienda, divisione, dipendente, cantiere, giorno, ore, giustificativo, origine e documento) scritto e letto dalla rilevazione Facility e dai documenti prestazione Strade; previsti Facility calcolati dalle assunzioni.

- v87 (`geo_posizionamento`): indicazioni di posizionamento della squadra in `str_prog_squadre.pos_*` e nella tabella figlia `str_prog_note` (FK con cancellazione a cascata), secondo il principio di tabelle figlie legate alla testata.
- v88 (`geo_posizionamento_2`): `str_prog_squadre.pos_tratto` (dati del tratto dal portale, JSON) e `str_prog_note.scelta` (indicazione da usare in anteprima, stampa e «mia giornata»).
- v89 (`geo_punti`): stessi campi di posizione (corsia interessata, punto di lavoro, «lavori in corso», «favorire il rientro», mezzo integrativo) su cantiere, squadra e prestazione, copiati con un solo elenco di colonne (`geo_colonne()`); `str_segn_righe.dist_lavori`.
- v90 (`strade_committenti`): relazione strade ↔ committenti e configurazione del committente in tabelle proprie (l'anagrafica clienti non cambia); SIV e validazione provvisoria sulla squadra, SIV sulla prestazione, posizioni sugli schemi.
- v93 (`record_v2`): dati del GPS di Record in tabelle proprie (`rec_mezzi`, `rec_autisti`, `rec_presenze`) collegate a mezzi, dipendenti e squadre; viaggi nella tabella GPS esistente; km nelle righe mezzo delle prestazioni; fonte delle anomalie.
- v94 (`contabilita_sal`): righe di costo contabilizzate (`str_cont_costi`) e contabilità validate (`str_cont_giorni`) in tabelle figlie del cantiere (FK con cancellazione a cascata); SAL, accordo quadro e attuativo nella testata unica dei documenti (`md_teste`, FK verso AQ e attuativi); collegamento contabilità → riga del documento (`str_contabilita.md_riga_id`); evasione molti-a-molti tra righe di documento in `md_evasioni` (FK verso `md_righe`). Nessun dato esistente modificato.
- v95: `dipendenti.stato` + `assunzione_programmata`; lo stato dei dipendenti Strade (non Facility) con documenti del contratto si ricalcola dalle date: alla migrazione 6 dipendenti con l'assunzione dal 10/12/2026 o dall'01/01/2027 passano ad «assunzione programmata».
- v147 (senza cambi di schema): le date di assunzione e cessazione della Facility vanno negli stessi documenti del contratto (`documenti_personale`) usati dalla Strade: una sola base dati per tutte le divisioni.
- v111 (`sqt_tabelle`): `str_tipi_lavorazione`, `cantieri_strade.tipo_lavorazione_id` (estensione Strade del cantiere), squadre tipo in `str_squadre_tipo` con le tabelle figlie `str_squadre_tipo_membri`, `str_squadre_tipo_sostituti` (figlia dei membri), `str_squadre_tipo_risorse`.
- v112 (`app_tabelle`): `app_dispositivi`, `app_attivazioni`, `app_posizioni` (figlie di `dipendenti`, con FK); colonne `uuid` (indice unico) su `str_timbrature` e `str_anomalie`, `str_timbrature.dispositivo_id` (FK) e `quando_dispositivo`, `str_ore_scelte.ore_notturne`. Le posizioni periodiche hanno solo l'indice per dipendente e istante e si cancellano dopo i giorni stabiliti.
- v113 (`app_tabelle_2`): `app_invii` (chiave uuid; tipo, documento creato, dipendente con FK) per non creare due volte lo stesso documento inviato dall'app.
- v114 (`app_tabelle_3`): `lingue` (tabella di riferimento, chiave naturale `codice`), `cittadinanze_lingue` (relazione 1:1 opzionale con le cittadinanze di `str_tabelle`, senza colonne aggiunte alla tabella generica), `app_dispositivi.lingua` (FK).
- v115 (`prg_tabelle`): la programmazione della squadra entra nel motore documenti come gli altri generi (testata in `md_teste`, tipo PRG; `str_prog_squadre` tiene i dati propri e `testa_id`; vista `v_str_prog_squadre`); versioni congelate in `str_prog_versioni` (figlia della squadra); tipi di allegato delle foto come categorie di `doc_categorie` (nessuna colonna nuova in `allegati`); la prestazione creata dalla programmazione è collegata con `md_teste.squadra_id`.
- v116 (`app_tabelle_4`): accesso all'app con gli `utenti` (nessuna tabella di credenziali a parte); `ruoli_div.solo_app` (i ruoli che entrano solo dall'app); funzioni dell'app come righe di `permessi_div` (`app_*`); `app_dispositivi.utente_id` (FK); tolta `app_attivazioni` (codici monouso). Il «caposquadra» non è più una colonna di `dipendenti_divisioni`: la vista `v_dipendenti_strade` lo ricava dal ruolo dell'utente collegato (funzione `app_prestazione`); i due dipendenti segnati restano nel registro (`caposquadra_v116`). Documenti importanti: `app_documenti` (1:1 opzionale con `allegati`: sezione = categoria di `doc_categorie` con ambito `app`, nessuna colonna aggiunta ad `allegati`) e `app_letture` (conferme di lettura, chiave allegato+dipendente). Tipo dei documenti delle anagrafiche in `allegati.categoria_id` (categorie della gestione documentale), come per l'archivio.
- v117 (`doc_tipi_unifica`): un solo albero dei tipi di documento in `doc_categorie` (tre livelli, ambito della radice: archivio, personale, mezzi, lavori; Facility cliente e richiesta); i tipi del personale e dei mezzi sono estensioni 1:1 della categoria (`doc_tipi_personale`, `doc_tipi_mezzi`: solo le proprietà proprie), con le viste `str_doc_tipi` e `mezzi_doc_tipi` per le letture; `doc_categorie.in_app` decide i documenti dell'app (al posto di `app_documenti`); modelli dei mezzi in `mezzi_modelli` (non più categorie), manuali e CE come allegati del modello.
- v118 (`doc_tipi_operai`): `doc_tipi_mezzi.operai` (proprietà del tipo, non del singolo documento) per i documenti dei mezzi visibili agli operai nell'app.
- v119 (`ferie_tabelle`): la richiesta di ferie e permessi è un documento del motore (testata in `md_teste`, tipo FER: stato, note, revisione = rettifiche); `pers_ferie` tiene solo dipendente e passo del flusso, i giorni sono righe di `pers_ferie_giorni` (tipo ferie/permesso, ore solo per i permessi), lo storico in `pers_ferie_eventi`. Il flusso è una riga di `flussi` (tipo `ferie`), i parametri delle scadenze un'impostazione: nessuna colonna aggiunta a dipendenti o utenti. `notifiche.link` collega la notifica all'elemento (al posto di una colonna per ogni tipo).
- v120 (`art_tipi_tabelle`, `sto_tabelle`): un'anagrafica articoli sola. La tipologia è tabellata (`articoli_tipi`, al posto dell'enum `categoria` e della spunta `dpi`); `movimenta` è proprietà dell'articolo (di base dalla tipologia); le voci dell'elenco prezzi sono articoli della tipologia CON (`str_voci` resta come vista, le FK puntano ad `articoli`). Lo storico contabilità del committente è normalizzato in ODL, rapportini (chiave committente + codice) e righe (articolo, um, prezzo, quantità; l'importo si calcola). Lo stato del cantiere secondo il committente è una vista (`v_sto_cantieri`), senza colonne sul cantiere.
- v121 (`vincoli_applica`, lib/vincoli.php): le regole del programma sono anche nel database. 59 chiavi esterne nuove (465 in tutto) e 23 portate a RESTRICT dove il programma blocca la cancellazione; 25 CHECK con messaggio e 93 CHECK sui campi sì/no; `dipendenti.nominativo_norm` colonna generata; tolte `conv_maiuscole` (archiviata) e `dipendenti.token_timbra`. Il programma legge le FK del database per dire dove è usato un record e traduce gli errori dei vincoli in messaggi. Restano senza vincolo: `movimenti_analitici.cliente_fatt_id` (orfani di Facility), 3 CHECK di date (dati da correggere), le colonne polimorfiche. ✔
- v122 (`funz_tabelle`, lib/funzdiv.php): `divisioni_funzioni` (chiave divisione + funzione, FK con cascata sulla divisione, CHECK sì/no): funzioni accese o spente per divisione. Le funzioni sono costanti del programma (come in `permessi_div`); la tabella tiene solo le scelte dell'amministratore. ✔
- v123 (`creazione_colonne`, lib/vincoli.php): `creato` e `creato_da` con gli stessi nomi su 73 tabelle.
  - Regola: sì su anagrafiche, testate e record inseriti uno per uno.
  - No su:
    - righe dei documenti e righe riscritte a ogni salvataggio (il chi e quando è sulla testata);
    - righe importate in massa (c'è l'importazione);
    - tabelle di collegamento, configurazione e registri;
    - estensioni 1:1 di un'altra tabella.
  - `creato` ha come predefinito CURRENT_TIMESTAMP (UTC). `creato_da` lo aggiunge il programma a ogni INSERT (`sql_creato_da`), non un DEFAULT con variabile di sessione, che in MariaDB non è affidabile.
  - Record precedenti: vuoti, cioè sconosciuti. ✔
- v124 (`listini_unifica`, lib/listini.php): un'entità sola per i listini.
  - `listini` (testata: tipo cliente o fornitore, divisione per i clienti, validità, ribasso) e `listino_righe` (articolo, um, prezzo, note), al posto di `listini` (Facility) e di `str_listini` / `str_listino_righe` (Strade).
  - Voci dei corsi dei fornitori diventate articoli nel listino del fornitore.
  - `articoli_fornitori` solo codifica; `articoli_ultimo_acquisto` (ultimo prezzo da Project, PK articolo + fornitore). ✔
- v125 (`org_tabelle`, lib/organigramma.php): organigramma e nomine.
  - `org_schemi` (aziendale o sicurezza per area) → `org_nodi` (albero) → `org_nodi_persone` (dipendente o esterno, CHECK uno solo).
  - `nomine_tipi` → `nomine` (persona, ambito, date) → `nomine_aree`.
  - `org_esterni` per le persone esterne; documento della nomina negli allegati. ✔
- v126 (`dbs_tabelle`, lib/dbstudio.php): `dbs_query` (query salvate) e `dbs_tabelle` (descrizioni delle tabelle personalizzate, CHECK sul prefisso `cx_`). Le tabelle personalizzate `cx_*` si creano dalla sezione Database, con le chiavi esterne verso le tabelle del programma. ✔
- v127 (`docaz_tabelle`, lib/docaz.php): `docaz_testi` (testi modificabili della documentazione aziendale per azienda) e `docaz_revisioni` (revisione di ogni documento con impronte per sezione). ✔
- v128 (`fi_tabelle`, lib/formazione.php): formazione interna sicurezza.
  - `fi_test`: un test per dipendente e mese (UNIQUE), con domande e risposte in JSON compatto e punteggio.
  - `fi_azioni`: azioni correttive → test, con FK verso l'evento del refresh (SET NULL).
  - `fi_refresh`: estensione 1:1 di `str_eventi`, PK = evento, CASCADE; contiene docente, argomenti e verbale.
  - `fi_refresh_part`: esito di ciascun partecipante.
  - `allegati.lingua`; tipo `fi_refresh` per le foto.
  - I materiali sono normali documenti (categoria Sicurezza › Formazione interna, `allegati_link` al cliente); i testi sono in `lib/modelli/formazione_<lingua>.json`, non nel database. ✔
- v129 (`fi_domande_tabella`, lib/formazione.php): `fi_domande`, banca domande modificabile della formazione interna.
  - PK `id` (codice della domanda), `livello` con CHECK 1-3, `testi` JSON per lingua con CHECK `JSON_VALID`.
  - Una riga sostituisce la domanda del programma (`lib/modelli/formazione_<l>.json`) o ne aggiunge una nuova (id da 901 per argomento).
  - Nessuna copia delle domande del programma: nel database ci sono solo modifiche e aggiunte. ✔
  - v206: nessuna modifica dello schema. I documenti ASPI (originali e traduzioni) sono righe di `allegati` con `allegati_link` al cliente; testi delle traduzioni e immagini in `lib/modelli`.
- v130 (`mz_costi_tabelle`, lib/mezzidoc.php): calendario e costi per tipo di documento dei mezzi.
  - `doc_tipi_mezzi.calendario` e `costi` con CHECK (costi solo con calendario).
  - `str_evento_mezzi`: mezzo **oppure** attrezzatura (CHECK), FK CASCADE, UNIQUE per evento.
  - `str_rp.ambito` con CHECK: RP del personale o dei mezzi; numerazione unica. ✔
- v131 (`ev_costi_partecipanti`, lib/eventi.php): voci di costo degli eventi per partecipante.
  - `str_evento_costi.part_id` (FK `str_evento_part`) **oppure** `mzpart_id` (FK `str_evento_mezzi`), entrambe CASCADE, CHECK `ck_ec_uno`; `listino_id` FK `listini` SET NULL.
  - L'importo dell'evento è la somma delle voci (nessun importo scritto a mano). Voci di menu `strcalmezzi` e `strcostimezzi` in `menu_cfg`. ✔
- v132 (`listini_approvazione`, lib/listini.php): approvazione dei listini dei fornitori.
  - `listini.approvazione` (proposto, autorizzato, rifiutato) con chi e quando ha proposto e deciso, e il motivo; CHECK: i listini dei clienti sono sempre autorizzati.
  - Nessuna copia: la modifica di un listino autorizzato lo riporta a proposto sulla stessa riga. ✔
- v133 (`md_rda_righe`, lib/motore_doc.php): righe delle RdA in `md_righe` (evasione normale, `qta_disp`), offerte su `md_righe`; eliminati `rda_righe` e `md_righe.origine_rda_riga_id`. ✔
- v134 (`listini_fornitore_doc`, lib/listini.php; `flussi_doc_tabelle`, lib/flussi.php): listini dei fornitori come documenti LIF; `md_approvazioni` (storico del flusso dei documenti), `md_teste.passo_aut` e `data_fine`; `listini` solo clienti (tolti tipo, fornitore_id e approvazione). ✔
- v135 (`ev_rp_documenti`, lib/eventi.php): RP come documenti RP del motore, `md_righe_eventi` (riga → evento e partecipante); eliminati `str_rp`, `str_evento_costi`, `str_eventi.rp_id` e `importo` (calcolati dalle righe). ✔
- v136 (`passivo_tabelle`, lib/passivo.php): righe dei documenti con VdS, centro di costo, conto e periodo (dati per Project), frequenza e anticipata (contratti passivi); pagamento sulla testata; eliminate le colonne di pagamento di `str_eventi` (calcolato dalle fatture). Le rate dei contratti passivi non hanno tabella: si calcolano. ✔
- v137 (`fatture_tabelle`, lib/fatture.php): fatture FT del Facility; `rate_fatturazione` e `rapportini` puntano alla riga della fattura; eliminate le colonne di numero, data e importo della fattura scritte a mano. ✔
- v138 (`analitica_tabelle`, lib/analitica.php): analitica del gestionale per azienda e divisione (Strade): `an_vds` (gruppi e voci, natura), `an_cdc_tipi` (gestione, driver, anagrafica di origine), `an_vds_tipi` (tipi ammessi per voce), `an_cdc` (centri con anagrafica polimorfica `tipo_id`+`ref_id` o con codice e nome propri, area di bilancio); `articoli_divisioni.an_vds_id`; `md_righe.an_vds_id` e `an_cdc_id`. Parallela alle tabelle di Project, che restano solo per l'esportazione. ✔
- v139 (`analitica_registrazioni`, lib/analitica.php): `an_teste` (una per documento, `md_testa_id` UNIQUE, SET NULL), `an_righe` (competenza mese/anno, livello impegno/provvisorio/maturato/definitivo, natura, voce, centro, quantità, importo, giorni, rettifica di mese chiuso `rett_anno/rett_mese`, `md_riga_id` SET NULL), `an_mesi` (mesi chiusi). Righe calcolate dai documenti; id delle righe dei documenti stabili (`md_righe_scrivi` aggiorna invece di cancellare e reinserire). ✔
- v140 (`analitica_ribalti`, lib/analitica.php): via il livello «maturato» (i SAL sono provvisori); `an_teste` con tipo `import`, `anno`, `mese`, `cdc_tipo_id` (testate di ribalto per mese e tipo, import del personale per mese); `an_righe.cdc_origine_id` (centro d'origine delle quote ribaltate); `an_quote` (percentuali di ribalto a mano). ✔
- v141 (`notespese_tabelle`, lib/notespese.php): `ns_categorie` (per divisione: limite e su cosa vale, campi richiesti, ricevuta POS, tariffa €/km, conto e VdS di Project, voce dell'analitica), `ns_righe` (1:1 con `md_righe` della nota NS: data della spesa, registrazione, metodo elettronico, documento, campi, posizione ed esito, limite ed eccedenza, avvisi, esito della verifica, imponibile, originale), `md_teste.dipendente_id`, tipo documento NS (FF evadibile da NS), allegati «ns_spesa». ✔
- v142 (`alloggi_tabelle`, lib/alloggi.php): `al_assegnazioni` (alloggio, dipendente, dal, al, riga di prenotazione) al posto di `dipendenti.alloggio_id` (migrato da oggi e tolto); `str_alloggi` + tipo, contratto_id, comune, provincia, lat, lon, area_id; `fornitori` + lat, lon; `md_teste` + alloggio_id, odl_id, evento_id, ora_conferma; `md_righe` + dipendente_id; tipi RPN e PRN.
- v143 (`sez_migra_tutto`, lib/riorganizza.php): nelle sezioni JSON di preventivi, contratti (anche `allegati_doc`) e modelli le righe di canone hanno `quantita` e `um`, le tariffe extra `importo` numerico, `um` e `nota`; le tabelle «canone» di tipo tariffe diventano di tipo canone (offerta).
- v144: `menu_cfg`, la voce `strpersconf#alloggi` diventa `stralloggi`.
- v145: ferie in autorizzazione ferme a un passo che chi ha autorizzato il passo precedente può autorizzare: completate con la sua autorizzazione (nessuna struttura cambiata).
- v146 (`pec_tabelle`, lib/pec.php): `pec_caselle` (una per azienda, password cifrata), `pec_messaggi` (schede senza file, FULLTEXT, registro per anno e verso, ricevute con padre_id, risposte con risposta_a_id, stato di consegna e di conservazione), `pec_collegamenti` (tipo + id), `pec_destinatari`, `pec_richieste`, `pec_eventi`.
- v147 (`sol_tabelle`, lib/sollevamento.php): `sol_tipi` (checklist JSON per tipo), `sol_accessori` (1:1 con `attrezzature`, senza divisioni), `sol_controlli` (risposte JSON, esito, foto negli allegati `sol_controllo`); `fi_azioni` rinominata `azioni_correttive` (origine, attrezzatura_id, controllo_id; dipendente_id facoltativo); `str_anomalie.attrezzatura_id`; nomina PCS.
- v148 (`dip_utenti_collega`, lib/organigramma.php): `dipendenti.utente_id` valorizzato dove il nome coincide in modo univoco; indice unico `uk_dip_az_ut (azienda_id, utente_id)`.
- v149 (`sg_catene_tabelle`, lib/segnaletica.php): `str_segn_righe.catena` (elementi con distanza, valore, lato, posizione sul disegno; `dist_lavori` calcolata), `str_prog_squadre.cartelli` (km di ogni elemento per squadra), `str_autostrade.limite`.
- v150 (lib/riorganizza.php): cancellate le impostazioni `fi_ai_chiave` e `fi_ai_modello` (traduzione automatica della formazione tolta).
- v151 (`vs_tabelle`, lib/visite.php): `vs_voci` (checklist per azienda, versioni: una voce usata non si riscrive), `vs_visite` (solo riferimenti: squadra o cantiere, ispettore e preposto per id, nome solo se esterni, assenti come id), `vs_righe` (solo voci verificate), `azioni_correttive.vs_riga_id`; allegati `vs_visita`, `vs_foto`, `vs_firma`.
- v152 (`cd_tabelle`, lib/disciplinari.php; `ia_tabelle`, lib/ia.php):
  - `cd_ccnl` (1:1 con `str_ccnl`: termini e massimi);
  - `cd_infrazioni` (codice disciplinare per CCNL);
  - `cd_richieste` (fatto, una per segnalazione, numero per anno);
  - `cd_pratiche` (una per persona: fase, CCNL, giustificazioni, sanzione, busta paga; nome solo per chi non è in anagrafica; suffisso e termini calcolati, non salvati);
  - `cd_lettere` (contestazione, provvedimento, chiusura con stato, approvazione, invio, ricezione, link);
  - `cd_messaggi` (chat della richiesta);
  - `cd_eventi` (cronologia);
  - `ia_chiamate` (registro delle chiamate all'IA);
  - allegati `cd_richiesta`, `cd_pratica`.
  Archivio storico importato una volta (`impostazioni.cd_import_storico`): i file già nelle schede del personale non si duplicano.
- v153 (`art_ia_tabelle`, lib/ia_articoli.php): `art_sinonimi` (azienda, testo normalizzato, articolo, volte, ultimo uso: parole imparate solo dalle scelte degli utenti, FK con cancellazione a cascata verso gli articoli); `ia_chiamate.scelta` (cosa ha scelto l'utente dopo la proposta).
- v154 (`al_ia_tabelle`, lib/ia_pernotti.php): `md_teste.lat`, `md_teste.lon` (punto della zona scritto dall'utente nelle richieste di pernotto; tutte e due o nessuna, CHECK sui valori). Le proposte di strutture non si salvano: resta la chiamata in `ia_chiamate`.
- v155 (`ob_tabelle`, lib/obiettivi.php):
  - `articoli.a_misura` (NULL = dall'unità di misura);
  - `str_prog_obiettivi` (squadra, voce, quantità obiettivo; cancellazione a cascata con la squadra);
  - `str_prog_squadre.obiettivo_motivo`, `obiettivo_ok_il`, `obiettivo_ok_da`;
  - `str_prest_lavorazioni` (prestazione, voce, quantità eseguita, motivo, nota; cancellazione a cascata con la prestazione).
  L'obiettivo resta solo nella programmazione: la prestazione lo legge dalla squadra collegata.
- v172 (`flu_tabelle`, lib/flusso.php): `flu_passi`, `flu_regole`, `flu_modelli`, `flu_eventi`, `flu_invii`; `str_appalto.autorizzazione_fatturare`. Le scadenze non si salvano: si calcolano da eventi, passi e dati del contratto (con l'eredità dall'accordo quadro). Stipula, SAL interni e fatture già nel gestionale non si ricopiano; un evento collega il documento (allegato, file della cartella 150, documento del motore) senza duplicarlo.
- v173 (`ris_tabelle`, lib/riserve.php): `ris_categorie`, `ris_riserve`, `ris_iscrizioni`. Stato della riserva e importo attuale non si salvano: si ricavano dalle iscrizioni (l'ultima dà l'importo) e dall'esito; fatti, SAL e conto finale sono eventi di `flu_eventi`, i documenti file dell'indice (`arc_posizioni`), i promemoria righe di `flu_invii`.
- v174 (`qua_tabelle`, lib/qualifica.php): `soa_attestazioni`, `soa_att_categorie`, `cel_righe`. Il CEL è un evento di `flu_eventi` (nessuna tabella CEL a parte); totali per anno e categoria calcolati, non salvati; la ripartizione del contabilizzato usa `contratto_qualifiche.importo`.
- v175 (`txt_tabelle`, lib/testi.php): `arc_testi` (una riga per impronta del file, testo compresso solo per 45 giorni), `arc_estratti` (proposte per contratto). Nel database restano i valori estratti e l'esito della lettura; i valori usati vanno nei campi che esistono già (eventi, righe del CEL, CIG/CUP, str_appalto).
- v176 (`ris_scarti_tabella`, lib/riserve.php): `ris_scarti` (evento scartato come origine di riserva). Le proposte di riserva e la simulazione SOA si calcolano, non si salvano.
- v177 (`vs_177` lib/visite.php, `sq_177` lib/squadre.php): `vs_visite.bozza` (numero NULL finché la bozza non è definitiva), `str_prog_risorse.funzione`, `mezzi.gancio_traino` e `mezzi.massa_rimorchiabile`, `str_tipi_lavorazione.urgenza` (1–4); il ruolo «preposto segnaletica» si aggiunge anche ai ruoli già personalizzati. L'urgenza dei rapportini si calcola, non si salva.
- v178 (`ce_tabelle`, lib/centri.php): `str_centri` (contatti nella tabella unica `contatti`, tipo «centro»), `cantieri_strade.centro_id` (la squadra lo prende dal cantiere, non si copia), `str_prog_squadre.senza_siv`. Limitazioni e riepilogo dei compagni si calcolano dai documenti, non si salvano.
- v179 (`pr_tabelle`, lib/prestazioni.php): `str_prest_spostamenti` (storico degli spostamenti di costi tra prestazioni: da, a, chi, motivo, riepilogo delle righe, fotografia delle righe e delle ore del registro prima dello spostamento, versioni delle due prestazioni dopo). Nessun campo nuovo sulle righe: la fotografia serve solo all'annullamento, che è ammesso solo se le versioni coincidono.
- v180 (`pgg_tabelle`, lib/giornaliero.php): `str_attuativi.tipologia` (lavori/servizi). Vale per ODL e cantieri dell'attuativo, senza copie; il N° contratto SAP è il `codice_committente` dell'attuativo.
- v181 (`sgm_tabelle`, lib/segn_materiale.php):
  - `articoli.segnaletica`;
  - `str_segn_distinta` (schema → articoli e quantità);
  - `str_segn_elem_art` (abbinamenti elemento della catena → articolo, solo per proporre);
  - `str_prog_segn_var` (solo la differenza della squadra rispetto agli schemi, nessuna copia).
- v182 (`param_tabelle`, lib/parametri.php): `str_soste_poi`, cache delle letture OpenStreetMap per posizione arrotondata e raggio. I parametri generali stanno in `impostazioni` (`param_div_<id>`, JSON), senza tabella nuova.
- v183 (`sgv_tabelle`): `str_segn_voci` (schema × listino × voce, quantità, per ora). Le voci sono gli articoli del listino, senza copie di descrizioni o prezzi.
- v184 (`viste_tabelle`, lib/viste.php): `viste` (query per divisione, posizione e parametri) e `viste_ruoli`. Nessuna vista vera nel database: le migrazioni non dipendono da quelle scritte a mano.
- v185 (`bar_tabelle`, lib/barriere.php): barriere e codici punzonati.
  - `articoli.tracciato` (l'articolo si movimenta per codice punzonato) e `articoli_barriera` (1:1 con l'articolo: elemento, sezione, spessore, lunghezza, interasse, acciaio, peso).
  - `mag_lotti`: un codice punzonato per articolo e arrivo. L'arrivo è la riga del DDT (`md_riga_id`): fornitore, numero e data si leggono dal documento, non si copiano. Solo lo storico importato (`origine = storico`, senza documento nel programma) tiene numero e data del DDT e il percorso dell'archivio. Codice NULL = manca (da completare).
  - `lotto_id` su `md_righe`, `str_movimenti` e `str_prest_righe`: il codice segue la merce; giacenza per luogo e codice si calcola dai movimenti (nessun saldo salvato).
  - Documento di tracciabilità: allegato tipo `mag_lotto` (archivio unico dei file).
- v186 (`ric_tabelle`, lib/ricevimento.php): ricevimento della merce.
  - `mag_arrivi`: il DDT ricevuto (foto o PDF come allegati `mag_arrivo`), luogo (magazzino o cantiere), controlli ed esito, visto e registrazione, riserva e sua chiusura. Fornitore, numero, data e righe sono dati di lavoro: alla registrazione passano al DDT del fornitore (`md_id`) e nell'arrivo si svuotano, così non ci sono copie.
  - `mag_doc_richiesti`: documenti da controllare per ambito (tutti, tipologia, articoli tracciati, articoli con scheda di sicurezza).
- v187 (`nc_tabelle`, lib/nc.php): non conformità dei fornitori.
  - `nc_fornitori`: NC con origine (ricevimento con `arrivo_id` unico, o manuale con documento facoltativo), caso della P05, PEC (`pec_id` nel registro PEC), chiusura. Fornitore, DDT, righe e misure si leggono dalle tabelle collegate, senza copie.
  - Le misure sono righe della tabella unica `azioni_correttive` (origine «fornitore», `nc_id`, `md_id` del reso).
  - `forn_qualifiche`: storico delle qualifiche decise (con punteggio e classe del momento); la qualifica attuale è l'ultima riga. Il punteggio si calcola sempre dai dati.
- v188 (`reg_tabelle`, lib/registro.php): registro di magazzino e inventario.
  - Il registro non ha tabelle sue: si calcola da `str_movimenti` e dai prezzi delle righe dei documenti.
  - `mag_chiusure` e `mag_cmp`: alla chiusura dell'anno si fissano quantità e valori (base dell'anno dopo, non più ricalcolati perché i documenti dell'anno sono bloccati).
  - `mag_inventari` e `mag_inventario_righe`: sessioni e conteggi. La conferma genera i documenti RI: le rettifiche sono movimenti come gli altri.
  - `articoli.inventario`: l'articolo entra nel registro e negli inventari.
- v189 (`mapp_tabelle`, lib/magapp.php): `articoli_codici`, codici a barre letti e associati agli articoli (unici per azienda, fornitore facoltativo). Il codice del fornitore resta in `articoli_fornitori`: si compila anche dai DDT ricevuti.
- v190 (`dafare_tabelle`, lib/dafare.php): `dafare`, promemoria generali di Amministrazione (area, testo, collegamento, chi l'ha scritto, fatto il / da, nota).
- v191 (`col_tabelle`, lib/collaudo.php): `col_voci`, `col_assegnazioni`, `col_segnalazioni`, `col_esiti`. Segnalazioni ed esiti hanno l'uuid per unire prova e produzione.
- v192 (`ass_tabelle`, lib/assistenza.php): `ass_sessioni`, `ass_comandi`. Assistenza da remoto nell'app.
- v193 (`col_193`, lib/collaudo.php): colonna `col_voci.guida` (passi della prova guidata, JSON).

  La segnaletica della squadra si calcola; nella RM entra come righe del documento, che è il suo posto.
- v171 (`anac_tabelle`, lib/anac.php): `anac_cig`, `anac_categorie`, `anac_aggiudicatari` (copia dei dati aperti di ANAC solo per i nostri CIG, sostituita a ogni caricamento), `anac_file` (registro dei caricamenti). Le proposte non si salvano: si calcolano dal confronto con `contratto_qualifiche`; applicate, diventano righe di `contratto_qualifiche`.
- v170 (`apl_tabelle`, lib/appalto.php): tabelle di riferimento `soa_categorie`, `soa_classifiche`, `cpv`; `contratto_qualifiche` (più SOA e più CPV per accordo quadro o attuativo, un solo legame per riga con CHECK); `str_appalto` (dati del contratto d'appalto, un record per contratto). L'attuativo non ricopia nulla dall'accordo quadro: un valore vuoto, o nessuna riga di SOA, CPV o figure, vale come quello dell'accordo quadro. Le figure della stazione appaltante stanno nella tabella `contatti` già esistente.
- v169 (`arc_tabelle`, lib/archivio.php): indice della cartella 150_Cantieri senza ridondanze. `arc_cartelle` (albero: ogni cartella una volta, nome esatto, collegamento ad accordo quadro o attuativo solo dove è scritto, ereditato da quelle sotto), `arc_file` (un file per impronta SHA-256), `arc_posizioni` (cartella + nome → file: lo stesso file in dieci cartelle è un file e dieci posizioni), `arc_zip` (voci degli zip per file), `arc_sezioni` (sezioni attese), `arc_giri` (registro delle scansioni). Sezione, percorso completo, contratto valido, documenti mancanti e doppioni si calcolano, non si salvano.
- v168 (`om_168`, lib/odoomig.php): `odoo_mig_rif` (database Odoo, tipo, codice di Project → id in Odoo, aggiornato): corrispondenza di quanto creato dalla migrazione, per database (prova e reale hanno id diversi).
- v167 (`om_167`, lib/odoomig.php): `odoo_mig_mappa.tipo` anche `soggetto` (clienti e fornitori); nella copia di Project `teste`, `righe` (dal 1/1/2026) e `scadenze` con i soli campi che servono alla migrazione.
- v166 (`om_tabelle`, lib/odoomig.php): `odoo_mig_mappa` (azienda, tipo conto/iva/registro/pagamento, codice di Project; decisione JSON, stato confermata/da_decidere, nota; cascata con l'azienda): solo le decisioni dell'amministrazione sulla migrazione a Odoo, le proposte si ricalcolano.
- v165 (`fp_165`, lib/fornprezzi.php): `forn_prezzi_project.prj_id` (riga docrig di Project, indice), `rif`, `um`, `quantita`; vista `v_forn_prezzi` con documento, unità di misura e quantità di Project. La copia di docrig in `prj_rec` contiene solo i campi e le righe dei fornitori che servono allo storico.
- v164 (`fp_tabelle`, lib/fornprezzi.php): `forn_prezzi_project` (articolo, fornitore, data, prezzo, um, quantità; chiave composta, cascata con articolo e fornitore): storico dei prezzi d'acquisto di Project. Vista `v_forn_prezzi`: storico prezzi per fornitore dai documenti del gestionale e da Project, letto dove sta (nessuna copia delle righe dei documenti).
- v163 (`vs_persone_tabella`, lib/visite.php): `vs_persone` (visita, dipendente; chiave composta, cascata con la visita e con il dipendente): persone presenti alla visita in cantiere scelte dall'anagrafica oltre alla squadra.
- v162 (`agei_tabelle`, lib/ageinfo.php): `str_tipi_lav_age` (tipo di lavorazione, livello del portale; chiave composta, cascata con il tipo), `str_prog_age` (una lettura per squadra: quando, chi, firma del tratto e delle scelte, dati JSON del portale; cascata con la squadra).
- v161 (`coll_tabella`, lib/collegamenti.php): `coll_avvisi` (quando, collegamento, titolo, messaggio, chiave univoca, email inviata): registro degli avvisi dei collegamenti esterni.
- v160 (`gas_tit_160`, lib/gastitano.php): `gas_titano.rettificata` (operazione corretta in Titano dopo l'importazione nel registro); chiave per operazione senza mezzo e km, versioni della stessa operazione unite in una riga.
- v159 (`gas_tit_tabella`, lib/gastitano.php): `gas_titano`, tabella provvisoria delle righe di Titano (pompa, giorno, ora, tipo R/C, operatore, codice mezzo di Titano, km, litri, erogatore, file, stato nuova/già nel registro/importata/scartata, movimento collegato SET NULL, chi ha deciso; chiave univoca per azienda). Gli abbinamenti non hanno una tabella nuova: stanno in `gas_alias` con testi «TITANO …». Quanto diventa ogni riga nel registro si calcola dagli abbinamenti, non si salva due volte.
- v157 (`stg_tabelle`, lib/stogiornate.php): `sto_cont_giornate` (rapportino, data, turno, squadra, descrizione, fonte contabilità/rapportino/entrambi, codice del cantiere di Project, percorso della cartella; cascata con il rapportino), `sto_cont_giornate_voci` (codice, articolo se trovato, quantità, prezzo), `sto_cont_risorse` (persona/mezzo/materiale, dipendente o mezzo se riconosciuti, descrizione solo per mezzi e materiali, ore, importo). Base provvisoria: si cancella con `stg_svuota`.
- v156 (`rdm_tabella`, lib/rda_modifiche.php): `rda_modifiche` (RdA, evento, quando, chi, tipo aggiunta/modificata/tolta/testata con CHECK, riga, oggetto, dettaglio «prima → dopo», presa visione con data e utente; cancellazione a cascata con la RdA, utenti ed evento SET NULL).
- v110 (`sg_dir_tabelle`): `str_autostrade.dir_crescente` (direzione dei km crescenti: N, S, E, O) per chiamare le carreggiate Nord/Sud/Est/Ovest.
- v109 (`gas_tabelle`): registro gasolio: `gas_cisterne`, `gas_alias`, `gas_badge`, `gas_movimenti` (una tabella per tutti i movimenti, chiave univoca dell'importazione), `gas_misure`, `mezzi_gasolio` (estensione dei mezzi, chiave = id), `gas_dichiarazioni`.
- v108 (`prji_tabelle_5`): `mezzi_classi`, `mezzi_amm`, `attrezzature_amm`, `dipendenti_amm` (una riga per risorsa, chiave = id, FK con cancellazione a cascata); struttura di mezzi, attrezzature e dipendenti invariata.
- v107 (`prji_tabelle_4`): `clienti_amm` e `fornitori_amm` (una riga per anagrafica, chiave primaria = id del cliente/fornitore) al posto di `anagrafiche_amm`, copiata e tolta; `articoli_classi`, `articoli_amm` (chiave = id articolo), `articoli_fornitori.data_prezzo`.
- v106 (`prji_tabelle_3`): `anagrafiche_amm`, estensione unica di clienti e fornitori (uno dei due, CHECK) con i dati amministrativi da Project e FK verso pagamenti, aliquote IVA, piano dei conti. Struttura di `clienti` e `fornitori` invariata.
- v105 (`prji_tabelle_2`): tabelle di base `voci_spesa`, `pdc`, `pagamenti`, `aliquote_iva`, `banche` (per azienda, codice univoco, albero con `padre_id` dove serve, `pdc.voce_spesa_id`).
- v104 (`prji_tabelle`): `prj_corse` e `prj_corse_righe` (FK con cancellazione a cascata) per le importazioni da Project; `centri_costo` (centri di costo di Project con codice a lettere, albero con `padre_id`).
- v103: registro del collegamento Project: `prj_sync_det` (figlia di `prj_sync_log`, FK con cancellazione a cascata) e `prj_sync_anomalie`; colonne origine, richiesto_da, letti, anomalie, registro in `prj_sync_log`. Archivio senza scadenza.
- v102: `prj_sync_log.ip` (indirizzo da cui arriva l'agente).
- v101 (`prj_tabelle`): copia fedele di Project in `prj_rec` (chiave tabella + chiave della riga, impronta, dati JSON, eliminazione logica), elenco delle tabelle `prj_sync_tab` e giri `prj_sync_log`. Tabelle di appoggio: le anagrafiche del programma si alimentano da qui con le corse.
- v100 (`migra_maiuscole`): stile IGSA, i testi tutti maiuscoli di dipendenti (cognome, nome), clienti e fornitori (ragione sociale), mezzi e attrezzature (descrizione) diventano con la maiuscola iniziale; ogni valore di prima è in `conv_maiuscole` (tabella, id, campo, prima, dopo) e si può ripristinare. Fatto con l'OK di Filippo.
- v99 (`mz_tabelle`): documenti dei mezzi nella testata unica `documenti` (genere `mezzo`) con l'estensione `documenti_mezzi` (FK con cancellazione a cascata verso documenti, mezzi, attrezzature) e i tipi in `mezzi_doc_tipi`, come per il personale; storico delle date nella stessa `str_dip_doc_rinnovi`; `modello_cat_id` su mezzi e attrezzature (FK verso `doc_categorie`); `str_eventi.ambito` e `mz_tipo_id`, mezzi degli eventi in `str_evento_mezzi`; `import_file` con destinazione libera (file diretti della gestione documentale). Nessun dato esistente modificato.
- v98: `import_file` (file dei documenti del personale da caricare dalla cartella di rete, con il documento di destinazione).
- v97: `menu_cfg` (menu e nomi delle funzioni per azienda e divisione), tabella di configurazione: non la tocca «Azzera dati di prova».
- v96: `str_prog_squadre.fine_data`, `fine_ora` (fine dei lavori della squadra), accanto a `inizio_data`, `inizio_ora`.
