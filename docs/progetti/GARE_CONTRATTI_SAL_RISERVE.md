# Gare, contratti d'appalto, SAL e riserve: proposta per il gestionale

Dec 8, 2026 · @filippo

## Sintesi

Propongo di costruire nel gestionale un'unica catena gara → contratto → esecuzione → collaudo, sopra il motore dei documenti che c'è già, aggiungendo poche tabelle nuove e senza copiare dati. Su 50 GB di spazio i 512 GB della cartella 150\_Cantieri non possono entrare: nel gestionale vanno l'indice dei documenti e i dati estratti (righe dei SAL e listini), mentre i file restano tutti sul server dell'ufficio.

Decisioni da prendere insieme prima di scrivere codice:

1. **Documenti**: deciso: nessun file caricato, fuori ufficio non serve. Nel gestionale l'indice di tutto (circa 30 MB di database) e i dati estratti dai documenti: righe dei SAL e listini, importanti per la contabilizzazione.
2. **Gare**: deciso: MondoAppalti si collega come il portale AGE, con le nostre credenziali conservate cifrate nel gestionale. L'offerta tecnica si scrive con Claude dei colleghi, con un accesso personale che legge solo i documenti della gara e salva le versioni dell'offerta: niente modifiche, niente codice, nessuna risposta su temi diversi dall'offerta.
3. **Flusso esecutivo**: la sequenza proposta segue il codice dei contratti (D.Lgs. 36/2023 e allegato II.14); i termini e le lettere di sollecito vanno approvati da chi segue i contratti o da un legale prima dell'uso.
4. **SOA e CPV**: due tabelle di riferimento e un solo collegamento per contratto, ereditato da attuativi, ODL e rapportini senza ricopiarlo; il back office cambia solo le eccezioni.
5. **Riserve**: archivio collegato ai SAL e al registro di contabilità; il programma prepara la riserva e i promemoria dei termini, la persona la firma e la iscrive.

Ogni riferimento normativo qui sotto è da verificare sul testo vigente prima di usarlo in una lettera: dove non ho potuto controllarlo lo scrivo.

## Spazio e documenti della cartella 150\_Cantieri

Con 50 GB in tutto il gestionale può tenere l'indice di tutti i 334.798 file senza caricare i file. Oggi il database occupa circa 0,3 GB e gli allegati già caricati vanno misurati prima di decidere quanto spazio resta.

| Cosa | Dimensione | Proposta |
| --- | --- | --- |
| Tutta la cartella | 512 GB | resta sul server dell'ufficio |
| Probabili doppioni (stessa dimensione al byte, file da 1 MB in su) | 136 GB | verifica con l'impronta, poi pulizia decisa da voi |
| Archivi zip/7z/rar | 168 GB | indicizzare anche il loro contenuto, senza estrarli sul sito |
| D\_Contratto | 69 GB | resta sul server; nel gestionale indice e dati del contratto |
| F\_Contabilità | 46 GB | resta sul server; nel gestionale le righe dei SAL estratte (quantità, prezzi, importi) |
| L\_Verbali e certificati | 5 GB | resta sul server; nel gestionale date ed estremi dei verbali |

**Come lo propongo.**

- **Indice nel gestionale**: per ogni file percorso, sezione (A\_Gara, D\_Contratto…), data, dimensione, impronta e collegamento al cantiere, all'accordo quadro o all'attuativo. Si cerca e si filtra nel gestionale; il file si apre dal server quando si è in ufficio. Il gestionale non entra mai nella rete dell'ufficio: l'indice lo manda l'agente già installato, in sola lettura.
- **Caricati davvero**: nessun file. Fuori ufficio non serve alcun documento: i file restano sul server dell'ufficio e si aprono da lì; nel gestionale vanno solo i dati estratti (righe dei SAL, listini).
- **Un file una volta sola**: l'impronta (hash) del file decide; se lo stesso documento è in dieci cartelle, nel gestionale c'è un file e dieci collegamenti.
- **Documenti mancanti**: per ogni contratto il programma confronta le sezioni attese con quelle trovate (per esempio verbale di consegna o CRE assenti) e fa l'elenco da recuperare.

Deciso: nessun file caricato, i 10 GB restano liberi. Dai documenti si estraggono e si registrano nel gestionale solo i dati: righe dei SAL (quantità, prezzi, importi) e listini. Prima di estrarre, l'indice dice quanti SAL e listini ci sono e in che formato.

## Principi sul database

Ogni dato sta in un posto solo: le nuove funzioni aggiungono poche tabelle di riferimento e di collegamento, i documenti restano nel motore dei documenti (testate e righe) e gli importi si calcolano dai documenti, non si ricopiano.

- **Tabelle di riferimento** (si caricano una volta, cambiano di rado):
  - `soa_categorie`: codice (OG1…OG13, OS1…OS35), descrizione, generale o specialistica;
  - `soa_classifiche`: classifica (I…VIII) e importo massimo;
  - `cpv`: codice e descrizione del vocabolario comune degli appalti europeo, con il livello gerarchico (si legge dal codice stesso, nessuna colonna in più).
- **Collegamento unico per contratto**: `contratto_qualifiche` = accordo quadro oppure attuativo, categoria SOA o codice CPV, ruolo (prevalente, scorporabile, subappaltabile), importo e classifica richiesta. Più righe per ciascuno: un accordo quadro e un attuativo possono avere più categorie SOA e più CPV, e l'attuativo può averne di diverse dall'accordo quadro. Attuativi, ODL e rapportini **non ricopiano** le categorie: le leggono dall'attuativo, o dall'accordo quadro quando l'attuativo non ne ha di proprie (così non si ripetono le stesse righe su ogni attuativo). Si salva qualcosa sulla riga solo quando il back office sceglie una categoria diversa da quella proposta (un campo sulla riga, vuoto nel caso normale).
- **Documenti del flusso** (contratto, verbale di consegna, SAL, certificato di pagamento, fattura, conto finale, collaudo o CRE, CEL, riserve) = tipi del motore dei documenti, con le loro date e i loro collegamenti al documento precedente. Gli stati del flusso si calcolano da quali documenti esistono: niente colonna di stato da tenere allineata a mano.
- **Termini e solleciti** = una tabella di regole (evento di partenza, giorni, destinatari, modello di lettera, livello) e un registro degli invii. Le scadenze non si salvano: si calcolano dalla data dell'evento più i giorni della regola.
- **File**: un file una volta sola (impronta), più collegamenti a documenti e cantieri.
- **Fatturato per SOA o CPV**: si calcola dalle righe dei SAL e delle fatture con la categoria ereditata; una vista, non una tabella.

## Modulo gare

La gara diventa un documento del motore con i suoi lotti come righe: quando un lotto si vince, il contratto nasce dal lotto e ne eredita dati, categorie SOA/CPV e documenti, senza ricopiarli.&#32;

**Anagrafica.** Gara: stazione appaltante, piattaforma telematica, procedura, criterio (prezzo o offerta economicamente più vantaggiosa), CIG per lotto, CUP, importo a base, oneri della sicurezza, durata, scadenze (quesiti, sopralluogo, offerta, apertura buste), stato. Lotti come righe della gara, con le loro categorie SOA/CPV dalla tabella unica.

**I passi proposti.**

1. **Ricerca.** MondoAppalti: collegamento come il portale AGE, con le credenziali inserite da voi nel gestionale e conservate cifrate; il gestionale accede, cerca le gare e ne scarica i dati. Dati ufficiali di controllo dalla Banca dati nazionale dei contratti pubblici di ANAC, che pubblica open data e API sui CIG ([ANAC, ecosistema e-procurement](https://www.agid.gov.it/sites/default/files/repository_files/ecosistema_eprocurement_anac_2023-05-04.pdf)). Per ogni CIG il gestionale completa la gara con i dati pubblici di ANAC disponibili per quel CIG.
2. **Documentazione.** Bando, disciplinare, capitolato ed elaborati si scaricano dalla piattaforma della stazione appaltante (ognuna ha il suo accesso): il gestionale li archivia una volta sola sotto la gara e il lotto.
3. **Scheda di sintesi e requisiti.** Il programma legge il disciplinare e propone oggetto, durata, importi, scadenze, categorie, requisiti; il confronto con quello che abbiamo (attestazione SOA con categorie e classifiche, certificazioni, fatturato per categoria) lo fa il programma sui dati del gestionale: ✅ posseduto, ⚠️ con avvalimento o raggruppamento, ❌ mancante. Certificazioni, sistemi qualità e abilitazioni stanno nella scheda aziendale con campi espliciti (ente, numero, ambito, scadenza), così il confronto li legge direttamente.
4. **Decisione dei titolari.** Pulsante «Partecipiamo / Non partecipiamo» con motivo, come le autorizzazioni già in uso; la decisione apre o chiude il lavoro.
5. **Documentazione amministrativa.** Lista di controllo generata dal disciplinare (DGUE, dichiarazioni, garanzia provvisoria, contributo ANAC, sopralluogo, avvalimento…): ogni voce ha chi la prepara, la scadenza e lo stato; i documenti ricorrenti (visura, certificazioni, attestazione SOA) si prendono dall'archivio aziendale già nel gestionale invece di rifarli. Validazione dell'ufficio gare = approvazione della lista, poi del pacchetto finale.
6. **Offerta tecnica con Claude.** Un accesso personale per ogni collega (connettore con chiave propria), registrato e revocabile: legge solo i documenti della gara e l'archivio delle offerte, scrive solo le versioni dell'offerta; non modifica nient'altro, non vede il codice e non risponde a domande che non riguardano l'offerta. Archivio delle offerte tecniche nostre e dei concorrenti (quelle ottenute con l'accesso agli atti), con punteggi ottenuti, per riusare ciò che ha preso punti.
7. **Versioni.** Ogni bozza è una versione numerata con autore e data; la definitiva si blocca con l'impronta del file firmato inviato.

**Proposte per rendere il lavoro più veloce (confermate).**

- Calendario delle scadenze di tutte le gare aperte, con avvisi a chi ha voci aperte nella lista.
- Libreria di paragrafi riusabili (organizzazione, sicurezza, ambiente, mezzi), legati ai criteri di valutazione in cui hanno preso punti.
- A gara chiusa: esito, ribasso nostro e dell'aggiudicatario, punteggi, per stimare la soglia di convenienza nelle gare successive.

## Elenchi prezzi, capitolati e documentazione tecnica

Gli elenchi prezzi trovati nelle cartelle si caricano sull'accordo quadro solo quando l'abbinamento è certo; tutto il resto va in un elenco da controllare a mano, senza indovinare.

- **Abbinamento certo** = il file sta nella cartella del contratto (sezione D\_Contratto o A\_Gara) e il suo CIG o numero di contratto coincide con quello dell'accordo quadro nel gestionale. Servono tutte e due: se ne manca una, il file va nell'elenco da controllare a mano invece di essere collegato.
- **Voci**: codice, descrizione, unità di misura e prezzo dall'elenco; il ribasso d'asta resta sull'accordo quadro (oggi è già un campo del listino), come nella gestione attuale del gestionale, che non cambia.
- **Anagrafica articoli**: una voce che corrisponde a un articolo esistente (stesso codice o stessa descrizione e unità) si collega; le altre restano voci di elenco prezzi, senza creare articoli nuovi in automatico.
- **Capitolati e documentazione tecnica**: allegati all'accordo quadro nel motore dei documenti, un file una volta sola; gli attuativi li vedono dall'accordo quadro.
- **Formati**: Excel e CSV si leggono direttamente; i PDF con tabelle si leggono con un'estrazione che va controllata a campione prima di caricare; le scansioni solo con lettura del testo e verifica completa.

Da fare prima: l'indice dei file (sezione Spazio) dice quanti elenchi prezzi ci sono e in che formato; vi porto il conteggio prima di caricare.

## Campi aggiuntivi su accordo quadro, attuativo e ODL

Propongo di aggiungere sull'accordo quadro solo i dati che servono ai controlli, ai termini e ai requisiti; l'attuativo li eredita e ne ha di propri solo dove il contratto lo prevede. I campi calcolabili (riserve iscritte, importi contabilizzati, scadenze) non si salvano: si leggono dai documenti.

| Gruppo | Campi | Perché serve | Riferimento |
| --- | --- | --- | --- |
| Identificazione | CIG, CUP, repertorio, data di stipula, PEC della stazione appaltante, codice ufficio per la fattura elettronica | fatture, solleciti, tracciabilità | — |
| Qualificazione | categorie SOA (prevalente, scorporabili, con classifica e importo) e CPV, nella tabella unica | requisiti, fatturato per categoria, CEL | — |
| Economici | importo a base, ribasso, importo contrattuale, oneri della sicurezza, importo massimo dell'accordo quadro, anticipazione (percentuale) | controllo dei SAL e dei residui | anticipazione 20%, fino al 30% se previsto: art. 125 c. 1 |
| Pagamenti | termine di pagamento degli acconti (30 giorni o diverso fino a 60 se pattuito), modalità del SAL (importo o periodo), split payment | solleciti e interessi | art. 125 c. 2 e c. 5 |
| Tempi | termine di consegna, durata o data di ultimazione contrattuale, penale giornaliera e tetto | ritardi, penali | penali: art. 126 (da verificare il testo vigente) |
| Garanzie | garanzia definitiva (importo, scadenza, riduzioni), polizze, garanzia sulla rata di saldo | svincoli e scadenze | art. 117 (da verificare) |
| Revisione prezzi | clausola presente, indice di riferimento, soglia | richieste di revisione | art. 60 (da verificare il testo dopo il correttivo D.Lgs. 209/2024) |
| Figure | RUP, direttore dei lavori, coordinatore per la sicurezza in esecuzione, collaudatore, nostro capo cantiere | destinatari di lettere e avvisi | — |
| Chiusura | collaudo o certificato di regolare esecuzione | termini di chiusura | art. 116 |
| Subappalti | subappaltatori autorizzati con categoria e importo (dai contratti passivi già nel gestionale) | quota e requisiti | art. 119 |

Campi che **non** aggiungo perché si calcolano: importo contabilizzato, residuo, numero e importo delle riserve, giorni di ritardo, stato del contratto.

Deciso: più categorie SOA e più CPV sia sull'accordo quadro sia sull'attuativo, e l'attuativo può avere le sue. Sull'ODL e sulla riga del rapportino la proposta è la categoria prevalente dell'attuativo (o dell'accordo quadro); il back office sceglie tra quelle del suo attuativo.

## Flusso esecutivo: dal contratto al CEL

La sequenza che hai scritto è corretta nell'ordine; propongo di aggiungere tre passaggi previsti dal codice: le sospensioni e riprese, il certificato di ultimazione prima del conto finale e la rata di saldo dopo il collaudo o CRE. Il flusso parte quando si carica il contratto firmato.

**Sequenza proposta.**

1. Contratto firmato (attuativo o accordo quadro) → si accende il flusso.
2. Verbale di consegna lavori, firmato da direttore dei lavori ed esecutore (allegato II.14, art. 3). Avviso al capo cantiere se manca dopo N giorni dal contratto; poi all'ufficio contratti.
3. Durante i lavori: ordini di servizio, verbali di sospensione e ripresa, eventuali riserve (sezione Riserve).
4. SAL adottato dal direttore dei lavori, ricavato dal registro di contabilità (art. 125 c. 3). Nel gestionale: il back office genera il SAL dai rapportini e dai documenti precedenti, allega SAL, registro e libretto delle misure del committente e il programma li confronta (importi, prezzi unitari, quantità, SOA/CPV).
5. Certificato di pagamento del RUP, contestuale al SAL e comunque entro 7 giorni (art. 125 c. 5). L'autorizzazione a fatturare del committente, dove la usa, si allega qui.
6. Fattura: si può emettere già all'adozione del SAL, senza attendere il certificato (art. 125 c. 5). Pagamento entro 30 giorni dall'adozione del SAL, o fino a 60 se pattuito (art. 125 c. 2).
7. Certificato di ultimazione dei lavori, in contraddittorio (allegato II.14, art. 1).
8. Conto finale: l'esecutore lo firma entro il termine dato dal RUP, non oltre 30 giorni, e conferma le riserve; se non firma, è accettato (allegato II.14, art. 7 c. 3-4 e art. 12).
9. Collaudo entro 6 mesi dall'ultimazione, oppure certificato di regolare esecuzione dove ammesso (art. 116; allegato II.14, art. 13). Il collaudo è provvisorio e diventa definitivo dopo 2 anni (art. 116).
10. Rata di saldo: certificato di pagamento entro 7 giorni dal collaudo o CRE, pagamento entro 30 giorni (fino a 60 se pattuito) (art. 125 c. 7).
11. Certificato di esecuzione lavori (CEL) richiesto alla stazione appaltante per la qualificazione SOA (allegato II.12; il comunicato ANAC del 19 marzo 2025 va verificato).

**Solleciti.** Ogni passo ha una regola: evento che fa partire il conteggio, giorni, destinatari, modello di lettera. I livelli crescono (promemoria cortese, sollecito formale, messa in mora); le lettere sono modelli modificabili, approvati da chi segue i contratti prima del primo uso.

| Passo atteso | Termine di legge | Riferimento da citare |
| --- | --- | --- |
| Consegna dei lavori | dalla stipula, termini nell'allegato II.14 art. 3 (45 giorni per le amministrazioni statali) | allegato II.14, art. 3 c. 1 e c. 4 (recesso o indennizzo per ritardo) |
| SAL dopo il raggiungimento delle condizioni | il direttore accerta senza indugio; in mancanza lo comunica l'esecutore | art. 125 c. 3 |
| Certificato di pagamento | entro 7 giorni dal SAL | art. 125 c. 5 |
| Pagamento dell'acconto | 30 giorni dal SAL (fino a 60 se pattuito) | art. 125 c. 2 |
| Interessi per ritardo | dal giorno dopo la scadenza | art. 125 c. 9; D.Lgs. 231/2002 artt. 5 e 6 |
| Collaudo | entro 6 mesi dall'ultimazione | art. 116 |
| Rata di saldo | certificato entro 7 giorni, pagamento entro 30 | art. 125 c. 7 |

Fonti consultate l'8/12/2026: [art. 125](https://www.brocardi.it/nuovo-codice-appalti/art125.html), [art. 115](https://brocardi.it/nuovo-codice-appalti/dell-appalto/dell-esecuzione/art115.html), [art. 116](https://miolegale.it/codici/codice-contratti-pubblici/art-116/), [allegato II.14](https://www.codiceappalti.it/DLGS_36_2023/Allegato_II_14_Direzione_dei_lavori_e_direzione_dell%E2%80%99esecuzione_dei_contratti__Modalit%C3%A0_di_svolgimento_delle_attivit%C3%A0_della_fase_esecutiva__Collaudo_e_verifica_di_conformit%C3%A0_/12904). Prima dell'uso nelle lettere i testi vanno controllati su Normattiva.

**Controllo SOA/CPV.** La categoria arriva dal contratto all'ODL e al rapportino (senza ricopiarla); il back office la vede proposta e la cambia solo scegliendo tra quelle del contratto. Al SAL il programma confronta gli importi per categoria del SAL del committente con quelli del gestionale e segnala le differenze.

## Fatturato per SOA e CPV, documenti mancanti, aumento SOA

Il fatturato per categoria si calcola dai SAL e dalle fatture già nel gestionale, con la categoria ereditata dal contratto: nessuna tabella di totali da tenere allineata.

**Riepilogo per anno.** Una vista per anno × categoria SOA (o CPV) con l'importo; aprendo la cella si scende ad albero: contratto → attuativo → SAL o fattura → righe. Accanto a ogni importo, se c'è, il CEL che lo certifica. Excel per lo studio o la SOA.

**Documenti mancanti.** Per ogni contratto il programma confronta i documenti attesi dal flusso (contratto, consegna, SAL, certificati, ultimazione, conto finale, collaudo o CRE, CEL) con quelli presenti nel gestionale e nell'indice della cartella 150\_Cantieri. Risultato: un elenco per contratto e per committente, con chi deve recuperare cosa. I CEL mancanti sono i più importanti: senza CEL il lavoro non conta per la qualificazione.

**Modulo aumento SOA (proposta).**

1. Situazione attuale: attestazione in corso, categorie, classifiche, scadenze (triennale e quinquennale).
2. Simulazione: per ogni categoria, i lavori certificati da CEL nel periodo di riferimento e la classifica che permetterebbero; quanto manca per la classifica successiva.
3. Pacchetto per la SOA: elenco CEL, bilanci e documenti richiesti, generato dal gestionale.

Il periodo di riferimento, le percentuali e le regole di calcolo sono nell'allegato II.12 del codice: li verifico sul testo vigente prima di costruire la simulazione, e li faccio controllare a chi segue la qualificazione. Tutti i parametri restano modificabili in una tabella, senza toccare il codice del programma.

## Riserve

Le riserve diventano un tipo di documento collegato al contratto, al fatto che le origina e ai SAL su cui vengono iscritte e confermate; il programma prepara il testo e ricorda i termini, ma la riserva la firma e la iscrive sempre una persona.

**Cosa dice la norma (da tenere presente nel modulo).**

- Le riserve si iscrivono nei modi e nei termini dell'allegato II.14, a pena di decadenza (art. 115 c. 2).
- Vanno iscritte sul primo atto dell'appalto idoneo a riceverle dopo il fatto e, in ogni caso, anche nel registro di contabilità; devono essere specifiche e quantificate (allegato II.14, art. 7 c. 2).
- Alla firma del conto finale l'esecutore conferma le riserve già iscritte e non può aggiungerne di diverse (art. 7 c. 3).
- Il MIT, con il parere n. 4241 del 21/04/2026, ha chiarito che anche verbali e ordini di servizio possono essere il «primo atto idoneo»: una riserva scritta solo dopo, nel registro, può essere tardiva ([lavoripubblici.it](https://www.lavoripubblici.it/news/riserve-appalti-primo-atto-idoneo-registro-contabilita-mit-4241-2026-38126)).

**Archivio.** Per ogni riserva: contratto, fatto (data, descrizione, documenti), atto su cui è iscritta, importo quantificato, categoria (per esempio maggiori oneri da sospensione, prezzi nuovi, quantità contestate), SAL e registro su cui è riportata, conferma nel conto finale, esito (accordo bonario, riconosciuta, respinta). Le riserve già nelle cartelle si recuperano dall'indice dei documenti e si collegano ai SAL.

**Proposta automatica.** Il programma tiene sotto controllo gli eventi che di solito generano riserve, con regole parametrizzate:

- sospensioni oltre i termini, ritardi della stazione appaltante, ordini di servizio con lavorazioni non previste, differenze tra il SAL del committente e quello del gestionale;
- per ognuno prepara la bozza di riserva con fatto, riferimenti e quantificazione calcolata dai dati (giorni, costi orari, quantità) e la segnala al responsabile prima del primo atto utile;
- al SAL successivo e al conto finale ricorda l'iscrizione nel registro e la conferma.

I testi tipo vanno scritti con chi segue il contenzioso: il programma riempie i dati, non inventa motivazioni giuridiche.

## Dove serve l'intelligenza artificiale

L'intelligenza artificiale serve solo dove c'è da leggere testo libero; controlli, termini, calcoli e confronti li fa il programma con regole fisse. Come oggi: solo su pulsante, solo proposte, con il tasto informativo e nell'elenco delle funzioni IA.

| Dove | Cosa fa | Chi decide |
| --- | --- | --- |
| Scheda di sintesi della gara | legge bando e disciplinare e propone oggetto, importi, scadenze, requisiti, documenti richiesti | ufficio gare conferma campo per campo |
| Lista della documentazione amministrativa | propone le voci dal disciplinare | ufficio gare |
| Offerta tecnica | lavora Claude dei colleghi con l'accesso dedicato al gestionale | chi scrive l'offerta |
| Classificazione dei documenti della cartella 150 | propone sezione e contratto solo per i file che le regole sui nomi delle cartelle non riescono a collocare | back office |
| Lettura di SAL e registri in PDF | estrae righe, quantità e prezzi per il confronto con il gestionale | back office, a campione |

Non serve l'intelligenza artificiale per: requisiti SOA, termini e solleciti, fatturato per categoria, documenti mancanti, quantificazione delle riserve, abbinamento degli elenchi prezzi (solo corrispondenze certe).

## Fasi di lavoro e domande aperte

Propongo di partire dall'indice dei documenti, perché dice cosa c'è davvero e alimenta tutto il resto; ogni fase si chiude con la vostra verifica prima della successiva.

1. **Indice della cartella 150** (agente in sola lettura) + documenti mancanti per contratto.
2. **Tabelle SOA e CPV** + collegamento ai contratti + campi aggiuntivi su accordo quadro e attuativo.
3. **Flusso esecutivo** con termini e solleciti (lettere approvate da voi prima dell'uso).
4. **Riserve**: archivio e collegamento ai SAL, poi la proposta automatica.
5. **Fatturato per categoria** e simulazione aumento SOA.
6. **Elenchi prezzi e capitolati** sugli accordi quadro (solo corrispondenze certe).
7. **Modulo gare** e accesso per l'offerta tecnica.

**Domande aperte.**

- [ ] Deciso: 10 GB per i documenti caricati.
- [ ] Deciso: MondoAppalti con le nostre credenziali, senza referente. Si esplora il sito con l'accesso fatto da voi e si vede cosa offre (esportazioni, avvisi via email, pagine leggibili).
- [ ] Deciso: più SOA e più CPV per accordo quadro e per attuativo, anche diverse tra loro.
- [ ] Deciso: modelli di lettera e testi tipo delle riserve li approva l'amministratore delegato.
- [ ] Deciso: l'autorizzazione a fatturare la usa Autostrade per l'Italia ed è un documento, che si allega al SAL.
- [ ] Deciso: i parametri della qualificazione SOA li verifica l'amministratore delegato.

## Avanzamento

- **Fase 1, indice della cartella 150**: fatta (v263–v265). L'agente dedicato sul PC della control room legge la cartella di continuo fino alla fine della prima lettura, poi solo di notte.
- **Fase 2, SOA, CPV e dati del contratto**: fatta (v264). Proposte di SOA e CPV dai dati aperti di ANAC (v266); collegamento automatico ad ANAC in preparazione (PDND, richiesta ad ANAC, prova dal server).
- **Fase 3, flusso esecutivo**: fatta (v269); note operative con cosa resta da fare (v272). Fase 3b: passo 1 fatto (v274, eventi proposti dai nomi dei file); passi 2 e 3 in attesa delle risposte. Fase 4, riserve: passi 1 e 2 fatti (v274); passi 3 e 4 dopo le prime riserve inserite.

## Fase 3 — Flusso esecutivo: proposta da decidere

Ogni passo è un documento: o già nel gestionale (contabilità e SAL esistono già come documenti del motore, collegati ad accordo quadro e attuativo), o un tipo nuovo che si carica dal committente (verbali, certificati). Lo stato del contratto si legge da quali documenti ci sono, senza una colonna da tenere allineata. Le scadenze si calcolano dalla data dell'evento più i giorni della regola; i giorni del contratto (consegna, pagamento) si prendono dai dati del contratto d'appalto, altrimenti valgono quelli di legge.

**Passi, termini e solleciti proposti.** I giorni dei solleciti sono una mia proposta da decidere; i termini di legge vanno verificati sul testo vigente prima di usarli nelle lettere.

| Passo | Documento nel gestionale | Parte da | Termine | Sollecito proposto |
| --- | --- | --- | --- | --- |
| Consegna dei lavori | verbale di consegna (caricato) | stipula | giorni del contratto; altrimenti allegato II.14 art. 3 (45 giorni per le amministrazioni statali) | promemoria interno 15 giorni prima; sollecito alla stazione appaltante alla scadenza; diffida dopo 30 giorni (art. 3 c. 4: recesso o indennizzo) |
| Sospensioni e riprese | verbali (caricati) | evento | — | avviso interno per valutare la riserva (fase 4) |
| SAL | SAL generato dalla contabilità + SAL del committente allegato | raggiungimento dell'importo o del periodo del contratto | senza indugio (art. 125 c. 3) | avviso interno quando la contabilità raggiunge la soglia; comunicazione alla stazione appaltante dopo 15 giorni senza SAL |
| Certificato di pagamento | certificato (caricato) | adozione del SAL | 7 giorni (art. 125 c. 5) | sollecito al RUP il giorno 8 |
| Fattura | fattura a cliente (c'è già) | adozione del SAL | si può emettere subito (art. 125 c. 5) per questa per alcuni clienti ci vuole prima autorizzazione a fatturare disgiunta dal certificato di pagamento (tipo aspi) | avviso all'amministrazione |
| Pagamento | incasso (dalla contabilità) | adozione del SAL | 30 giorni, fino a 60 se pattuito (art. 125 c. 2) | sollecito il giorno dopo la scadenza; messa in mora con interessi dopo 30 giorni (art. 125 c. 9; D.Lgs. 231/2002) |
| Ultimazione | certificato di ultimazione (caricato) | fine lavori | — | fa partire collaudo e conto finale |
| Conto finale | conto finale (caricato) | data indicata dal RUP | firma entro il termine del RUP, al massimo 30 giorni (allegato II.14 art. 7 e 12) | promemoria interno subito: riserve da confermare |
| Collaudo o CRE | certificato (caricato) | ultimazione | 6 mesi (art. 116) | promemoria a 5 mesi; sollecito a 6 mesi |
| Rata di saldo | certificato e incasso | collaudo o CRE | certificato in 7 giorni, pagamento in 30 (art. 125 c. 7) | come il pagamento degli acconti |
| Svincolo delle garanzie | — | collaudo o CRE | art. 117 (da verificare) | avviso all'amministrazione |
| CEL | CEL (caricato) | collaudo o CRE | — | richiesta alla stazione appaltante; sollecito ogni 30 giorni finché non arriva |

**Decisioni da prendere insieme:**

1. **Livelli dei solleciti.** Proposta: tre livelli, cioè promemoria interno, sollecito formale e messa in mora. Il primo parte da solo; gli altri due il gestionale li prepara e una persona li invia. ok
2. **Invio.** Proposta: il gestionale prepara la PEC con il modello approvato e la persona la manda dal modulo PEC che c'è già, così resta nel registro. Nessun invio automatico verso la stazione appaltante. ok
3. **Destinatari interni.** Capo cantiere (dai dati del contratto), ufficio contratti, amministrazione per fatture e incassi: servono i nomi o i ruoli del gestionale. ok
4. **SAL.** Proposta: il SAL nasce dalla contabilità come oggi; il SAL del committente si allega e il programma confronta importi, quantità e categorie. ok
5. **Contratti già in corso.** Proposta: per gli attivi si inseriscono a mano le date degli ultimi eventi (consegna, ultimo SAL, ultimazione), così i termini partono subito. La ricostruzione dello storico dalla cartella 150 viene dopo, con l'indice completo.
6. **Modelli di lettera.** Io preparo le bozze con i riferimenti di legge; li approva l'amministratore delegato prima del primo uso. ok sempre modelli parametrizzati e modificabili
7. **Giorni.** Tutti i giorni della tabella restano modificabili in una tabella delle regole, senza toccare il programma.

devi prendere più dati possibili da documenti e inserirli negli adeguati campi del gestione. sempre massima attenzione a efficienza e correttezza db, no ridondanze, sicurezza...&#32;

## Fase 3: fatta (v269)

Come deciso sopra: eventi del contratto nella scheda di accordo quadro e attuativo, pagina «Scadenze dei contratti», tre livelli di solleciti, PEC preparata dal modello e inviata da una persona, modelli parametrizzati e modificabili che l'amministratore approva, giorni e destinatari modificabili. Per i clienti come Autostrade per l'Italia c'è il campo «serve l'autorizzazione a fatturare»: tra SAL e fattura compare quel passo, separato dal certificato di pagamento. Gli 11 modelli sono bozze da approvare.

## Fase 3b — Prendere i dati dai documenti: proposta da decidere

Obiettivo: riempire dai documenti della cartella 150 il maggior numero possibile di campi del gestionale (dati del contratto, SOA, eventi con le date, SAL e importi), invece di scriverli a mano. Sempre come proposte da confermare, con il documento di origine accanto. anche per quanto riguarda i cel perchè non li ho

**Passo 1, senza leggere il contenuto (subito).** Dall'indice: un file in L\_Verbali-Certificati che si chiama «verbale di consegna», «certificato di ultimazione», «CRE», «collaudo», «CEL», o in F\_Contabilità «SAL n. 5», «certificato di pagamento», diventa una proposta di evento collegata al file. La data si prende dal nome del file quando c'è (per esempio 26-02-04), altrimenti resta da scrivere. Nessun contenuto esce dall'ufficio.

**Passo 2, leggendo il testo dei documenti.** L'agente della control room legge il testo dei documenti che il gestionale gli chiede (PDF con testo, Word, Excel), solo delle sezioni scelte, e lo manda al gestionale. Il gestionale estrae con regole fisse quello che si riconosce con certezza: CIG, CUP, date, «SAL n.», importi, ribasso, giorni di consegna, penali. Dove il testo è libero (contratti, capitolati, verbali scritti a mano), su pulsante l'intelligenza artificiale propone i valori, citando la frase da cui li prende; senza la frase, nessuna proposta.

**Passo 3, le righe dei SAL.** Dai SAL in Excel o in PDF con tabelle si leggono voci, quantità e prezzi, per il confronto con la contabilità del gestionale e per il fatturato per categoria SOA.

**Efficienza e sicurezza:**

- Nel database vanno solo i valori estratti, nei campi che esistono già, con il collegamento al file di origine: non il testo dei documenti. Il testo resta il tempo che serve all'estrazione.
- Il testo esce dall'ufficio solo verso il gestionale (HTTPS, codice dell'agente) e, solo quando qualcuno preme il pulsante dell'intelligenza artificiale, verso Anthropic, come per le altre funzioni IA, nel registro delle chiamate.
- Le scansioni senza testo (immagini) non si leggono: compaiono in un elenco a parte.

**Decisioni da prendere:**

1. Passo 1 subito: va bene? si
2. Passo 2: va bene che il testo dei documenti delle sezioni scelte arrivi al gestionale? Quali sezioni per prime? Proposta: D\_Contratto (dati del contratto), L\_Verbali-Certificati (eventi), F\_Contabilità (SAL). si
3. Intelligenza artificiale sui documenti, solo su pulsante e con la frase citata: va bene? si
4. Le scansioni senza testo: si lasciano fuori, oppure si valuta in seguito un riconoscimento del testo (OCR)? si

## Fase 4 — Riserve: proposta da decidere

Obiettivo: non perdere nessuna riserva per un termine scaduto, e avere in un posto solo, per ogni contratto, fatti, importi, iscrizioni e esito. Il programma prepara e ricorda; la riserva la scrive, firma e iscrive sempre una persona.

**Passo 1 — Archivio delle riserve (subito dopo il vostro OK). ok tieni presente che il calcolo delle riserve come vedi nella cartella 150 molte volte riprende i dati da project e dovremo fare lo stesso con il nostro gestionale nuovo**

- Nella scheda dell'accordo quadro e dell'attuativo, riquadro «Riserve»: numero, fatto che la origina (data, descrizione, evento del flusso già registrato, per esempio la sospensione), categoria, atto su cui è iscritta per la prima volta, importo, stato.
- Ogni volta che la riserva viene riportata (registro di contabilità, SAL successivi, conto finale) si aggiunge una riga «iscrizione» con data, atto e importo aggiornato. L'importo attuale è quello dell'ultima iscrizione: nessun totale salvato due volte.
- Stati: bozza, iscritta, esplicata, confermata nel conto finale, in accordo bonario, riconosciuta (con l'importo riconosciuto), respinta, rinunciata.
- Documenti: si collegano i file dell'indice della cartella 150 (nessun file caricato), come per gli eventi.
- Pagina «Riserve dei contratti»: elenco di tutte le riserve con filtri, totale iscritto e riconosciuto per contratto e per categoria.

**Passo 2 — Termini e promemoria.** Nella pagina Scadenze dei contratti, insieme ai passi del flusso: ok

- esplicazione della riserva dopo la firma con riserva del registro;
- a ogni nuovo SAL, le riserve aperte da riportare nel registro;
- al conto finale, l'elenco delle riserve da confermare (dopo non se ne possono aggiungere);
- avviso quando le riserve iscritte superano la soglia dell'accordo bonario (tra il 5 e il 15 per cento dell'importo del contratto, art. 210).

Giorni e riferimenti sono parametri modificabili, come nella fase 3, da verificare sul testo vigente prima dell'uso.

**Passo 3 — Proposta automatica (dopo il passo 1).** Il programma guarda gli eventi già nel gestionale e propone una bozza di riserva, che il responsabile conferma o scarta:

- sospensione oltre un quarto della durata del contratto o oltre 6 mesi, oppure senza verbale di ripresa (dai verbali registrati);
- consegna dei lavori in ritardo rispetto ai termini;
- in seguito, differenze tra il SAL del committente e la contabilità del gestionale (servono le righe dei SAL, fase 3b passo 3).

La quantificazione proposta si calcola solo dai dati del gestionale (giorni, mezzi e persone assegnati al cantiere nel periodo, costi orari già caricati), con il dettaglio del calcolo accanto. Il testo si fa con i testi tipo approvati dall'amministratore delegato: il programma inserisce i dati, non scrive motivazioni giuridiche (perchè non moticazioni giuridiche?)

**Passo 4 — Riserve già nelle cartelle.** Dall'indice della cartella 150, i file con «riserv» nel nome (o nelle sezioni contabilità e verbali) diventano proposte da collegare al contratto. A lettura finita si vede quante sono.

**Database.** Due tabelle nuove: riserve e iscrizioni delle riserve. Fatti, SAL e conto finale sono gli eventi del flusso che ci sono già; i documenti sono quelli dell'indice; le categorie e i testi tipo sono parametri come i modelli di lettera. Nessun dato copiato.

**Intelligenza artificiale.** In questa fase nessuna. In seguito, solo su pulsante, potrebbe proporre la descrizione del fatto dai verbali letti nella fase 3b, citando la frase.

**Decisioni da prendere:**

1. Passi 1 e 2 subito: va bene? oko
2. Chi vede e chi modifica le riserve: propongo un permesso nuovo «Riserve», separato dai contratti, dato all'amministratore delegato, all'ufficio contratti e ai capi commessa che indicate voi. ok
3. Categorie iniziali: maggiori oneri per sospensione, ritardata consegna, lavorazioni non previste od ordini di servizio, nuovi prezzi, quantità contestate, ritardati pagamenti, altro. Da aggiungere o togliere? aggiungere
4. Testi tipo delle riserve: chi li scrive (legale o consulente del contenzioso)? Li approva l'amministratore delegato, come già deciso. ok
5. Quantificazione proposta dai costi di mezzi e persone del cantiere (passo 3): va bene come base da correggere a mano? ok
6. Ci sono riserve aperte oggi che volete inserire per prime? Mi dite i contratti e le carico io dalla cartella, con il vostro OK.

## Fase 4: passi 1 e 2 fatti (v274)

Con l'OK di Filippo (09/12/2026) ho preso le proposte come scritte sopra: permesso nuovo «Riserve dei contratti» (di base al titolare), categorie iniziali come elencate, quantificazione dai costi del cantiere come base per il passo 3. Restano aperte le domande 4 (chi scrive i testi tipo) e 6 (riserve aperte oggi da inserire per prime).

Aggiudicatari ANAC caricati (106 CIG). In 68 CIG IGSA non risulta tra gli aggiudicatari: in 21 c'è GSA - Gestione Servizi Ambientali, negli altri appalti di Intergeos, AVR, Consorzio 3 Emme, De Zottis e altri dove lavoriamo in subappalto o come consorziata. Deciso: GSA e Intergeos sono del gruppo (v275, elenco modificabile nella pagina Dati ANAC). Restano da verificare 43 contratti aggiudicati ad altri (Consorzio 3 Emme, AVR, De Zottis, Bigalli e altri).

## Fase 5 — Fatturato per SOA, CEL e aumento SOA: proposta da decidere

Obiettivo: sapere per ogni categoria SOA quanti lavori abbiamo eseguito e certificato, cosa manca per salire di classifica e quali documenti recuperare. Per la qualificazione contano i lavori certificati dai CEL, non il fatturato: per questo propongo di partire dai CEL.

**Passo 1 — Archivio dei CEL (subito dopo il vostro OK).**

- Il CEL è già un evento del flusso. Si aggiungono le sue righe: categoria SOA, classifica, importo eseguito, periodo (inizio e fine dei lavori) e quota nostra se il lavoro è in raggruppamento o consorzio. Il file resta quello della cartella 150.
- Dall'indice: i file con «CEL» o «certificato di esecuzione lavori» nel nome diventano proposte, come per gli altri eventi.
- Elenco dei contratti conclusi senza CEL registrato: è il documento più importante da recuperare (si chiede alla stazione appaltante, che lo emette sul portale ANAC).

**Passo 2 — Attestazione SOA attuale.** Una scheda aziendale: società di attestazione, numero, data di rilascio, scadenza triennale e quinquennale, categorie e classifiche possedute. Per ogni società del gruppo, se serve. Promemoria delle scadenze come per i contratti.

**Passo 3 — Riepilogo per anno e categoria.** Tabella anno × categoria SOA con due colonne:

- **certificato**: dalle righe dei CEL (quello che conta per la SOA);
- **contabilizzato**: dai SAL registrati negli eventi e dalla contabilità del gestionale, attribuito alla categoria del contratto (solo indicativo).

Aprendo una cella si scende al contratto e al CEL o SAL. Esportazione in Excel per lo studio o la SOA.

**Passo 4 — Simulazione dell'aumento di classifica.** Per ogni categoria: lavori certificati nel periodo di riferimento, classifica che permettono, quanto manca alla successiva. Le regole (periodo, percentuali, lavori di punta) sono nell'allegato II.12 del codice: le verifico sul testo vigente e le fate controllare a chi segue la qualificazione; restano parametri modificabili. Poi il pacchetto per la SOA (elenco CEL, documenti).

**Database.** Una tabella per le righe del CEL (collegata all'evento CEL e alle categorie SOA), una per l'attestazione e le sue categorie. I totali non si salvano: si calcolano.

**Intelligenza artificiale.** Nessuna nei passi 1–4. In seguito, con la fase 3b, la lettura del CEL in PDF potrebbe proporre le righe, citando il testo.

**Decisioni da prendere:**

1. Partire dai CEL (passo 1) e dall'attestazione (passo 2): va bene? ok
2. Chi inserisce i CEL e l'attestazione (ufficio gare, ufficio contratti)? Avete un elenco dei CEL già in mano (Excel, cartella)? Se sì, lo carico io. no devi leggere tutto dalla cartella 150
3. Attestazione: una sola (IGSA) o anche GSA e Intergeos? una sola ti carico subito dopo le soa
4. Lavori in consorzio (per esempio Consorzio 3 Emme): siamo consorziata esecutrice? In quel caso il CEL va registrato con la nostra quota. si
5. Il «contabilizzato» del passo 3: basta la categoria prevalente del contratto, oppure va ripartito tra le categorie in proporzione agli importi del bando? ripartito

Dopo la fase 5 restano: riserve passo 3 (proposta automatica), fase 3b passi 2 e 3 (lettura dei documenti, quando decidete), elenchi prezzi, modulo gare. rpocedi

## Fase 5: passi 1–3 fatti (v276)

- Attestazione n. 58776/17/00 del 27/03/2025 caricata dai PDF (la 56443AL/17/00 come storico), con scadenze e promemoria.
- CEL: righe per categoria con quota nostra; elenco dei contratti conclusi senza CEL; riepilogo per anno e categoria (certificato dai CEL, contabilizzato dai SAL ripartito sugli importi del bando, come deciso).
- Consorzio Stabile 3 Emme tra le società del gruppo (consorziata esecutrice).
- Categorie delle riserve modificabili dall'amministratore: dite quali aggiungere, oppure aggiungetele voi.
- Passo 4 (simulazione dell'aumento di classifica): dopo la verifica delle regole dell'allegato II.12.

## Prossimo passo: lettura dei documenti (fase 3b, passi 2 e 3)

Deciso: sì al testo delle sezioni D\_Contratto, L\_Verbali-Certificati e F\_Contabilità verso il gestionale, sì all'IA su pulsante con la frase citata, sì a valutare l'OCR. In più i CEL (non li avete: vanno letti dalla cartella 150) e le tabelle delle riserve, che spesso riprendono i dati da Project: il gestionale deve fare lo stesso con i propri dati (costi orari, presenze, mezzi).

Serve un aggiornamento dell'agente sul PC della control room (versione 1.7): legge il testo dei file che il gestionale gli chiede, solo di quelle sezioni, e lo manda cifrato al gestionale, che estrae i valori e li propone. Nel database restano solo i valori estratti con il collegamento al file.

## Fase 3b, passi 2 e 3: fatti (v277)

- Agente 1.7 per il PC della control room: legge il testo delle sezioni D, L, F (e I\_ dei verbali) dei contratti collegati; PDF, .p7m, .docx, .xlsx; scansioni con l'OCR di Windows (nessun programma installato). Da reinstallare con il pacchetto di Archivio cartella 150 → Scansione.
- Proposte con la frase del documento nella scheda del contratto («Dati letti dai documenti»): eventi con data, numero e importo, righe del CEL, CIG e CUP mancanti, campi del contratto, riserve. Niente si scrive senza «Usa».
- IA su pulsante per un file: ogni valore deve avere la frase esatta, che il programma ritrova nel testo.
- Il testo resta 45 giorni, poi si cancella; resta l'esito.

Prossimi passi: le tabelle delle riserve lette dai documenti, confrontate con i dati del gestionale (riserve passo 3); simulazione dell'aumento di classifica SOA (fase 5 passo 4); elenchi prezzi; modulo gare.

## Fase 5 passo 4 e riserve passo 3: fatti (v278)

- Simulazione dell'aumento di classifica con le regole dell'allegato II.12 verificate sul testo (art. 21: 15 anni; art. 18 c. 9: 90% e lavori di punta 40/55/65%; art. 18 c. 6: cifra d'affari 100%), modificabili. Da far controllare a chi segue la qualificazione.
- Bozze di riserva dalle sospensioni (calcolo dell'allegato II.14 art. 8 c. 2, soglie dell'art. 121 c. 5) e dalla consegna in ritardo.
- Correzione: i 15 giorni per esplicare la riserva valgono per i contratti con il codice 2016; con il D.Lgs. 36/2023 la riserva va quantificata già all'iscrizione.

Da fare: indicare il tasso degli interessi di mora del semestre (Riserve → Giorni e soglie). Restano: elenchi prezzi (dopo la lettura dei documenti) e modulo gare (da discutere).
