# Modulo officine: proposta da discutere

Dec 12, 2026 · @filippo

## Sintesi

L'officina diventa una **divisione di IGSA srl con due sedi** (Ravenna e Alfonsine), un magazzino per sede e i ruoli capo officina e meccanico. Il lavoro passa da un unico documento, l'**ordine di lavoro**, che unisce accettazione e programmazione, agli **interventi** dei meccanici, che sono prestazioni con campi propri dell'officina.

Gran parte di ciò che serve c'è già e va riusato, non duplicato:

- anagrafica dei mezzi, documenti e scadenze (bollo, revisione, tachigrafo, assicurazione, leasing);
- anomalie dei mezzi segnalate dall'app;
- magazzino con app, QR, inventario e ricevimento;
- richieste d'acquisto con flussi autorizzativi per divisione;
- analitica con il mezzo come centro di costo ribaltato sui cantieri in base alle ore.

Da fare davvero: ordine di lavoro, interventi dell'officina, letture km e ore, garanzia, piani di manutenzione, stampe di prova delle manutenzioni.

Due proposte vanno ridiscusse: leggere il sito di Maurelli con utente e password (meglio un listino o un servizio ufficiale) e tenere accettazione e programmazione come due documenti separati (meglio uno solo).

## Divisione, sedi, utenti e magazzini

**Divisione sì, azienda no.** L'officina ha lavoro, ruoli, magazzino e documenti propri, quindi una divisione è giusta, come Strade e Facility. Resta però dentro IGSA srl: contabilità, fornitori, articoli e mezzi sono dell'azienda e si condividono, senza copie.

- **Una divisione, due sedi.** Ravenna e Alfonsine non vanno fatte come due divisioni: avrebbero gli stessi ruoli, documenti e flussi, e ogni report andrebbe sommato a mano. La sede è un campo dell'ordine di lavoro e del magazzino.--> ok ma ci vuole un ulteiore separazione, condividono anagrafiche ma non ordinii di lavoro (come possiamo realizzare questa cosa?)
- **Mezzi.** Restano nell'anagrafica unica dell'azienda (con documenti e scadenze già presenti). L'officina li vede tutti, le altre divisioni continuano a usarli.
- **Ruoli della divisione Officina:** capo officina (apre e chiude gli ordini di lavoro, programma, chiede gli acquisti, vede i costi), meccanico (vede i propri lavori, registra interventi, ore, km o ore motore, materiali e foto dall'app). Eventuale ruolo di consultazione per la direzione.
- **Magazzini.** Due magazzini (officina Ravenna, officina Alfonsine) con le stesse funzioni dello stradale: app, QR, inventario, ricevimento, trasferimenti tra sedi. Gli articoli sono gli stessi dell'azienda: un ricambio usato anche in cantiere non si duplica.
- **Ricambi.** Proposta in più: per ogni ricambio il codice del costruttore e i modelli di mezzo compatibili (i modelli ci sono già), così la ricerca dal mezzo propone i ricambi giusti. ok

Da chiarire: l'officina lavora anche sui mezzi di IGSA FM? In quel caso servono addebiti tra aziende (fattura o ribaltamento intersocietario), che oggi non ci sono. confermo: dalla prestazione si dovrebbe poter generare una fattura (vogliamo usare il motore della contabilizzazione? si genera un documento di contabilità e poi una fattura sempre con la logica delle evasioni (ovviamnete non deve essere fatto per i mezzi della igsa srl? sull'anagrafica del mezzo va previsto il proprietario). questa è da ragionare mi di procedere

## Il flusso di lavoro

&#91;embedded content: flusso dell'officina · dall'anomalia al libretto del mezzo\]

Ogni lavoro nasce da un'anomalia o da una scadenza e passa da un solo ordine di lavoro. Se il mezzo è in garanzia, l'ordine segnala di mandarlo all'officina autorizzata esterna; altrimenti si programma, si comprano i materiali mancanti e i meccanici registrano gli interventi. Alla chiusura tutto finisce nel libretto del mezzo e nei costi del suo centro.

La programmazione oggi **non è un documento**: è la griglia giornaliera delle squadre per cantiere. Per l'officina la proposta è che sia una parte dell'ordine di lavoro (meccanico, giorno, ora), non un documento in più: accettazione e programmazione separate ripeterebbero mezzo, problema e materiali in due posti. ok (dovremo fare ulteriori specifiche su officine esterne ma non ora).

## Documenti e tabelle

### Ordine di lavoro (nuovo documento)

Numerato per anno e sede, con data, ora e utente di ogni passaggio. Contiene:

- **origine:** anomalia (collegata, non copiata: il problema si legge dall'anomalia), scadenza o piano di manutenzione, oppure apertura libera;
- **accettazione:** mezzo, sede, km o ore motore all'ingresso, problema riscontrato, priorità, mezzo fermo sì o no, data prevista di consegna, foto, chi ha portato il mezzo;
- **controllo garanzia:** avviso automatico se il mezzo è in garanzia per data o per km/ore, con l'officina autorizzata indicata nel mezzo;
- **lavorazioni previste** e **materiali previsti** (da magazzino o da comprare);
- **programmazione:** meccanico, giorno e ora per ogni lavorazione (calendario della sede);
- **stato:** aperto, programmato, in lavorazione, in attesa ricambi, chiuso, consegnato;
- chiusura con firma e data di consegna effettiva.

### Interventi = prestazioni con un'estensione per l'officina

Idea giusta, con una cautela. La prestazione di oggi ha il cantiere obbligatorio e campi per strada (meteo, cantiere, ore di Project) e contiene già oltre 12.000 prestazioni.

- **Proposta:** la testata comune resta una (numero, data, righe di personale, mezzi, materiali, chi e quando); il cantiere diventa obbligatorio solo per le prestazioni stradali; i campi dell'officina vanno in una **tabella collegata** (ordine di lavoro, mezzo lavorato, km o ore motore letti, controlli eseguiti).
- **Meteo e campi autostradali:** restano dove sono adesso. Spostarli in un'altra tabella su dati in produzione costa molto e non porta nulla agli utenti; si fa solo se servirà.
- **Ricambi:** il meccanico trova i materiali già compilati dall'ordine di lavoro; alla registrazione si scaricano dal magazzino della sede. Niente lista di prelievo né carico sul furgone.

### Letture km e ore motore (nuova tabella)

Una lettura per riga: mezzo, data e ora, valore, unità (km od ore, come già indicato per il gasolio), da dove viene (intervento, accettazione, rifornimento, a mano) e chi l'ha inserita. Il gestionale rifiuta o segnala una lettura più bassa della precedente. Da qui si calcolano le scadenze a km/ore.

### Garanzia e manutenzione programmata (nuovi dati del mezzo)

- garanzia: data di fine, eventuale limite di km/ore, officina autorizzata (un fornitore);
- **piani di manutenzione** per modello di mezzo: ogni quanti km, ore o mesi (tagliando, filtri, gomme), con le scadenze che compaiono nel calendario dell'officina, come oggi bollo e revisione. molto buono

## Acquisti

**Richiesta dall'ordine di lavoro.** Dai materiali previsti il capo officina fa partire la richiesta d'acquisto, che resta collegata all'ordine di lavoro. Quando la merce arriva, il ricevimento la assegna a quell'ordine (ma fa il carico di magazzino?, direi di si) e il meccanico la trova già nell'intervento.

**Flusso dell'officina.** I flussi delle richieste d'acquisto sono già per divisione, con i passi decisi per ruolo. Per la divisione Officina si configura un flusso con il capo officina come richiedente e senza la verifica del magazziniere: va controllato prima che il passo del magazzino sia davvero facoltativo, ma l'impostazione prevista è questa, non un modulo nuovo.

**Maurelli: non consiglio di leggere il sito con utente e password.**

- Il sito è fatto per le persone: il programma dovrebbe imitare un utente, e ogni modifica del sito lo romperebbe senza preavviso.
- Di solito le condizioni d'uso dei portali vietano l'accesso automatico; serve un consenso scritto di Maurelli.
- La password del portale andrebbe tenuta nel gestionale e usata da un programma: un rischio in più.

Alternative, in ordine di preferenza:

1. chiedere a Maurelli un **listino o catalogo in file** (Excel o CSV, aggiornato con regolarità) o un **servizio di scambio dati** ufficiale;
2. caricarlo come **listino del fornitore**, che esiste già con il suo flusso di approvazione, con il codice Maurelli e il prezzo;
3. l'ufficio acquisti abbina il codice Maurelli all'articolo del gestionale (o crea l'articolo dalla riga del listino), come già si fa con gli altri fornitori;
4. nella richiesta d'acquisto il capo officina cerca anche nel listino Maurelli, con i prezzi già indicati

per maurelli proviamo lo stesso

**Variante del capo cantiere che chiede da sé i preventivi.** Coerente e non ridondante: è lo stesso flusso, con un passo che cambia mano.

- Nella richiesta una spunta «chiederò io i preventivi».
- Il magazzino controlla le disponibilità come oggi.
- Poi la richiesta torna al capo cantiere, che fa il lavoro dell'ufficio acquisti (fornitori, prezzi, preventivi) e la manda ai titolari.

Non è una semplice configurazione: serve una piccola modifica al flusso esistente, cioè una regola che, con la spunta, assegna il passo «ufficio acquisti» al richiedente. Va bene solo se il capo cantiere ha anche il permesso di scegliere fornitori e prezzi; altrimenti la spunta non compare.

## Analitica del mezzo e ribaltamento

L'analitica ha già il mezzo come tipo di centro di costo, con gestione «ribaltato sui cantieri» e base di ribalto a ore: il ribaltamento mensile esiste. Va completato con le voci che arrivano dall'officina.

| Costo sul mezzo | Da dove arriva |
| --- | --- |
| Ore dei meccanici | interventi, al costo orario del dipendente (già usato per le prestazioni) |
| Ricambi e materiali | scarico di magazzino negli interventi, al costo medio |
| Lavori di officine esterne | fattura del fornitore collegata all'ordine di lavoro |
| Revisioni, bolli, assicurazioni | documenti e fatture del mezzo, attribuiti al suo centro |
| Ammortamenti, leasing | registrazioni contabili attribuite al centro del mezzo |

Ogni mese i costi del mezzo si ribaltano sui cantieri in proporzione alle ore del mezzo nelle prestazioni stradali.

Da decidere: i costi generali dell'officina (affitto, attrezzi, capo officina, consumabili) vanno su un centro dell'officina e poi ripartiti sui mezzi in base alle ore dei meccanici, o direttamente sui cantieri? sull'officina e poi addebitati ai mezzi. come per stradale le ore delle prestazioni dei meccanici vanno poi in rilevazione ore

## Stampe e prove delle manutenzioni

- **Libretto di manutenzione del mezzo:** tutti gli interventi in ordine di data, con km o ore, lavori fatti, ricambi, controlli con esito, meccanico, firma di chiusura. In PDF, per periodo.
- **Scheda dell'intervento:** quella da consegnare o archiviare, con foto prima e dopo.
- **Liste di controllo per tipo di lavoro** (tagliando, pre-revisione, impianto frenante, mezzi di sollevamento): ogni voce con esito (conforme, non conforme, sostituito) e nota. Le liste di controllo sono la vera prova delle manutenzioni: senza, la stampa dice solo che qualcuno ci ha lavorato.
- **Registro delle scadenze** del parco mezzi (revisioni, tagliandi, verifiche), utile anche per controlli esterni e certificazioni.

Per i mezzi e le attrezzature di sollevamento c'è già un modulo con verifiche e registro: va collegato, non rifatto.

## Funzioni in più che propongo

Tipiche dei gestionali per officine; da scegliere, non tutte subito.

| Funzione | A cosa serve | Priorità proposta |
| --- | --- | --- |
| Piani di manutenzione a km, ore o mesi | tagliandi che si programmano da soli (ok dobbiamo usare record per il dato dei km o delle ore di utilizzo per poter prevedere la scadenza del tagliando | alta |
| Fermo macchina | giorni di fermo per mezzo e motivo, costo del fermo per il cantiere (come la realizzi?) | alta |
| Officina esterna | ordine di lavoro verso officina autorizzata, fattura collegata, rientro del mezzo (esatto, specifica meglio come la realizzi?) | alta |
| Tempario | ore standard per lavorazione, per confrontare preventivo e consuntivo (dove lo prendiamo? ci sono fonti ufficiali, questa è una grande cosa, bisogna che sia disponibile in fase di valutazione del preventivo, come gestiamo il flusso? quando arriva l'anomalia il flusso prevede che capo officina decida se farlo dentro o fuori, il titolare autorizza, acquisti chiede preventivo, off esterna rispodne, acquisti verifica con tempario, autorizzazione ai titolari, conferma della lavorazione al fornitore, riconsegna del mezzo.... analizza bene questi passaggi e proponi flusso. | media |
| Pneumatici | posizioni, misure, usura, cambio stagionale (anche questo è molto importante come lo realizzi? approfondiamo | media |
| Lubrificanti e liquidi | consumi per mezzo, utili anche per i rifiuti anche questo è molto importante come lo realizzi? approfondiamo | media |
| Ricambi in garanzia o rigenerati | rese al fornitore, carcasse  anche questo è molto importante come lo realizzi? approfondiamo | bassa |
| Indicatori | costo per km o per ora, interventi ripetuti sullo stesso mezzo, mezzi da sostituire anche questo è molto importante come lo realizzi? approfondiamo | media |
| Firme e foto dall'app | consegna firmata dal conducente, foto prima e dopo anche questo è molto importante come lo realizzi? approfondiamo | alta |

## Data, ora e utente di inserimento

Non ovunque. Delle 374 tabelle del database, 140 hanno la data di inserimento e 123 anche l'utente che ha inserito. Le anagrafiche principali hanno invece l'ultima modifica (data, ora, utente) e lo storico delle modifiche; le azioni importanti sono nel registro.

Mancano soprattutto nelle tabelle di servizio (collegamenti, copie di Project, impostazioni), dove non servono, e in alcune anagrafiche come i mezzi, dove c'è solo l'ultima modifica.

Proposta:

- regola fissa per le tabelle nuove, officina compresa: inserito il e da, modificato il e da;
- un controllo nel «Controllo integrità» che segnala le tabelle di dati senza questi campi;
- aggiungerli alle anagrafiche che non li hanno, con data vuota per il passato (non si inventa). questo non lo ho capito?

## Decisioni da prendere e fasi

Nulla si sviluppa prima che queste siano decise.

1. Divisione Officina dentro IGSA srl, con due sedi (non due divisioni)? ok ma in pratica come funziona? vedi anche quello che ho scritto sopra.
2. Accettazione e programmazione in un solo ordine di lavoro? si
3. Interventi come prestazioni con una tabella collegata per l'officina, lasciando meteo e campi stradali dove sono? io toglierei anche meteo e cantiere e sposterei in tabella a aprte (se non lo facciamo oggi che non siamo ancora partiti in produzione non lo facciamo più)
4. Maurelli tramite listino in file o servizio ufficiale, dopo averlo chiesto a loro, invece di leggere il sito? proviamo lo stesso (spiegami bene come realizzi sia collegamento sia itnerfaccia in sede di preventivo (molto importante integrazione con listini ricostruiti
5. L'officina lavora anche sui mezzi di IGSA FM? si spiegato sopra
6. Costi generali dell'officina: ripartiti sui mezzi o direttamente sui cantieri? sui mezzi
7. Quali funzioni in più entrano nella prima fase? scritto sopra

Fasi proposte:

1. **Base:** divisione, ruoli, magazzini delle due sedi, letture km e ore, garanzia sul mezzo, regola dei campi di inserimento.
2. **Lavoro:** ordine di lavoro, programmazione, interventi dall'app con scarico ricambi, collegamento con le anomalie.
3. **Acquisti:** richiesta dall'ordine di lavoro, flusso dell'officina, listino Maurelli, variante del capo cantiere.
4. **Controllo:** piani di manutenzione, liste di controllo, libretto e stampe, analitica e ribaltamento.
5. **Funzioni in più** scelte.
