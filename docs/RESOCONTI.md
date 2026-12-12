# Resoconti delle versioni

Per ogni rilascio, il resoconto inviato a Filippo che spiega cosa è stato fatto (il più recente in alto). I dettagli tecnici sono in [SVILUPPI.md](SVILUPPI.md), il piano della riorganizzazione del database in [RIORGANIZZAZIONE_DB.md](RIORGANIZZAZIONE_DB.md).

## v371 — 12/12/2026 — Revisione: Documenti a pagine, Fornitori e Articoli più leggeri

- **Documenti:** la pagina riceve 200 documenti alla volta invece di tutti i 27.099. I dati mandati scendono da circa 14 MB a circa 270 KB. Filtri, ricerca e ordinamento li fa il server con le stesse regole di visibilità; i riquadri (scaduti, in scadenza, senza categoria) contano sempre tutti i documenti. In fondo all'elenco «Precedenti / Successivi». L'esportazione in Excel prende tutti i documenti filtrati. L'elenco degli oggetti da collegare si carica solo aprendo «Modifica» o «Nuovo».
- **Tipi e categorie dei documenti:** non scarica più i documenti, solo le categorie.
- **Fornitori:** la pagina non riceve più gli articoli: da circa 12 MB a circa 1 MB.
- **Articoli:** l'elenco porta solo i campi dell'elenco (circa 6,4 MB invece di 12); prezzi, ultimi acquisti, dati di Project, divisioni e caratteristiche della barriera si caricano all'apertura della scheda. Il prossimo passo è l'elenco degli articoli a pagine, come per i documenti.
- Tutte le 129 pagine aperte senza errori nuovi.

## v370 — 12/12/2026 — Revisione: tipi dei fornitori in tabella, archivio con chiave esterna

- **Tipi dei fornitori:** non più una lista di numeri dentro un campo, ma una tabella di collegamento (fornitore, tipo) con chiavi esterne vere: un tipo che non esiste non si può più assegnare e un tipo usato non si può cancellare. Elenchi, ricerca dei fornitori per tipo (pernotti) e controllo di integrità leggono la nuova tabella.
- **Categorie dei fornitori:** restano un testo libero (non sono codici di una tabella): trasformarle vorrebbe dire inventare un elenco.
- **Archivio:** le cartelle principali hanno il padre vuoto invece di 0; il database ora rifiuta cartelle appese a un padre che non esiste e la cancellazione di una cartella che ne contiene altre, e continua a impedire due cartelle principali con lo stesso nome.
- **Configurazione dei documenti** (tipi che evadono, evasione libera, causali): resta com'è, perché il motore documenti e molte migrazioni la usano così; al suo posto c'è un controllo di integrità che segnala codici di tipi o causali inesistenti. In produzione: nessun problema.
- Tutte le 129 pagine aperte senza errori nuovi.

## v369 — 12/12/2026 — Revisione: campi obsoleti, immatricolazione, controllo dei collegamenti

- **Campi obsoleti tolti** (approvati nella revisione): ore motore dei movimenti del gasolio, «BAW mezzi» degli accordi quadro e degli attuativi, anno di acquisto dei mezzi (c'è la data di acquisto), riferimento ai vecchi tipi di allegato delle categorie dei documenti. Si tolgono solo se vuoti; in produzione lo erano.
- **Immatricolazione dei mezzi:** ora è una data vera (prima era testo). I testi «gg/mm/aaaa» sono diventati date; un testo che non fosse una data intera sarebbe finito nelle note del mezzo, senza inventare il giorno. L'anno di immatricolazione resta per i mezzi di cui si sa solo l'anno; quando c'è la data l'anno si ricava da lei e il database impedisce che siano diversi.
- **Controllo dei collegamenti** nel controllo di integrità: file allegati, contatti e costi che puntano a qualcosa che non esiste più; un tipo di allegato nuovo senza regola viene segnalato. In produzione: nessun problema.
- Tutte le 129 pagine aperte senza errori nuovi.

## v368 — 12/12/2026 — Revisione del programma: primi interventi

- Revisione completa di codice e database come programmatore esterno: il resoconto con le proposte da decidere è in docs/progetti/REVISIONE_2026-12-12.md (e in Claude Docs).
- Tolti 8 indici doppi (rallentavano solo le scritture) e 18 funzioni mai chiamate (15 PHP, 3 JavaScript).
- Tutte le 129 pagine aperte senza errori nuovi; controlli di integrità invariati.
- Nessun dato toccato. Le proposte che cambiano dati (campi obsoleti, archivio, date, liste nei campi, caricamento a pagine) aspettano l'ok.

## v367 — 12/12/2026 — Articoli simili e sostituzione con ritorno indietro

- **Dove:** Magazzino › Indizi sugli articoli, nuovo riquadro «🔁 Articoli simili» tra la ricerca in rete e il riconoscimento.
- **Ricerca:** la fa il programma, senza IA, sugli articoli di magazzino in uso. Sono simili se hanno lo stesso codice (descrizione o nota non ripetuta) oppure gli stessi numeri e parole quasi uguali (soglia modificabile, di partenza 0,85). Non sono simili se cambiano colore, lato, posizione, taglia, «con/senza», misure o se ognuno ha un codice suo; la prima parola (cosa è) deve essere la stessa. Sulla copia di prova: 32 gruppi su 5.792 articoli.
- **Albero:** in cima l'articolo più usato da tenere (se ne può scegliere un altro), sotto i simili con il motivo. «Non è simile» toglie la coppia per sempre.
- **Sostituisci:** prima una simulazione esatta (tutto fatto e poi annullato) con righe per tabella, righe già presenti sull'articolo tenuto, giacenza da spostare e blocchi. Alla conferma:
  - documenti in bozza e RdA aperte, listini, fornitori e codici, indizi, materiali delle squadre, budget e segnaletica passano all'articolo tenuto;
  - la giacenza si sposta luogo per luogo con movimenti di sostituzione;
  - documenti chiusi, movimenti e prezzi restano come sono, ma prezzi, storico e acquisti si leggono sull'articolo tenuto; le nuove evasioni e i nuovi movimenti usano l'articolo tenuto;
  - il vecchio codice diventa un codice letto del tenuto (etichette e ricerche lo trovano);
  - il vecchio diventa «non in uso» e Project non lo rimette in uso.
- **Blocchi:** unità di misura diverse, uno movimenta e l'altro no, inventario aperto, codici punzonati, articolo già sostituito o che ha già preso il posto di altri, tabelle nuove non ancora classificate.
- **Storico e annulla:** ogni riga cambiata è registrata; «Annulla» rimette tutto com'era (provato: dati identici a prima) e si rifiuta se nel frattempo quelle righe sono cambiate.
- **Tabelle future:** le tabelle collegate agli articoli si leggono dal database; una tabella nuova senza regola blocca la sostituzione e compare nel controllo di integrità.
- «Attivo» degli articoli si chiama ora «In uso / non in uso».
- Elenco «Da nascondere in Project» per gli articoli sostituiti ancora visibili lì.

## v366 — 12/12/2026 — Note di Project negli articoli e nella ricerca in rete

- **Note da Project:** la nota dell'articolo di Project (magart, campo NOTE) entra nel campo «note» dell'articolo del gestionale, solo dove è vuoto (573 articoli nella copia di prova). D'ora in poi anche l'importazione da Project la porta, senza sovrascrivere una nota scritta nel gestionale.
- **Selezione degli articoli da cercare:** il programma legge anche la nota. Esempi: «COD. BULDAZAUTN030000PF», «Cod. Marcegaglia 59300432», «COD. DETAS: 5000020016». Nell'elenco si vede la nota sotto la descrizione e il motivo dice «nelle note».
- **Note sbagliate:** una nota identica su 3 o più articoli con descrizioni diverse non si usa per decidere (per esempio «MS170.178.190.192 cod 30050083405» su 38 articoli). Sono elencate nel riquadro, sotto «Note uguali su più articoli», per correggerle.
- **Sigle che non identificano:** non contano più le norme (EN12352, UNI EN1461), i profilati (HEA180), i numeri di cespite e di certificato.
- **Ricerca in rete:** la nota va all'IA come «nota interna, può contenere errori»; un codice nella nota viene controllato nella pagina come quelli della descrizione.
- Il campo «marca» di Project è una categoria (saldatrice, automezzi…), non la marca del produttore: non si usa.

## v365 — 12/12/2026 — Ricerca in rete: prima l'elenco, poi l'avvio

- Il pulsante «Avvia» diventa «Mostra gli articoli». Si vede l'elenco esatto degli articoli che verranno cercati, in ordine, con le righe del 2026 e il motivo per cui sono da cercare.
- «Togli» su una riga segna l'articolo come generico (scelta a mano): non viene più proposto.
- La ricerca parte solo con «Avvia la ricerca su questi N» e cerca esattamente quegli articoli. Se la si ferma, l'elenco resta con quelli non ancora cercati.
- Anche nel gruppo «codice del costruttore» gli articoli segnati a mano come generici non vengono più presi.

## v364 — 12/12/2026 — Articoli da cercare, proposte e schede sul codice del fornitore

- **Classe dell'articolo:** ogni articolo è «identificabile» (ha marca, modello, codice del produttore o del fornitore, sigla precisa) oppure «generico». Il programma li classifica da solo, senza IA (13.596 articoli in circa 2 secondi); si corregge a mano con un clic nell'elenco e la scelta manuale resta.
- **Elenco dei più movimentati del 2026:** dal più al meno movimentato, con classe, motivo ed esito della ricerca. «Avvia» cerca solo gli identificabili non ancora cercati.
- **Marche riconosciute:** elenco modificabile nel riquadro (di partenza le marche del portale Maurelli). Più marche ci sono, più articoli risultano identificabili.
- **Cosa raccoglie la ricerca:** oltre a marca, codice e foto, i codici dei fornitori già in anagrafica, la scheda tecnica e la scheda di sicurezza (con la revisione). Il programma verifica che il link sia tra i risultati o nella pagina e che il file sia un PDF vero.
- **Proposte:** nuova tabella nel riquadro. Per ogni proposta si sceglie dove allegarla (articolo o un suo codice fornitore), poi «Applica» o «Scarta». Solo la scheda tecnica di un risultato certo va da sola sull'articolo; la scheda di sicurezza è sempre una proposta.
- **Schede sul codice del fornitore:** nell'articolo, sotto ogni fornitore, si allegano scheda tecnica e scheda di sicurezza di quel codice. Serve per gli articoli generici, dove ogni fornitore ha un prodotto diverso. Al ricevimento conta anche la scheda di sicurezza del fornitore. Una riga fornitore con schede non si può togliere.
- Il salvataggio dell'articolo ora mantiene le righe fornitore (prima le riscriveva).

## v363 — 12/12/2026 — Ricerca in rete: i 100 articoli più movimentati del 2026

- Nel riquadro «🌐 Ricerca in rete degli articoli» si sceglie il gruppo. Di partenza è «i 100 più movimentati nel 2026»; l'altro gruppo resta quello degli articoli con il codice del costruttore.
- **Come si contano:** righe dei documenti d'acquisto del 2026 (Project e gestionale), solo articoli attivi di magazzino e d'inventario, esclusi servizi e voci contabili.
- L'elenco dei 100 si vede nel riquadro, con le righe del 2026 e il segno degli articoli già cercati.
- **Articoli senza codice del costruttore:** la ricerca parte dalla descrizione, con marca e modello se ci sono. L'esito non è mai «certo»: va in coda da validare solo se la pagina ha una foto e le descrizioni hanno parole in comune.

## v362 — 12/12/2026 — Ricerca in rete degli articoli (prova su 100)

- In **Magazzino › Indizi sugli articoli** c'è il nuovo riquadro «🌐 Ricerca in rete degli articoli». Si sceglie quanti articoli cercare (proposta: 100) e si preme «Avvia», «Ferma» per interrompere.
- **Quali articoli:** quelli con il codice del costruttore nella descrizione (2.287), uno alla volta, mai cercati prima.
- **Cosa fa:** l'IA con la ricerca web trova la pagina del prodotto, con marca, codice del produttore, descrizione e foto. Poi il programma controlla da solo che:
  - la pagina sia tra i risultati della ricerca;
  - la pagina contenga davvero il codice;
  - il codice sia quello della descrizione;
  - le descrizioni abbiano parole in comune;
  - la foto sia di quella pagina.

  Scarica solo da indirizzi pubblici.
- **Esiti:**
  - certo: tutti i controlli tornano; indizio validato subito, con il codice del produttore sull'articolo e la foto di riferimento per il riconoscimento in inventario;
  - probabile: l'indizio va in coda «da validare» all'ufficio tecnico, nello stesso riquadro sotto;
  - non trovato.
- Il riquadro mostra quanti articoli sono stati cercati, gli esiti, il costo totale e per articolo, le ultime ricerche con la pagina, la foto e i controlli.
- **Fornitore:** come deciso, marca e codice del produttore, nessun fornitore nuovo dalla rete. I fornitori in anagrafica si collegano dal loro listino (Maurelli).
- Nuovo punto in Amministrazione › Intelligenza artificiale: «Ricerca in rete degli articoli» (modello Sonnet, limite di spesa del mese già esistente).

## v361 — 12/12/2026 — Maurelli: disponibilità nelle richieste d'acquisto, foto, 25 articoli abbinati

- **Disponibilità nella richiesta d'acquisto:** sotto ogni riga con un codice Maurelli (articolo abbinato, oppure riga scelta con 🏷️) compaiono codice, disponibilità, prezzo netto e data e ora della lettura. Il pulsante «🏷️ Aggiorna disponibilità e prezzi dai portali» le rilegge subito.
- **Giro automatico:** ogni ora il cron rilegge 15 articoli abbinati (parametro «Portali dei fornitori: codici riletti a ogni giro»), i più vecchi per primi, senza appesantire il portale.
- **Foto:** quando legge un codice, se il portale ha la foto e l'articolo è abbinato, la salva come foto di riferimento dell'articolo, la stessa usata dal riconoscimento nell'app. Lo fa una volta sola per articolo e codice.
  - Si scaricano solo le foto su internet, per esempio quelle di Inforicambi.
  - Molte foto Maurelli sono su un indirizzo della loro rete interna (192.168…): non sono raggiungibili e il programma non le chiede, per sicurezza.
- **Abbinamenti certi:** 25 articoli hanno ora il codice Maurelli, 5 già collegati a Maurelli e 20 nuovi. Il criterio:
  - un codice del costruttore nella descrizione («COD …», con almeno 4 cifre);
  - uguale a un solo codice del listino, anche dopo il prefisso della marca;
  - almeno una parola in comune nelle descrizioni;
  - codice non già usato da un altro articolo.

  Sono quasi tutti filtri Mann (aria, olio, carburante, abitacolo), più un cantonale Aaister. Scartati: 5 con il codice nel listino ma descrizioni diverse, 1.896 con un codice che nel listino non c'è, 361 senza codice nella descrizione.

## v360 — 12/12/2026 — Portali dei fornitori: «Prova il collegamento» salva prima la scheda

- Correzione dopo la prima prova di Filippo. «Prova il collegamento» usava i dati salvati, non quelli appena scritti: con «collegamento acceso» spuntato ma non salvato, rispondeva «collegamento spento». Ora salva la scheda e poi prova.

## v359 — 12/12/2026 — Portali dei fornitori: Maurelli (sola lettura)

- Nuova pagina **Acquisti › Portali dei fornitori**, la stessa in tutte le divisioni. Maurelli è già configurato, con il collegamento spento.
- **Collegamento** (indirizzi letti nella verifica di oggi nel portale, con te collegato):
  - accesso con utente e password; la password resta cifrata e non si rivede;
  - «Prova il collegamento» legge dal profilo i dati del cliente e le marche del listino: oggi sono 12 (Aaister, DAF, Haldex, Knorr-Bremse, Koegel, Wabco, Mann-Filter, Mercedes, Volvo, Aspock, BPW, Iveco), non 40 come avevo scritto;
  - limite di chiamate al minuto e registro di ogni chiamata.
- **Listino per marca:** «Scarica» oppure «Scarica tutte le marche», in alternativa il caricamento del CSV del «Download Listino». Ogni marca si sostituisce a ogni scaricamento. Le righe con prezzo 0 restano, senza prezzo.
- **Prezzo netto e disponibilità dal vivo**, per codice: il portale dà direttamente il vostro prezzo netto. Valgono 24 ore (parametro), poi si rileggono.
- **Abbinamento agli articoli:** il codice Maurelli va nell'articolo, nei codici del fornitore. Si abbina dalla ricerca scrivendo il codice dell'articolo, oppure con «Proponi abbinamenti»: cerca nelle descrizioni degli articoli già collegati a Maurelli il codice del costruttore («COD 504006261») e lo confronta con il listino.
- **Listini ricostruiti:** i prezzi netti letti per gli articoli abbinati entrano nello storico come «Portale del fornitore». Valgono quindi per l'avviso «un altro fornitore vende a meno» e per i prezzi proposti nelle offerte della richiesta d'acquisto.
- **Nella richiesta d'acquisto:** il pulsante 🏷️ nella riga cerca nei listini. Se l'articolo è abbinato, la riga prende l'articolo; altrimenti prende codice e descrizione Maurelli, con la nota.
- Nessun invio di ordini. Il gestionale chiama solo indirizzi di lettura: accesso, profilo, marche, listino, disponibilità.
- In produzione i controlli di integrità restano 110 (2 controlli nuovi).

## v358 — 12/12/2026 — Officina: mezzi in manutenzione (posizione e ritiro) e solleciti a livelli

- Nuova pagina **Mezzi e logistica › Officina: mezzi in manutenzione**, con tre schede.
- **Elenco:** per ogni ordine di lavoro aperto mostra:
  - la fase e da quando;
  - il ritiro previsto, con le volte in cui è stato spostato;
  - la posizione del mezzo;
  - cosa è fermo, da quanti giorni e il livello di sollecito.

  Filtri: officina, posizione, «in uscita a breve», «con solleciti».
- **Posizione:** l'ultima posizione nota del localizzatore (Record, già scaricata dal giro esistente; la pagina non fa chiamate esterne) è confrontata con l'officina dove il mezzo dovrebbe essere. Gli esiti possibili sono:
  - coerente: entro il raggio, oppure entro 5 km in prova su strada;
  - lontano;
  - in trasferimento;
  - da consegnare;
  - rientrato;
  - non verificabile: mezzo senza localizzatore, posizione più vecchia di 24 ore o officina senza coordinate.

  I due valori sono parametri. **Le due officine interne non hanno ancora le coordinate:** finché non le inserisci, i loro mezzi risultano non verificabili.
- **Mappa:** officine con il raggio e mezzi colorati secondo l'esito.
- **Solleciti** (la tabella approvata), modificabili nella scheda «Solleciti» per livello, giorni, ruoli e canale:
  - ritiro a breve: capo officina e, per l'esterna, acquisti;
  - ritiro in ritardo: capo officina, poi direzione;
  - preventivi non arrivati: acquisti, capo officina, direzione;
  - preventivi arrivati ma autorizzazione non chiesta: capo officina, acquisti, direzione;
  - autorizzazione ferma: titolari, poi direzione;
  - ordine all'officina non confermato: acquisti, capo officina, direzione.

  **I giorni (7; 1 e 8; 3, 5 e 7; 2 e 4; 2, 4 e 6) sono una proposta da confermare.** Il canale di partenza è l'avviso nel gestionale; l'email si accende livello per livello. Il giro parte una volta al giorno dal cron e ogni avviso parte una sola volta. Se la data di ritiro cambia o la richiesta ricomincia, i solleciti ripartono.
- **Un solo ordine di lavoro aperto per mezzo:** un secondo ordine per lo stesso mezzo viene rifiutato, e un nuovo controllo di integrità lo segnala.
- In produzione i controlli di integrità restano 110.

## v357 — 12/12/2026 — Officina esterna: consegna, ritiro e collaudo; ricambi del magazzino all'officina (app 1.37.0)

- **Documento «Consegna e ritiro del mezzo» (CRM)** per l'officina esterna, in tre tipi:
  - **consegna**, possibile con l'ordine all'officina confermato oppure con il mezzo in garanzia presso quell'officina;
  - **ritiro**;
  - **collaudo al rientro**, con esito superato o non superato; se non superato serve la nota.

  Ogni documento ha data e ora, km e ore (entrano nelle letture, con il controllo della sequenza), carburante, dotazioni a bordo, foto guidate, la firma dell'autista e la persona dell'officina. Registra anche la posizione del telefono e l'ultima posizione del mezzo nota da Record al momento della firma, come prova; in quel momento non parte nessuna chiamata verso l'esterno.
- **Dall'app** (nuovo pulsante «🚚 Consegna e ritiro in officina»): l'autista vede i mezzi della sede da consegnare o da ritirare, scatta le foto richieste, segna le dotazioni e firma. Funziona anche senza rete. Il pulsante compare per capo officina e meccanico; si può dare ad altri ruoli in Ruoli e permessi.
- **Dal gestionale** lo stesso documento si registra dalla scheda dell'ordine di lavoro, con le foto caricate e la firma sullo schermo.
- **Nulla si cancella:** un documento sbagliato si annulla con il motivo, e anche la sua lettura risulta annullata. Si annulla dall'ultimo all'indietro: prima il collaudo, poi il ritiro, poi la consegna.
- **Chiusura dell'ordine esterno:** serve il ritiro e, con il nuovo parametro «Collaudo al rientro obbligatorio» (acceso), il collaudo superato. L'ordine non si annulla se ci sono documenti di consegna o di ritiro.
- **Fasi dell'ordine:** all'officina esterna, ritirato, collaudato, collaudo non superato.
- **Foto e dotazioni richieste** si modificano nella pagina «Officina: tempario». Di partenza ci sono quelle del documento: quattro lati, quadro, danni; estintore, cassetta, triangolo, chiavi.
- **Ricambi del nostro magazzino per l'officina esterna** (la proposta approvata): per la richiesta d'acquisto dell'officina esterna la verifica del magazzino non crea più la lista di prelievo. Nella scheda dell'ordine, «Consegna i ricambi all'officina» crea il documento RO: i ricambi escono dal magazzino dell'officina della sede e vanno sul mezzo, e le righe della richiesta risultano evase.
- **5 nuovi controlli di integrità.** In produzione il totale resta 110.

## v356 — 12/12/2026 — Officina esterna: preventivi con la richiesta d'acquisto

- **Preventivi delle officine esterne** con la richiesta d'acquisto (RdA) collegata all'ordine di lavoro, come deciso: nessun documento nuovo. Nella scheda dell'ordine esterno, con le lavorazioni previste, il pulsante «Chiedi i preventivi» crea la RdA. Le lavorazioni diventano righe «a corpo», i ricambi si aggiungono nella richiesta. Finché la RdA è in bozza, il pulsante riallinea le lavorazioni senza toccare i ricambi.
- **Flusso «Officina esterna»**, modificabile in Amministrazione › Flussi autorizzativi:
  1. il capo officina chiede i preventivi;
  2. il magazzino verifica **solo i ricambi** (le lavorazioni passano da sole agli acquisti; senza ricambi la verifica si salta);
  3. l'ufficio acquisti scrive per ogni officina importo e **ore** di ogni lavorazione;
  4. **una sola autorizzazione dei titolari, sempre, senza soglia**.
- **Confronto con il tempario** nella RdA, visibile anche a chi non vede i prezzi. Per ogni lavorazione mostra:
  - le ore del tempario;
  - le ore vere dei nostri meccanici (media, minimo, massimo);
  - le ore dei preventivi esterni già autorizzati;
  - l'offerta scelta e lo scostamento.

  Oltre il 20% (nuovo parametro «Scostamento ammesso dal tempario nei preventivi esterni») la riga è evidenziata e lo scostamento è scritto nella richiesta di autorizzazione. Senza le ore offerte non si chiede l'autorizzazione.
- **Ordine all'officina** generato dalla RdA autorizzata: va sul mezzo, non in magazzino. Non si conferma se il fornitore non è quello dell'officina indicata nell'ordine di lavoro: prima si cambia l'officina nell'ordine. La fattura lo evade come sempre.
- **Fasi dell'ordine di lavoro**, calcolate dai documenti: preventivi esterni, in autorizzazione, autorizzato, ordinato all'officina.
- **Blocchi sull'ordine di lavoro:**
  - non si annulla con un ordine all'officina confermato;
  - non si annulla né si chiude con la richiesta dei preventivi ancora in corso;
  - mezzo e officina non si cambiano quando non è più coerente.
- **5 nuovi controlli di integrità.** In produzione il totale resta 110 (i 4 mezzi da sistemare in Project più i controlli già noti).
- **Errore corretto (presente dalla v256):** nella scheda di una richiesta d'acquisto con articoli già comprati in passato non comparivano i pulsanti delle azioni. Il prezzo dello storico sovrascriveva l'utente. Ora i pulsanti compaiono sempre.

## v355 — 12/12/2026 — Officina nell'app «IGSA lavoro» (app 1.36.0) e pagina del tempario

- Nell'app che c'è già, nuovo pulsante **🔧 Officina** per i ruoli Meccanico e Capo officina (funzione «App IGSA lavoro: officina» in Ruoli e permessi). Il meccanico entra solo dall'app, come l'operaio.
- Il meccanico vede gli ordini di lavoro aperti della sua sede: mezzo, lavoro richiesto, segnalazioni, lavorazioni previste con le ore fatte sul budget, interventi già registrati.
- **Registra intervento:** chi ha lavorato e quante ore (lui stesso già proposto), lavorazioni con le ore (quelle previste già in elenco), ricambi dal magazzino della sede con la disponibilità, km e ore motore, note, foto. Gli stessi controlli del gestionale (ore, budget, giacenza, letture). Senza rete resta in coda e parte da solo, una volta sola; le foto seguono l'intervento.
- Nel gestionale le foto si vedono nella scheda dell'intervento.
- **Officina: tempario**, nuova voce di menu: lavorazioni standard con ore standard, media reale e utilizzo, cause degli ordini e motivi degli scostamenti.

## v354 — 12/12/2026 — Ricambi negli interventi, budget delle ore, magazzino mai sotto zero

- **Nessun magazzino sotto zero** (nuovo parametro «Nessuna giacenza sotto zero», acceso): un documento che porterebbe un magazzino o un furgone sotto zero viene rifiutato, con l'articolo, il luogo, la quantità disponibile e quella che serve. Prima si registra il carico o la rettifica. Non vale per gli articoli che non movimentano il magazzino. Vale per tutto il programma (stradale compreso). In produzione oggi non ci sono giacenze negative; un nuovo controllo di integrità le segnalerebbe.
- **Ricambi negli interventi:** articolo e quantità, scelti tra quelli presenti nel magazzino della sede (con la disponibilità) o cercati. Il programma crea da solo il documento «RO Ricambi montati in officina»: escono dal magazzino come consumo, con il mezzo lavorato e il suo centro di costo. Si aggiorna con l'intervento; se l'intervento si elimina, i ricambi tornano in magazzino.
- **Budget delle ore (tempario):** nell'ordine di lavoro le lavorazioni previste con le ore di budget, proposte dal tempario (ora standard scritta a mano, altrimenti la media vera con almeno 3 interventi: parametro). La scheda dell'ordine mostra budget, ore fatte e scostamento per lavorazione; oltre il 10% (parametro) per passare a «pronto» serve il motivo per ogni lavorazione (motivi modificabili nella pagina Officina). Nell'elenco: ore fatte su budget.

## v353 — 12/12/2026 — Officina, fase 2: ordini di lavoro e interventi

- Nuova pagina **Mezzi e logistica › Officina: ordini di lavoro**: elenco con filtri (da chiudere, sede, ritiro in ritardo, ricerca), scheda dell'ordine e degli interventi.
- **Ordine di lavoro** (ODO, numerato per anno):
  - mezzo, officina (interna o esterna, in questo caso con il motivo e la sede che lo segue), causa, mezzo fermo, data di accettazione con km e ore, lavoro richiesto;
  - data prevista di ritiro obbligatoria; per spostarla serve il motivo, e gli spostamenti restano nello storico;
  - si collegano le anomalie aperte del mezzo, che passano «in lavorazione»; alla chiusura dell'ordine diventano «risolte».
- **Stati dell'ordine:** aperto, pronto per il ritiro, chiuso (riconsegnato), annullato. Si annulla solo senza interventi e con il motivo; un ordine chiuso si riapre solo con il motivo. «In lavorazione» si vede quando un ordine aperto ha interventi.
- **Intervento** (INT): data, meccanici con le ore, lavorazioni codificate con le ore (il totale deve tornare con le ore dei meccanici, oppure si lasciano vuote), km e ore del mezzo, note. Le ore dei meccanici vanno in rilevazione ore sul cantiere dell'officina.
- **Cantieri e centri di costo:** creati i cantieri «Officina Ravenna» e «Officina Alfonsine» (committente IGSA SRL), collegati ai centri di costo Project OFF001001001 e OFF001002001.
- **Pagina Officina:** cause degli ordini e 52 lavorazioni standard modificabili, con le ore standard, la media reale e le categorie di mezzi a cui si applicano.
- **Controlli:** km e ore dei documenti entrano nella sequenza delle letture (una lettura più bassa viene rifiutata); i documenti prestazione stradali non mostrano e non aprono gli interventi d'officina; 6 nuovi controlli di integrità per l'officina.

## v352 — 12/12/2026 — Prestazioni pronte anche per l'officina

- Nessun cambiamento visibile: il documento prestazione funziona come prima (gestionale e app).
- Dietro: la prestazione ora è comune allo stradale e all'officina. I dati propri dello stradale (autostrada e progressive, punti, meteo, SIV, furgone) stanno in una tabella collegata; le righe di persone, mezzi e materiali, da cui nascono le ore in rilevazione e i costi, restano sulla prestazione e serviranno anche agli interventi d'officina.
- I dati sono stati spostati con il controllo, colonna per colonna, che i valori fossero identici; due nuovi controlli di integrità sulle prestazioni.

## v351 — 12/12/2026 — Titolo di possesso in un solo posto

- Il titolo di possesso dei mezzi è solo quello di Project. Tolti il testo libero «Proprietà» della scheda del mezzo (419 mezzi) e il titolo scritto a mano nel registro gasolio: il registro, le accise e la scheda documenti mostrano quello di Project. I testi di prima restano salvati a parte, nulla è perso.
- Le altre informazioni che erano dentro quel testo sono diventate dati:
  - **Iscritto al REN noleggi**: campo sì/no nella scheda del mezzo (16 mezzi);
  - **Revisione sospesa** con il motivo (17 mezzi, per esempio «Rotto, non revisioniamo fino a che non viene riparato»): la revisione scaduta non compare più come urgente né tra le scadenze da programmare, e si vede «revisione sospesa». Il motivo è obbligatorio; togliendo la sospensione si svuota;
  - **Manutenzioni a carico di IGSA**: sul titolo di possesso (P-06 e P-07, sublocazioni GSA e Intergeos), nella pagina Officina;
  - il resto (2 mezzi) è nelle note del mezzo, con «Dalla vecchia «Proprietà»:».
- **4 mezzi** hanno in Project un titolo diverso da quello che diceva il testo: sono nei controlli di integrità (area Officina) finché non si correggono in Project: 453 DY 580 BN, 546 XA 896 ZD, 823 AEP486, 822 AGD481.
- **Garanzia**: la data «fino al» è la scadenza del documento Garanzia del mezzo (non più un campo a parte); nella sezione Officina restano km, ore e officina autorizzata.

## v350 — 12/12/2026 — Officina, fase 1: sedi, proprietari, garanzie, letture di km e ore

- Nuova pagina **Mezzi e logistica › Officina: sedi e proprietari dei mezzi** (funzione «Officina» della divisione Strade).
- **Officine interne**: Officina Ravenna e Officina Alfonsine, sulle aree che c'erano già (OFFICINA RAVENNA, OFFICINA ALFONSINE), ognuna con il suo magazzino ricambi nuovo. Indirizzo e posizione si scrivono una volta sola, sul magazzino: vanno ancora indicati (latitudine e longitudine incollate da Google Maps).
- **Officine esterne**: sede di un fornitore, con indirizzo e posizione propri.
- Ogni officina ha il **raggio di tolleranza** (proposto 300 m, parametro «Officina» nei Parametri generali): servirà a verificare dal GPS se il mezzo è davvero in officina.
- **Proprietario dei mezzi**: si indica sul titolo di possesso di Project (P-01 Proprietà IGSA, P-02 Affitto ramo GSA…), una volta per tutti i mezzi con quel titolo. Per leasing e noleggio si sceglie «sul singolo mezzo» e il fornitore si indica nella scheda del mezzo.
- **Scheda del mezzo, sezione Officina**: proprietario (con da dove viene), garanzia fino a data, km od ore, officina autorizzata.
- **Letture di km e ore**: data, ora, km e ore. Devono crescere nel tempo: una lettura più bassa viene rifiutata, salvo «contatore sostituito» con il motivo. Le letture non si cancellano: si annullano con il motivo, e non si può annullare una lettura senza la quale la sequenza non torna. Accanto, il dato GPS di Record solo come confronto.
- **Ruoli nuovi** nella divisione Strade: Capo officina e Meccanico, con i permessi proposti (da rivedere in Utenti e accessi).
- Nuovi controlli di integrità «Officina». Corretto anche l'errore che impediva di eliminare un mezzo (controllava una tabella che non esiste più).


- In **Utenti e accessi** (amministratore generale) si sceglie chi deve entrare con il codice di un'app di autenticazione (Google Authenticator, Microsoft Authenticator, gratuite) al posto del codice via email: nessuno, amministratori, tutti gli utenti del gestionale. **L'app del telefono «IGSA lavoro» non cambia.**
- Chi deve usarlo e non l'ha ancora: al prossimo accesso, dopo password e codice via email, abbina l'app inquadrando un codice QR e riceve **10 codici di emergenza** (ognuno vale una volta, mostrati solo allora, da stampare o copiare).
- Da quel momento: password e codice dell'app (o un codice di emergenza); «Ricorda questo dispositivo per 30 giorni» resta. Un codice già usato non vale una seconda volta; dopo 5 codici errati si rifà l'accesso.
- **Azzera codice da app** nella scheda dell'utente (telefono perso o cambiato): al prossimo accesso riabbina l'app.
- Nessun costo: è uno standard aperto, senza servizi a pagamento.
- Rilasciato con la scelta su «Nessuno»: si attiva per tutti quando si decide, dopo aver avvisato gli utenti.

## v348 — 11/12/2026 — Migrazione di prova in igsa-dev completata

- **Apertura delle partite**: per 269 clienti e fornitori il saldo al 1/1/2026 è diviso nelle fatture aperte; 89 restano a saldo unico (lo scadenzario di Project non dà lo stesso saldo) e sono nell'elenco da verificare.
- **Abbinamenti**: circa 9.100 partite abbinate tra fatture, note di credito e pagamenti; 86 non abbinabili con certezza.
- **Conti delle imposte**: 21 imposte portate sui conti IVA di Project; 1 da vedere (N1 acquisti: conto IVA non creato in Odoo).
- **Fatture**: in igsa-dev 163 fatture e 14 note di credito di vendita, 6.432 fatture e 220 note di credito d'acquisto, con l'IVA; le registrazioni che Odoo non ricostruisce con gli stessi importi (più aliquote non abbinabili, arrotondamenti al centesimo, split payment) restano scritture contabili.
- **Pulizia**: tolte anche 25 bozze doppie lasciate dal giro interrotto (v348: la pulizia toglie anche le bozze nate dalla migrazione e non registrate nel gestionale).
- **Quadrature finali**: nessuna differenza conto per conto con i saldi ufficiali di Project.

## v347 — 11/12/2026 — Migrazione in igsa-dev: prima nota 2026, quadra conto per conto

- **Movimenti**: apertura al 1/1/2026 nel giornale APE e 15.312 registrazioni di prima nota 2026 in igsa-dev (32 con tutti gli importi a zero non portate).
- Un giro ripreso mentre il precedente era ancora in corso ha creato 75 registrazioni doppie: la fase «pulizia» le ha tolte (solo registrazioni nate dalla migrazione).
- **Quadrature**: nessuna differenza conto per conto con i saldi ufficiali di Project (dare = avere = 266.225.812,93 €).
- Ora una fase della migrazione non può partire se ne è già in corso un'altra, e una fase lanciata finisce anche se chi l'ha lanciata si disconnette.

## v346 — 11/12/2026 — Migrazione in igsa-dev: pagamenti, clienti e fornitori

- **Pagamenti**: 69 termini creati, 6 condizioni nascoste o bloccate non portate.
- **Clienti e fornitori**: 1.489 codici di Project su 1.490 in Odoo, senza invii di email o messaggi (controllato prima: nessun server di posta, nessuna regola automatica, nessuna iscrizione SDI).
  - Al primo giro 61 fornitori con IBAN non erano entrati: in Odoo 18 il campo dell'IBAN si chiama `acc_number` (`account_number` dalla 19). Ora il campo si sceglie secondo la versione.
  - 9 fornitori creati senza codice fiscale: hanno un codice di 11 cifre ma in Project sono segnati come persone fisiche, e Odoo vuole 16 caratteri. Da correggere in anagrafica.
  - 1 non creato: F01916, codice fiscale 04024361198 rifiutato da Odoo come non valido.

## v345 — 11/12/2026 — Migrazione in igsa-dev: imposte e registri

- **Imposte**: 50 create (esenti, non imponibili, fuori campo, inversione contabile, indetraibili, con i codici di Project), 14 attivate, 15 già presenti; nessun errore. In igsa-dev ora 157 imposte.
- **Registri**: FATT vendite, ACQ acquisti, VARIE prima nota; creati ACEE, AEST, APE e LIQ (liquidazioni IVA).
- RC, RM, RT e 01 (nessuna registrazione nel 2026) ora «non si porta». I loro giornali, creati al primo giro, sono stati **archiviati** in Odoo (vuoti, recuperabili).
- Nuova regola: un registro passato a «non si porta» archivia il giornale solo se è nato dalla migrazione ed è vuoto; un giornale che c'era già in Odoo non si tocca.

## v344 — 11/12/2026 — Migrazione: tipi di conto secondo la versione di Odoo di destinazione

- Primo giro della migrazione in igsa-dev (Qtnova): **822 conti creati**, 3 conti di riepilogo non portati.
- 18 conti (mastri 040580–040595: oneri finanziari, rettifiche, straordinari, imposte) non sono entrati: Odoo 18 non ha il tipo «Altri costi e oneri», che c'è dalla 19.
- Ora i tipi di conto proposti e accettati sono quelli del database di destinazione. Se il tipo non c'è, la proposta passa al più vicino (qui «Costi») e lo scrive nel «Perché». L'elenco dei tipi nella scheda mostra solo quelli del database.

## v343 — 11/12/2026 — Migrazione: registri e giornali scelti nel database di destinazione

- Il **controllo del database igsa-dev** (Qtnova) è riuscito; il collegamento normale è tornato su igsa-srl.odoo.com.
- **Registri IVA modificabili.** Nella scheda «Registri IVA» della migrazione ogni registro si abbina a un giornale **che c'è nel database di destinazione** (scelto dall'elenco) oppure a un giornale da creare (codice, nome, tipo). Le proposte partono dai giornali del database: in igsa-dev vendite FATT, acquisti ACQ; la liquidazione IVA non c'è e va creata.
- **Due giornali di servizio come parametri** (non più codici fissi nel programma): quello delle scritture di prima nota (in igsa-dev VARIE) e quello dell'apertura dei conti (da creare, APE). Le quadrature separano apertura e movimenti con il giornale scelto.
- Le decisioni già confermate per il vecchio database (INV, BILL, TAX) restano e sono segnate «non trovato in questo database»: vanno scelte di nuovo.
- Quadrature compatibili con Odoo 18 (Qtnova) e con le versioni successive.

## v342 — 11/12/2026 — Manutenzione del programma, utenti connessi, i tre collegamenti a Odoo insieme (app 1.35.0)

- **🛠 Manutenzione e utenti connessi** (Amministrazione, solo amministratori generali):
  - si programma un blocco **tra N minuti** o **a un orario**, con il messaggio, quando far comparire l'avviso (minuti prima) e la fine prevista;
  - da quel momento tutti vedono in alto un **riquadro rosso molto grande** con il conto alla rovescia («Salva subito il lavoro»); si può ridurre per 2 minuti, poi torna grande;
  - all'ora del blocco chi non è amministratore vede **«Il programma si sta bloccando» con 10 secondi** e viene disconnesso; poi la pagina «Programma in manutenzione»;
  - durante il blocco entrano **solo gli amministratori generali**; chi prova a entrare viene annotato;
  - **«Riapri il programma»**: parte un'email a chi era connesso al blocco e a chi ha provato a entrare; la pagina di manutenzione aperta mostra «di nuovo disponibile» con «Rientra»;
  - **app del telefono**: mostra l'avviso prima del blocco; durante il blocco continua a lavorare senza rete, i dati restano sul telefono e partono da soli alla riapertura;
  - **utenti connessi**: chi ha usato il gestionale o l'app negli ultimi 15 minuti, con dispositivo, ultima attività e IP; si aggiorna ogni 30 secondi;
  - storico delle manutenzioni con le email inviate.
- **Collegamento Odoo**: in «Impostazioni» ci sono ora tutti e tre i database Odoo, ognuno con i suoi dati: ① Odoo vero, ② Odoo dimostrativo (ambiente di prova), ③ Odoo della migrazione dello storico.
- Provato in locale: avviso, conto alla rovescia, disconnessione, accesso rifiutato durante il blocco, amministratore dentro, riapertura con email.

## v341 — 11/12/2026 — Migrazione dello storico verso qualsiasi server Odoo, tutto parametrizzato

- **Destinazione della migrazione come parametro.** Nella scheda «Migrazione dello storico» si indicano indirizzo del server Odoo, database, utente e chiave API (salvata cifrata). Vale qualsiasi server in https, come `igsa-dev.qtnova.it`. Il collegamento normale e il database dimostrativo sono rifiutati.
- **Decisioni senza numeri interni di Odoo.** Conti abbinati: si tiene il codice del conto di Odoo. Imposte da usare: si tengono nome e uso. Il numero interno si cerca nel database di destinazione al momento di scrivere. Le decisioni già prese restano: è stato tolto solo il numero del vecchio database, annotato nella nota della riga.
- **«🔎 Controlla il database»**, solo lettura: versione, accesso, aziende, moduli, campi usati dalla migrazione, imposte di partenza, registrazioni già presenti, posta, SDI. **Finché il controllo non è verde per quell'indirizzo, database e utente, nessuna fase scrive.**
- Le fasi scrivono con le notifiche ed email di Odoo spente. La pulizia dopo un giro interrotto tocca solo le registrazioni nate dalla migrazione.
- Il registro di ciò che è stato creato resta separato per database: `igsa-srl-prova` non cambia, il nuovo database parte vuoto.

## v340 — 11/12/2026 — Pagina Collegamento Odoo divisa in tre parti

- La pagina Amministrazione › Collegamento Odoo ora ha tre parti con un titolo e una riga di spiegazione:
  - **⚙️ Impostazioni**: indirizzo, database, utente e chiave di Odoo, prova del collegamento, guida per i programmatori;
  - **🔄 Lavoro quotidiano**: collegamento operativo, tabelle di conversione (partono dalle anagrafiche del gestionale e restano per sempre), registrazioni da attribuire, prima nota delle note spese;
  - **🗄️ Migrazione dello storico (una volta sola)**: tabelle di corrispondenza (partono dai codici di Project, servono solo al passaggio) e verifica della migrazione.
- Cambia solo l'ordine e i titoli: il funzionamento è identico.

## v339 — 11/12/2026 — Guida per i programmatori sul collegamento con Odoo

- In Amministrazione › Collegamento Odoo c'è il pulsante **«📘 Come funziona (per i programmatori)»**, solo per gli amministratori.
  - Apre la guida: come i dati vanno da Project al gestionale e da lì a Odoo, dove sta il codice, dove gira, chi lo avvia, quali protezioni ci sono.
  - **«⬇ Scarica guida e codice (zip)»**: la guida e gli 8 file di codice citati (collegamento con Odoo, migrazione, collegamento operativo, conversioni, prima nota, movimenti, copia di Project, agente). Non contiene configurazioni, chiavi o dati. Ogni scaricamento resta nel registro delle attività.
  - **«🖨 Stampa»** per averla su carta o in PDF.
- Il testo della guida è in `lib/modelli/odoo_programmatori.md` e si aggiorna con il codice.

## v338 — 11/12/2026 — Ambiente di prova aperto a tutti per la formazione (app 1.34.0)

- **Interruttore «Aperto a tutti gli utenti»** in Amministrazione › 🧪 Ambiente di prova: acceso, tutti vedono in alto (accanto al proprio nome) il pulsante arancione **«🧪 Prova»**, che apre la prova in una nuova scheda; si entra con le stesse credenziali. Spento, la prova resta solo per l'amministratore. Si riaccende per le prove e le formazioni future.
- In prova, nella fascia in alto, c'è **«↩ Torna al programma vero»**.
- **App**: con l'interruttore acceso, in «Telefono e aiuto» compare **«🧪 Passa alla prova (formazione)»**: l'app si collega alla prova, con una fascia arancione «Ambiente di prova» e «↩ Esci». Sul telefono la prova ha un archivio separato (accesso, invii in attesa, documenti), così nulla si mescola con il programma vero; nella prova l'app non si aggiorna.
- Consiglio: prima di ogni sessione di formazione rifare la copia della prova (utenti, password e dati aggiornati).
- **Corretto**: dalla v336 l'ambiente di prova dava «Errore interno del server» (gli aggiornamenti del database erano in ordine sbagliato per chi saltava più versioni: la prova cercava una tabella prima di crearla). Ora la prova funziona; i passi dello schema dal 200 al 206 sono in ordine.

## v337 — 11/12/2026 — Copia dell'analitica della prima nota di Project

- Le righe di analitica di Project (movimenti) risultano complete solo fino a luglio 2025: per capire dove Project registra quelle successive, il collegamento copia anche l'**analitica della prima nota** (fatture e registrazioni con competenza, voce e centro), dal 2025, e un campione delle righe delle testate di ottobre 2026.
- **Trovata la causa**: nell'archivio delle righe di analitica di Project c'è, a metà (luglio 2025), un byte di «fine file»; la libreria che legge gli archivi si fermava lì, quindi le righe successive non arrivavano mai (anche se in Project ci sono).
- **Agente 1.8.1**: legge tutti i record dichiarati nell'archivio e salta solo quello rovinato. Le righe di analitica si copiano solo con l'agente 1.8.1 (quelli vecchi le saltano, per non portare dati incompleti). **Va installato sul PC dell'agente** (GSABANB003): pagina del collegamento Project › scarica l'agente.
- App 1.33.0: nella telecamera un solo pulsante **«📷 Scatta»**: il codice si legge da solo; lo scatto prova a riconoscere l'articolo (si tocca quello giusto) e, se non ci riesce o non c'è rete, la foto va all'ufficio tecnico per abbinarla e approvarla (in inventario si conta lo stesso, nella richiesta d'acquisto la riga resta «da creare»). Il codice a mano si scrive con «⌨» (prima «OK» sembrava non fare nulla perché serviva solo dopo aver scritto un codice).
- App 1.32.2: in «Segnala un articolo» e nel pezzo da riconoscere si parte da un solo «📷 Inquadra» (legge il codice o riconosce l'articolo; nel pezzo da riconoscere «📷 Scatta la foto»); le altre foto si aggiungono con «＋ Foto del pezzo» e «＋ Foto dell'etichetta».
- App 1.32.1: nella schermata della telecamera («📷 Inquadra», «Leggi il codice») i pulsanti sono in alto, così non si toccano per sbaglio i tasti «indietro» e «home» del telefono.

## v336 — 11/12/2026 — Articoli: «📷 Inquadra» nell'app, chi crea, abbina e valida, parametri, indizi da prestazioni e DDT (app 1.32.0)

- **«📷 Inquadra» nell'app** (inventario, richieste d'acquisto, segnalazione), al posto di «Leggi il codice» e della foto separata:
  - la telecamera legge da sola QR e codici a barre: con un codice conosciuto l'articolo si scrive subito;
  - se non c'è un codice: «🤖 Riconosci» prende l'immagine, l'IA propone gli articoli con le foto di riferimento e si tocca quello giusto;
  - se non lo trova: l'immagine resta come foto e si descrive il pezzo (in inventario diventa il pezzo da riconoscere, nella richiesta resta per «Aiutami a trovarlo»).
- **Chi fa cosa** (Amministrazione › Permessi): «Articoli: creare articoli nuovi», «Articoli: abbinare…», «Articoli: validare…». All'inizio creare = chi già modificava l'anagrafica degli acquisti, abbinare = chi valida.
- **Parametri** (Magazzino › Riconoscere gli articoli › ⚙ Parametri, solo amministratore):
  - parole scelte da chi cerca e codici letti: subito, subito ma verificabili, solo dopo la validazione (codici: «verificabili»; scartando, il codice si toglie);
  - da dove si raccolgono gli indizi (ricerche, app, inventario, materiali delle prestazioni, DDT);
  - «Confronta le foto»: mai, solo se incerto, sempre; quanti candidati;
  - articoli simili alla creazione: non mostrarli, mostrarli, chiedere conferma se molto simili (soglia in %); foto obbligatoria per creare;
  - codice letto sul DDT che è di un altro articolo: avviso o blocco;
  - inventario con pezzi da riconoscere: non si conferma o si conferma senza.
- **Creazione degli articoli**: mentre si scrive la descrizione compaiono gli articoli simili con la foto (senza IA) e si possono aprire; si può aggiungere la foto dell'articolo; «+ Crea articolo da questo» nella coda crea l'articolo dall'indizio e lo abbina.
- **Nuove fonti di indizi**: materiali scritti a testo nelle prestazioni, righe del DDT senza articolo, codici letti sul DDT.

## v335 — 11/12/2026 — Riconoscere gli articoli: foto e descrizioni validate dall'ufficio tecnico, pezzi da riconoscere in inventario (app 1.31.0)

- **Indizi sugli articoli**: foto del pezzo, foto dell'etichetta (con quello che l'IA ci ha letto), descrizioni e codici letti. Arrivano da:
  - app, «📷 Segnala un articolo» (nuova funzione dell'app «Segnala un articolo», da dare ai ruoli): foto, due parole, codice a barre, articolo se lo si sa;
  - ricerche dell'articolo nelle richieste d'acquisto (gestionale e app): la foto e le parole di chi sceglie un articolo valgono subito per le ricerche e vanno in coda;
  - inventario nell'app: «❓ Non so cos'è: fotografalo e contalo».
- **Magazzino › Riconoscere gli articoli** (funzione «Articoli: validare e abbinare…», per l'ufficio tecnico):
  - «Da abbinare» (manca l'articolo) e «Da validare» (articolo scelto da chi cercava);
  - si abbina cercando l'articolo o con «🤖 Proponi»; si conferma uno per uno o a gruppi; si scarta con il motivo (le parole imparate smettono di valere).
  - Alla conferma: il testo diventa parola che il programma riconosce, il codice diventa codice dell'articolo (del fornitore se indicato), le foto diventano **foto di riferimento**.
- **Foto di riferimento**: accanto ai candidati nelle ricerche (gestionale e app) e nella scheda dell'articolo («Foto e descrizioni di riferimento»).
- **«🤖 Confronta le foto»**: compare solo se la ricerca con la foto non ha trovato un articolo sicuro; l'IA confronta la foto con quelle di riferimento dei candidati (al massimo 5) e propone quello uguale.
- **Inventario**: i pezzi da riconoscere si contano; l'inventario non si conferma finché l'ufficio tecnico non li ha abbinati; all'abbinamento il conteggio passa sull'articolo.
- Prossime fasi (da fare): articoli creati solo dagli acquisti con i simili e le foto davanti; indizi anche da prestazioni, DDT e furgone; avviso se codice letto e articolo non coincidono.

## v334 — 11/12/2026 — Prestazioni dalle ore di Project; segno degli importi di Project

- **Prestazioni gennaio–ottobre 2026 dalle ore di Project**: una prestazione per cantiere e giorno, con le ore delle persone e dei mezzi o attrezzature, solo se cantiere (Strade), persona e mezzo sono collegati per codice Project e le ore sono tra 0 e 24. Numerazione normale, descrizione «Ore da Project».
  - Non scrivono il registro ore (presenze e paghe restano come sono), non chiedono il meteo, non fanno documenti di magazzino.
  - Non si modificano, non si eliminano e non se ne spostano i costi: sono storico.
  - Ogni riga ha l'ID della riga di Project: rilanciando si aggiungono solo le ore nuove.
  - Le ore scartate sono elencate con il motivo: centri che non sono cantieri (ferie, malattia, officina, magazzino), persone o mezzi non collegati, quantità che non sono ore.
- **Segno**: in Project i costi hanno segno −1 e i ricavi +1; l'importazione ora li porta come importi positivi (negativi solo gli storni).

## v333 — 11/12/2026 — Copia delle righe di analitica di Project corretta

- La prima copia ha mostrato che in Project le righe di analitica da agosto 2025 non hanno più la data di registrazione (è solo nella testata): con il filtro sulla data di registrazione arrivavano solo le righe fino a luglio 2025.
- Ora le righe si copiano in base alla data di competenza (dal 1/1/2025) e la data di registrazione si prende dalla testata. Il controllo di completezza confronterà, testata per testata, la somma delle righe con il totale della testata.

## v332 — 11/12/2026 — Importazione dell'analitica di Project: motore pronto (nessun dato ancora scritto)

- **Tabelle di frontiera** (una riga per codice Project, per divisione), ciascuna con stato «sicura», «proposta», «confermata», «nessuna» o «esclusa»:
  - **Voci:** voce Project → voce di spesa del gestionale (anche più voci Project sulla stessa).
  - **Centri:** centro Project → centro di costo del gestionale. I cantieri con lo stesso codice Project sono collegati da soli come «sicuri»; quelli di un'altra divisione sono «esclusi».
- **Importazione mensilizzata**: ogni riga di Project con competenza nel periodo si divide sui mesi in proporzione ai giorni (per esempio dal 1/1 al 18/2: 31 giorni a gennaio, 18 a febbraio); entrano solo le parti nei mesi importati.
- **Solo ciò che è sicuro**: una riga entra in analitica (livello definitivo) solo se centro e voce sono «sicuri» o «confermati». Le altre restano registrate come «da confermare», con il motivo. Le voci patrimoniali restano fuori.
- **Rilanciabile**: rifacendo un periodo, le righe di Project di quei mesi si riscrivono con le conversioni aggiornate.
- **Gennaio–ottobre vale solo Project**: l'analitica dei documenti del gestionale in quei mesi resta registrata ma non entra nei report né nei ribalti.

## v331 — 11/12/2026 — Analitica e ore di Project per l'avvio: inizia la copia dei dati

- Per importare l'analitica gennaio–ottobre 2026 (Strade) e le ore di persone e mezzi come prestazioni, il collegamento con Project ora copia anche:
  - i movimenti di analitica (testate e righe);
  - le ore delle persone e dei mezzi (movimenti consolidati e registrazioni dell'app);
  - solo i campi che servono e solo le registrazioni dal 1/1/2025 (una riga registrata nel 2025 può avere competenza 2026; il 2025 servirà per i confronti).
- La copia parte con il prossimo giro dell'agente. Nel gestionale non cambia ancora nulla per gli utenti: la conversione delle voci, la mensilizzazione e le prestazioni arrivano dopo aver visto i dati, con l'elenco delle cose da confermare.

## v330 — 11/12/2026 — Pagine bianche corrette, prima nota delle note spese verso Odoo

- **Corretto:** «Tipi di documento e causali di magazzino» si apriva bianca (dalla v315 due funzioni del programma avevano lo stesso nome, quella del collaudo copriva quella dei documenti). Stesso problema trovato e corretto per **Rilevazione presenze** (nome e riquadro uguali a quelli dell'ambiente di prova). Controllato tutto il programma: non ci sono altri nomi doppi.
- **📒 Prima nota: note spese** (Amministrazione › Collegamento Odoo): una registrazione in Odoo per dipendente e mese con le spese approvate delle note confermate (non quelle diventate fattura del fornitore):
  - una riga di costo per spesa (conto della riga o della categoria, convertito in Odoo);
  - rimborso al dipendente a debito, **a scelta**: un solo conto con il dipendente come partner in Odoo, oppure un conto per ogni dipendente (tabella «Conti dei dipendenti»);
  - carta aziendale, carta carburante e Telepass sui conti indicati nelle impostazioni; nessuna IVA detratta;
  - in Odoo arriva in bozza; ogni spesa va una sola volta; se la registrazione si toglie in Odoo le spese tornano da mandare.
- Nuove tabelle di conversione: «Dipendenti (partner)» e «Conti dei dipendenti».

## v329 — 11/12/2026 — Note di credito legate alla fattura, evasione libera come parametro del tipo

- **↩ Storna (nota di credito)** sulle fatture confermate (VI, VF, VA, VC, VE, FA, FP…): crea in bozza la nota (NC per i clienti, NF per i fornitori) con tutto quanto resta da stornare, riga per riga, con gli stessi cantieri e voci di analitica. Per uno storno parziale si tolgono righe o si riducono gli importi; alla conferma ogni riga non può superare quanto resta da stornare.
- La fattura resta nel suo stato; nella fattura compaiono le sue **note di credito**, nella nota la **fattura stornata**.
- In Odoo la nota va come nota di credito legata alla fattura stornata (se la fattura è già registrata in Odoo).
- **Note di credito fatte in Odoo** (anche quelle arrivate dallo SDI): se in Odoo è indicata la fattura stornata e quella è del gestionale, il gestionale crea da solo la sua nota confermata e legata, ripartita come le righe della fattura, e scrive il suo numero in Odoo. Senza legame vanno nella coda «da attribuire».
- **Evasione libera** (righe diverse, più righe in una o una in più, totali per gruppo uguali): ora è un parametro del tipo documento («Si genera con l'evasione libera da» nella configurazione dei documenti). Oggi: VI dal SAL, come prima.

## v328 — 11/12/2026 — Coda «da attribuire»: le registrazioni fatte in Odoo arrivano all'analitica

- In **Amministrazione › Collegamento Odoo** c'è il riquadro **🧾 Da attribuire**:
  - arrivano le righe di costo e di ricavo registrate direttamente in Odoo (fatture SDI senza pro forma, ammortamenti, paghe, registrazioni manuali) dalla data di avvio del collegamento, a ogni aggiornamento (15 minuti) o con «↻ Aggiorna da Odoo»;
  - l'amministrazione le attribuisce a divisione, voce e centro di analitica; una riga si può dividere su più centri e la somma deve tornare al centesimo;
  - **proposta** (sempre da confermare): l'ultima attribuzione dello stesso fornitore sullo stesso conto, la voce ricordata per il conto generale, la targa o il codice di cantiere scritti nel testo;
  - «Non va in analitica» con nota obbligatoria.
- L'attribuzione confermata scrive l'analitica della divisione con le regole dei documenti (mese chiuso → rettifica nel primo mese aperto); quelle sostituite restano nello storico.
- Se in Odoo la riga cambia (importo, conto, data) o torna in bozza, diventa **«da rivedere»**.
- Le divisioni senza piano delle voci (oggi il Facility) tengono l'attribuzione ma non scrivono ancora l'analitica.
- Verifica, passo «Da Odoo al gestionale»: righe da attribuire o da rivedere e controllo che attribuzioni e analitica tornino con le righe di Odoo.
- Provato nella prova: dal database Odoo demo sono arrivate 6 righe da attribuire.

## v327 — 11/12/2026 — Divisione in Odoo, quote per riga, controlli quotidiani da Odoo

- Ogni documento mandato a Odoo porta la **divisione del gestionale** (campo «Divisione del gestionale»), solo come informazione: la contabilità di IGSA srl resta unica.
- Nel riquadro Odoo della fattura, **«Quote per riga»**: per ogni riga quota con IVA, incassato o pagato e residuo, in proporzione al totale con IVA della riga (calcolati al momento, non salvati; la somma è uguale al documento al centesimo).
- **Verifica migrazione**, nuovo passo «Da Odoo al gestionale» (per azienda, divisioni sommate):
  - somma delle scadenze uguale al totale del documento;
  - residuo delle scadenze uguale al residuo del documento;
  - registrazioni fatte in Odoo ancora da attribuire;
  - ultimo giro di sincronizzazione entro 15 minuti e nessun documento con errore.
- Provato nella prova: la fattura VI 2026/1 in Odoo demo ha tipo VI, divisione «Facility Management», registro Vendite.

## v326 — 11/12/2026 — Le fatture con i tipi di Project (VI, VF, … FA, FP, …)

- Al posto di FT e FF il gestionale ha i **15 tipi di fattura di Project**, ognuno con il suo numero interno per anno:
  - vendite: VI immediata, VF differita (da DDT), VA acconto, VC cespite, VE da emettere, NC nota di credito;
  - acquisti: FA, FP professionista, FC cespite, FR da ricevere, F7 servizi dall'estero, F8 intracomunitaria, NF, NR, N8 note di credito.
- Tipo proposto: **VI** per canoni, SAL, extra e ordini; **VF** quando si evade un DDT; **FA** per le fatture dei fornitori, **FP** se il fornitore ha la ritenuta d'acconto.
- Sulla **bozza** di una fattura il tipo si può cambiare (menu accanto al numero): prende il numero interno del nuovo tipo.
- Le FT e FF già fatte restano come sono (numeri e collegamenti), ma non si usano più per i documenti nuovi.
- Le **note di credito** tolgono ricavi o costi in analitica e nel riepilogo del cantiere; in Odoo vanno come note di credito.
- Verso Odoo ogni documento porta il **tipo del gestionale** (campo «Tipo documento del gestionale») e va nel **registro IVA** del tipo, preso dalla nuova tabella di conversione «Tipi di fattura» (VI, VF, … → Vendite; FA, FP, … → Acquisti; F7 → Acquisti servizi estero; F8, N8 → Acquisti CEE).
- Provato nell'ambiente di prova: fattura dai canoni diventata VI 2026/1, arrivata in Odoo demo come bozza nel registro Vendite con tipo VI (nessun invio allo SDI).

## v325 — 11/12/2026 — Tabelle di conversione verso Project e Odoo, verifica della migrazione

- In **Amministrazione › Collegamento Odoo** ci sono due nuovi riquadri.
- **🔁 Tabelle di conversione** per piano dei conti, codici IVA, pagamenti, banche, clienti e fornitori:
  - per ogni riga del gestionale si vedono il codice di **Project** e il record di **Odoo** abbinati;
  - ricerca su gestionale, Project e Odoo; filtri «senza conversione verso Odoo / Project»; storico di ogni riga;
  - un abbinamento cambiato non si cancella: si chiude con la data di fine e se ne apre uno nuovo;
  - un codice esterno vale per una sola riga del gestionale (vincolo nel database);
  - gli abbinamenti verso Odoo si scelgono dove il collegamento funziona (ambiente di prova con il database demo; in produzione quando il collegamento sarà attivo).
- Già caricate: 3.070 conversioni verso Project (tutte le righe con codice) e 2.448 abbinamenti verso Odoo presi dalla migrazione di prova; gli abbinamenti dei clienti e fornitori creati dal collegamento demo sono passati nelle stesse tabelle.
- **🚦 Verifica migrazione**: controlli registrati con semaforo (verde, giallo se accettato con nota, rosso), differenze riga per riga, Excel. Il registro non si modifica e non si cancella.
  - Da Project al gestionale: codici presenti nei due sensi, contenuto campo per campo, riferimenti risolti, conversioni identiche ai codici.
  - Dal gestionale a Odoo (migrazione di prova): conversioni mancanti, abbinamenti di più codici sullo stesso record di Odoo, saldi 2026 per conto.
- Prime differenze trovate sulla copia dei dati:
  - 5 fornitori di Project non ancora nel gestionale; 18 campi diversi (es. 3 IBAN, un indirizzo);
  - 105 riferimenti a codici che il gestionale non ha (es. pagamento B00D);
  - nella migrazione di prova 15 casi di più codici Project sullo stesso record di Odoo, tra cui IVA 023 (indetraibile 100%) e 02A (detraibile) sulla stessa imposta.
- Il collegamento con Odoo usa ora queste tabelle per clienti, fornitori, IVA e pagamenti.

## v324 — 10/12/2026 — Migrazione a Odoo: il piano dei conti diventa una vera tabella di transcodifica

- Nella tabella «Piano dei conti» della migrazione c'è la colonna **«Conto in Odoo»**:
  - **oggi**: il conto di Odoo a cui è abbinato il conto di Project (codice e nome letti da Odoo), con l'avviso se codice, nome o tipo sono diversi da quelli decisi;
  - **scelta**: lasciarlo «creato con il codice di Project», oppure **abbinarlo a un conto che c'è già in Odoo** (ricerca tra tutti i conti di Odoo, compresi quelli del piano standard della localizzazione).
- Con l'abbinamento il conto non si crea: «⬆️ Crea in Odoo di prova» registra solo la corrispondenza, e da lì la usano clienti, fornitori e registrazioni.
- Le intestazioni ora dicono da dove viene ogni dato: codice Project, mastro Project, conto in Odoo, tipo in Odoo.
- Attenzione: cambiare l'abbinamento dopo aver portato le registrazioni vale per quelle portate dopo; le registrazioni già in Odoo restano sul conto di prima.

## v323 — 10/12/2026 — Controllo dei rallentamenti in tutto il programma

Dopo la richiesta d'acquisto, controllate le altre pagine con molte voci, misurando i tempi su una copia con i dati veri.
- **Menu con migliaia di voci** (articoli, cantieri): nella pagina il menu contiene solo la voce scelta; l'elenco intero si apre dalla ricerca, con le prime 300 voci e «scrivi per cercare». Vale per:
  - righe dei documenti (ordini, DDT, fatture, magazzino) e loro evasione libera;
  - ricevimento della merce, documenti prestazione e materiale della programmazione;
  - distinte della segnaletica, magazzino;
  - richieste d'acquisto (articoli, cantiere e filtro dei cantieri) e contestazioni.
- Tempi misurati:
  - documento con 8 righe: da 0,75 secondi a 0,02 a ogni cambio di articolo;
  - apertura del menu degli articoli: circa 0,09 secondi.
- **Elenco degli articoli:** prima disegnava tutti i 13.600 articoli a ogni lettera scritta (quasi 2 secondi per tasto). Ora:
  - mostra 300 righe per volta («Mostra altri 300»);
  - la ricerca parte quando si smette di scrivere;
  - trova tutte le parole in qualsiasi ordine («dado inox»).
- **Ricerca** di fornitori, cantieri delle Strade, utenti dell'app e gestione documentale: si aggiorna quando si smette di scrivere, non a ogni tasto.
- Le altre pagine si aprono in meno di 0,3 secondi; scrivendo nelle ricerche non ci sono più blocchi.

## v322 — 10/12/2026 — Richieste d'acquisto: articolo scelto subito, righe in ordine

- Scegliendo l'articolo di una riga il programma ridisegnava tutta la richiesta, con oltre 13.600 articoli per riga e 12.300 cantieri: per questo si notava un'attesa. Ora si aggiornano solo descrizione e unità di misura della riga, subito.
- Quando la richiesta si ridisegna (per esempio con «+ Riga») gli elenchi di articoli e cantieri si preparano una volta sola: circa un terzo più veloce.
- Gli articoli con il nome lungo non schiacciano più descrizione, UM e quantità: il nome intero si vede passando sopra con il mouse.

## v321 — 10/12/2026 — Cantieri visibili a chi ha un'area anche nelle Strade

- Nelle Strade i cantieri non hanno ancora un'area, quindi chi ha un'area nella divisione Strade non vedeva **nessun cantiere**: nelle richieste d'acquisto il cantiere non si poteva scegliere, e lo stesso valeva per gli altri elenchi dei cantieri. Erano Andrea Gazzetti (Generale), Luca Belotti (Dt3) e Antonio Adardi (Dt2).
- Ora un cantiere **senza area è visibile a tutti**; quelli con un'area restano riservati a chi ha quell'area.
- Nel Facility di IGSA i due cantieri senza area diventano visibili anche a chi ha l'area «Generale».
- Per riservare di nuovo i cantieri delle Strade per area bisogna prima assegnare l'area ai cantieri.

## v320 — 10/12/2026 — Tolto il banco di prova a più riquadri

- Su indicazione di Filippo il **banco di prova** (v316) è stato tolto del tutto: per provare come un'altra persona basta «Agisci come» nell'ambiente di prova, che resta com'era.
- Tolti la voce «🧪 Banco di prova», la pagina, i riquadri e il codice sul server. Il banco non salvava dati: non c'è nulla da cancellare nel database.

## v319 — 10/12/2026 — Righe dei documenti: la tabella resta dentro la scheda

- Con articoli o voci dal nome lungo la riga del documento si allargava oltre la scheda e spingeva fuori Descrizione, quantità e prezzi.
- Ora articolo e voce di elenco prezzi hanno una larghezza massima: il nome intero si vede passando sopra con il mouse e nell'elenco a discesa. Se le colonne non ci stanno, la tabella scorre in orizzontale dentro la scheda.

## v318 — 10/12/2026 — Collegamento operativo con Odoo (demo) e agente 1.8.0 per la lettura dei documenti

- **Collegamento operativo con Odoo, in prova.** L'ambiente di prova del gestionale è collegato solo al database Odoo dimostrativo `igsa-srl-demo`, copia neutralizzata di `igsa-srl-prova`, con una chiave API propria. Il programma rifiuta l'Odoo vero e in produzione il collegamento resta spento.
  - Le fatture a cliente (FT) e di fornitore (FF) confermate vanno a Odoo come **pro forma**: «📤 Manda la pro forma a Odoo» nel documento.
  - In Odoo nasce una bozza di fattura con cliente o fornitore, IVA, termini di pagamento, conto (quello dell'ultima fattura dello stesso cliente o fornitore), CIG e CUP, e con l'id della testata e di ogni riga del gestionale.
  - Le **passive** si evadono in Odoo con il campo «Pro forma del gestionale» sulla fattura arrivata dallo SDI. Il gestionale lo propone quando fornitore e totale coincidono; alla conferma la fattura dello SDI prende il posto della pro forma.
  - **Ritorno** ogni 15 minuti, o con «↻ Aggiorna»: numero e data fiscali, stato, stato SDI, imponibile e totale, scadenze, incassi e pagamenti.
  - **Quadrature** (Amministrazione › Collegamento Odoo): le pro forma inviate, con il confronto dell'imponibile, e le fatture registrate in Odoo senza collegamento.
  - Provato con la FT 2026/1 della prova (rate di dicembre di NUME SRL): pro forma corretta in Odoo, imponibile 4.464,00 € come nel gestionale.
- **Incidente da gestire.** Durante la prova dello SDI la fattura INV/2026/00163 (NUME SRL, 5.446,08 €) è stata **trasmessa davvero allo SDI** (identificativo 18855148457).
  - Odoo ha iscritto il database demo al servizio SDI in produzione invece che in demo. Il controllo andava fatto prima.
  - L'iscrizione di produzione è stata disattivata nel database demo; resta attiva solo quella demo, che simula.
  - Controllo dell'esito alle 19:15: ancora «in elaborazione».
  - Da fare: commercialista (nota di credito oppure fattura da tenere), avviso a NUME se serve, richiesta al supporto Odoo di cancellare l'iscrizione del database demo.
- **Agente 1.8.0 (lettura dei documenti della cartella 150).** Legge i file che prima erano in errore:
  - firme .p7m di ogni tipo (anche annidate o rinominate in .pdf, e file senza estensione), con asn1crypto;
  - Word ed Excel 97-2003 (.doc e .xls);
  - PDF protetti con AES;
  - archivi .zip (e .rar/.7z se sul PC c'è 7-Zip).
  - Provato su 141 file veri della cartella: 140 letti, nessun peggioramento; prima ne fallivano 34. L'unico non letto è un .rar, perché serve 7-Zip.
  - Aggiornamento: Documenti\AgenteArchivio180\aggiorna_agente.ps1 sul PC dell'agente. Dopo, la rilettura mirata dei file in errore parte solo se l'agente è alla 1.8.0.

## v317 — 10/12/2026 — Prove guidate e manuali per gli altri moduli

- **26 voci nuove nel piano di collaudo**, ognuna con la sua prova guidata «🎓 Guidami», provate una per una sullo schermo:
  - **Programmazione:** preparare e validare il giorno, invio ai centri e programma giornaliero, squadre tipo, la mia giornata, documenti prestazione, produzioni attese ed eseguite;
  - **Personale:** anagrafica e scadenze, ferie e permessi, calendario formazione e visite, test di formazione del mese, richieste all'ufficio personale;
  - **Contratti e cantieri:** accordi quadro, attuativi e ODL, cantieri, scadenze dei contratti;
  - **Mezzi e logistica:** mezzi e documenti, calendario, anomalie, gasolio;
  - **Facility:** contratti e report ore, preventivi, segnalazioni, richieste extra, rapportini e fatture degli extra, rilevazione ore, rate da fatturare (le guide del Facility si usano nella divisione Facility Management);
  - **Acquisti:** richieste d'acquisto.
- Per ogni voce sono indicati i ruoli che hanno quella funzione, presi dai permessi attuali.
- **📘 Manuali** nuovi per gli stessi moduli, in «📋 Il mio collaudo». Nelle immagini del manuale del Personale gli elenchi sono sfocati, perché i manuali li vedono tutti.
- I moduli del piano sono in ordine numerico (1, 2 … 10, 11).
- Le voci nuove vanno assegnate alle persone dal piano di collaudo, come le altre.

## v316 — 10/12/2026 — Banco di prova a più riquadri

- **🧪 Banco di prova** (Amministrazione, solo nell'ambiente di prova e solo per l'amministratore generale): nella stessa pagina più riquadri affiancati, ognuno è il gestionale **come una persona diversa**, nello stesso momento.
  - Serve per provare un flusso fra più persone (chi chiede, chi autorizza, chi riceve) senza uscire e rientrare.
  - Fino a 6 riquadri del gestionale e **uno dell'app** (il telefono del dipendente scelto, in una cornice).
  - Ogni riquadro ha la sua azienda e divisione, il suo menu e i suoi permessi; si lavora davvero, ma solo sui dati della prova. Nel registro resta che eri tu.
  - Colonne (1–4) e altezza regolabili; ⟳ ricarica, ⤢ apre il riquadro in una scheda a parte, ✕ lo chiude.
  - I riquadri durano 4 ore. Uscire, cambiare utente e «Agisci come» si fanno solo dalla pagina principale.
  - I file scaricati da un riquadro con un collegamento diretto si aprono con i tuoi permessi di amministratore.
- In produzione il banco non c'è.

## v315 — 10/12/2026 — Prove guidate e manuali illustrati

- **🎓 Prova guidata:** nelle voci del collaudo, «🎓 Guidami» (in «📋 Il mio collaudo» e nel piano di collaudo) accompagna sul **vero schermo**.
  - Apre il menu giusto ed evidenzia la voce.
  - Va nella pagina ed evidenzia uno per uno i pulsanti e i campi da usare, con un fumetto («2/4», Indietro, Avanti, Esci).
  - Non salva nulla. Se un elemento manca, per esempio perché il ruolo non lo prevede, il fumetto lo dice.
- **Guide pronte:** 12, per le funzioni che esistono oggi e che ho verificato sullo schermo:
  - segnalazioni e «Agisci come»;
  - Da fare;
  - fornitori e articoli;
  - ricevimento dei DDT, non conformità, valutazione dei fornitori, registro di magazzino, inventario, etichette QR e codici punzonati.
- **Voci del collaudo corrette:** ora indicano i menu veri, per esempio «Operativo › Ricevimento merce (DDT)» e «Acquisti › Non conformità e valutazione fornitori».
- **📘 Manuali illustrati** (in cima a «📋 Il mio collaudo», per tutti): uno per modulo, con «Cosa fare», «Cosa deve succedere» e i passi numerati con l'immagine dello schermo. Si aprono in una nuova scheda, si stampano e si salvano in PDF.
  - Accesso e ambiente, Amministrazione, Anagrafiche, Magazzino.
  - **«L'app IGSA lavoro sul telefono»:** accesso e PIN, pagina iniziale, 🐞, Telefono e aiuto, assistenza, aggiornamenti.
- I manuali si rigenerano a ogni rilascio, partendo dalle stesse guide.
- **Assegnazioni del collaudo:** quelle fatte in produzione vanno subito anche nella prova, con l'avviso, e quelle fatte in prova si salvano a ogni copia. Le 266 assegnazioni di oggi sono già nella prova.

## v314 — 10/12/2026 — Assistenza da remoto dentro l'app (app 1.30.0)

- **Sul telefono:** Telefono e aiuto › **🆘 Chiedi assistenza all'ufficio**.
  - La avvia solo il dipendente, dopo una conferma. Finché è attiva c'è la fascia rossa «Assistenza in corso – Termina».
  - L'ufficio vede **solo la schermata dell'app**, mai il resto del telefono. Con il PIN o una password a video non parte nessuna immagine.
- **Nel gestionale (Amministrazione › 🆘 Assistenza app, amministratore generale):**
  - richieste in corso e recenti; aprendone una vedi la schermata del telefono, aggiornata ogni 3 secondi circa, in una cornice;
  - **clic sull'immagine:** sul telefono compare un cerchio rosso lampeggiante in quel punto, con un testo se lo scrivi;
  - **💬 Messaggio:** compare in basso sul telefono;
  - **⟳ Invia i dati in coda**, **⌂ Pagina iniziale**, **↻ Ricarica l'app**;
  - **🩺 Diagnosi:** versione e build, rete, dati in coda per tipo ed errori, spazio usato, permessi di posizione e fotocamera, aggiornamenti.
- **Chiusura e registro:** la sessione si chiude con «Termina» (da entrambe le parti), dopo 5 minuti senza segnale o dopo 60 minuti, e l'immagine si cancella. Inizio e fine restano nel registro.
- Arrivata con l'aggiornamento automatico delle pagine: non serve reinstallare.

## v313 — 10/12/2026 — 🐞 Segnalazioni e piano di collaudo (app 1.29.0)

- **🐞 in basso a sinistra in ogni pagina del gestionale, e in alto nell'app:**
  - si sceglie il tipo (non funziona, miglioria, domanda) e si scrive cosa è successo;
  - partono da soli l'immagine della schermata, la pagina, chi la invia (anche «filippo.fenati>utente» durante «Agisci come»), l'ambiente (prova o produzione), la versione, l'azienda, la divisione e gli ultimi errori;
  - gli amministratori ricevono l'avviso.
- **Amministrazione › 🐞 Collaudo e segnalazioni:**
  - **Segnalazioni:** quelle della produzione e quelle della prova insieme, con immagine, errori, stato, risposta e versione in cui è risolta. Chi ha segnalato riceve l'avviso della risposta.
  - **Piano di collaudo:** 28 voci iniziali in 5 moduli (accesso e ambiente, amministrazione, anagrafiche, magazzino, app), ognuna con «Cosa fare» e «Cosa deve succedere». Si aggiungono e si modificano voci. Con «👥 Assegna» si danno le voci alle persone e si vede l'avanzamento per modulo (✅/❌).
- **Menu utente › 📋 Il mio collaudo:** ognuno vede le prove assegnate e le segna ✅ Funziona, ❌ Non va (apre la segnalazione collegata alla voce) o 📝 Nota. Vede anche le sue segnalazioni con le risposte.
- **Prova e produzione:** segnalazioni ed esiti fatti in prova si vedono in produzione e, prima di ogni copia della produzione nella prova, vengono salvati in produzione, così non si perdono.
- **App 1.29.0** arrivata con l'aggiornamento automatico, senza reinstallare.

## v312 — 10/12/2026 — L'app si aggiorna da sola (app 1.28.0)

- **Pagine dell'app (quasi tutti gli aggiornamenti):** l'app controlla da sola se c'è una versione nuova, la scarica in silenzio e la usa alla riapertura. Sulla pagina iniziale compare anche «✨ Aggiornamento dell'app pronto – Aggiorna ora».
  - Niente da installare e niente da chiedere ai dipendenti.
  - Le azioni non ancora inviate restano nel telefono e partono dopo l'aggiornamento.
  - Se una versione nuova non parte, l'app torna da sola a quella di prima.
- **Sicurezza:** ogni pacchetto è **firmato da IGSA** con una chiave che sul server non c'è. Il telefono controlla la firma e scarta tutto il resto, anche se arrivasse dal nostro server.
- **APK nuovo (solo quando cambia la parte del telefono: permessi, fotocamera, GPS):** sulla pagina iniziale compare «📲 Nuova versione dell'app da installare – Scarica e installa».
  - L'app scarica il file dal gestionale e apre l'installazione di Android.
  - La prima volta Android chiede di consentire a «IGSA lavoro» di installare app.
  - Android accetta solo un APK firmato come quello già installato.
- **Telefono e aiuto:** «Cerca aggiornamenti» e numero di build dell'app installata.
- **Una sola volta:** l'APK 1.28.0 va installato a mano sui telefoni, perché le versioni precedenti non sanno aggiornarsi. Da lì in poi gli aggiornamenti arrivano dall'app.
- **Dati ANAC applicati ai contratti** (dai file scaricati il 9/12):
  - categorie SOA su **80 contratti** e CPV su **126 contratti**, solo dove non c'era niente di scritto a mano;
  - gli attuativi uguali al loro accordo quadro ereditano dall'accordo (SOA su 39, CPV su 89);
  - restano 65 contratti con il CIG scritto in modo non valido e 42 con un CIG che non compare nei file.

## v311 — 10/12/2026 — Meno spazio per i backup della produzione

- **Copie del database:** se ne tengono le ultime **10** invece di 30. Ognuna è cifrata e pesa circa 55 MB. Restano anche i backup giornalieri di Hostinger.
- **Copie dei file sostituiti a ogni rilascio:** si tengono quelle degli ultimi **20 rilasci**. Servono per tornare indietro di una versione.
- La pulizia è automatica a ogni rilascio e a ogni nuova copia del database. La prima pulizia l'ho fatta subito.
- Aggiornati i testi delle procedure e del documento sulla privacy che citavano «le ultime 30».

## v310 — 10/12/2026 — Ambiente di prova leggero: allegati letti dalla produzione

- **Gli allegati non si copiano più nella prova.** Quando in prova si apre un documento, la prova lo prende dalla cartella della produzione, solo in lettura, e da lì in poi usa la sua copia. Nella prova restano solo i documenti aperti o creati lì.
- **La produzione non si tocca mai.** Tutto ciò che si carica, si genera, si sovrascrive o si cancella in prova riguarda solo la cartella della prova. Provato in locale: un file sovrascritto e poi cancellato in prova resta identico in produzione.
- **Copia già fatta:** tolta dalla prova: 27.781 file, circa 21,6 GB liberati. I documenti si aprono lo stesso.
- **Spazio attuale:**
  - produzione: database 537 MB, allegati 23,9 GB (documenti 21,6 GB, backup del database 1,7 GB in 31 copie, copie dei file dei rilasci 0,5 GB);
  - prova: database 296 MB, programma 22 MB, allegati 0.
- **Pagina 🧪 Ambiente di prova:**
  - tolta la spunta «copia anche gli allegati»;
  - nuovo riquadro «Spazio su disco»: database e allegati della produzione divisi per cartella, database, programma e allegati della prova;
  - pulsante «Togli la copia degli allegati».

## v309 — 10/12/2026 — App del telefono «come» un dipendente, nell'ambiente di prova (app 1.27.1)

- In prova, menu utente › 👤 Agisci come…: accanto a chi ha l'app c'è **📱 App**. Si apre l'app del telefono come quel dipendente, in una finestra a forma di telefono, senza la sua password: si sceglie un PIN qualsiasi.
- Compaiono anche gli utenti «solo app» (operai e capisquadra), che prima non c'erano perché non entrano nel gestionale.
- Nel registro resta «filippo.fenati>dipendente». In produzione non esiste: lì l'app si usa solo con la propria password.
- Un'app alla volta per browser. Per due dipendenti insieme serve un'altra finestra in incognito o un altro browser.
- Il banco di prova con più utenti affiancati arriva nella prossima versione.
- **Correzione:** «🤖 Proponi le voci» nelle produzioni attese dava «Errore interno del server (stogiornate.php:197)». L'errore era nel calcolo delle ore della squadra per le giornate storiche simili, prima della chiamata all'IA: il collegamento con l'IA non c'entrava.

## v308 — 10/12/2026 — Ambiente di prova, posta di prova, «Vedi come» e «Agisci come»

- **🧪 Ambiente di prova** (Amministrazione › 🧪 Ambiente di prova, solo amministratore generale): una copia completa del programma con cartella e database propri.
  - «Copia la produzione nella prova»: codice, tutte le tabelle e le viste e, se lo chiedi, gli allegati. Avanza a passi, con la barra di avanzamento; se si interrompe si riprende.
  - Le tabelle più grandi di 150 MB (oggi la copia di Project) di base si copiano vuote; c'è la spunta per copiarle intere.
  - Ogni copia sostituisce tutti i dati della prova e fa uscire chi ci lavora.
  - «Aggiorna solo il programma della prova»: dopo un rilascio la prova prende la nuova versione senza perdere i suoi dati. Ai rilasci lo faccio io.
  - Controlli di sicurezza: il database di prova non può essere quello di produzione (verificato con una sonda), la cartella non può essere quella della produzione.
- **In prova non esce niente:**
  - fascia gialla fissa in alto, con la data della copia;
  - email, PEC, SMS e WhatsApp non partono: finiscono in **📬 Posta di prova** (destinatari, oggetto, testo, allegati, chi l'ha fatto);
  - spenti Odoo, portale Autostrade, Record e le caselle di posta in arrivo;
  - le password e le chiavi cifrate della produzione in prova non si leggono; solo la chiave dell'IA viene copiata, così i pulsanti dell'IA si provano;
  - parte solo il codice di accesso via email, perché ognuno entri con le sue credenziali.
- **👁 Vedi come / 👤 Agisci come** (menu utente, solo amministratore generale; mai come un altro amministratore):
  - il programma si comporta esattamente come per la persona scelta: menu, permessi, divisioni, area, sola lettura;
  - **in produzione: «Vedi come»**, sola visione garantita dal database (non accetta nessuna scrittura) e nessun messaggio o collegamento esterno;
  - **in prova: «Agisci come»**, si lavora davvero come quella persona: i record nascono a suo nome, nel registro resta «filippo.fenati>utente»;
  - fascia blu in alto con chi stai impersonando e i suoi accessi, «Cambia» e «Torna a Filippo»; dopo 4 ore torni a te da solo.
- **Per attivarlo (su Hostinger, una volta):**
  1. crea un database MySQL e il suo utente;
  2. crea il sottodominio prova.igsait.com, con la cartella public_html/prova;
  3. inserisci i dati nella pagina «🧪 Ambiente di prova», poi «Verifica collegamento» e «Copia».

## v307 — 10/12/2026 — «Da fare» generale in Amministrazione, lettura OCR che non si blocca più su un file

- **Amministrazione › 📝 Da fare:** promemoria generali che non stanno nei «Da fare» delle singole pagine, divisi per area, con il collegamento alla pagina.
  - Si spunta «fatto» con una nota facoltativa, si riapre, si modifica, si elimina, si aggiunge.
  - Restano chi l'ha scritto e chi l'ha fatto, con la data.
  - Già inserite le 12 annotazioni aperte (OCR, inventario iniziale, etichette QR, prove dell'app e del DDT, permessi, contatti CEBO, attuativi, Imeva, schema F.4). Lo storico delle barriere, i codici incidente e Gabaglio / Edil San Felice restano nel «Da fare» dei codici punzonati.
- **Lettura OCR della cartella 150, file che bloccano:**
  - **programma:** un file mandato all'agente due volte senza risultato viene poi mandato da solo; se nemmeno da solo arriva per due volte, è lui che blocca: si segna «errore» e la lettura va avanti. Gli altri file non vengono mai saltati per colpa sua;
  - **agente 1.7.2:** ogni file ha al massimo 20 minuti; oltre, si segna «errore», si manda quanto letto e il giro si chiude. Si aggiorna sostituendo prj_agente.py con quello del pacchetto.

## v306 — 10/12/2026 — Magazzino dal telefono, lettura di QR e codici a barre, etichette QR, mancanze

- **App 1.27.0, «📷 Leggi il codice»** con la fotocamera dal vivo: su Android legge QR e codici a barre (EAN, Code 128, Code 39…); in alternativa si scrive il codice. C'è in:
  - magazzino;
  - inventario;
  - richieste d'acquisto.
- **Cosa riconosce:**
  - il nostro codice articolo (le etichette QR);
  - i codici a barre già imparati;
  - il codice del fornitore;
  - i furgoni (etichetta QR o targa).
- **Codice sconosciuto:** si cerca l'articolo una volta e il codice resta associato. I codici imparati si vedono e si tolgono nella scheda dell'articolo.
- **Codici dei fornitori:** alla registrazione del DDT ricevuto, il codice letto sul DDT diventa il codice dell'articolo per quel fornitore, se mancava. La tabella dei codici per fornitore si compila così, da sola.
- **Etichette QR** (Magazzino › Inventario › «🏷 Etichette QR»): articoli (anche tutti quelli in giacenza in un magazzino) e furgoni, su A4 70×37 mm.
- **App, «🏭 Magazzino»** (nuova funzione dell'app «magazzino», di base magazzino e titolare):
  - **liste di prelievo:** furgone (scelto o letto dal QR), per ogni riga quantità prelevata con «Tutto», codice punzonato per le barriere, avviso della merce con riserva. «Carica il furgone» crea il carico del furgone e chiude la lista, anche in parte;
  - **liste di rientro:** «Scarica il furgone» crea il reso al magazzino;
  - si invia anche senza rete, quando torna;
  - dentro c'è anche l'inventario.
- **Mancanze:** «🛒 Chiedi l'acquisto delle mancanze», nella lista di prelievo del gestionale e nell'app.
  - Crea e invia la RdA con le quantità che mancano in magazzino.
  - Avvisa i capi cantiere dell'area del cantiere.
  - Una sola RdA per lista.
- **Prestazione dall'app:** le barriere sul furgone compaiono una riga per codice punzonato, e lo scarico al cantiere porta il codice.

## v305 — 10/12/2026 — Registro di magazzino (costo medio ponderato), inventario anche dall'app, chiusura dell'anno

- **Nessuna doppia registrazione:** il registro non si compila. Si legge dai movimenti che i documenti registrano già: DDT del fornitore, prelievi e carichi del furgone, scarichi dalla prestazione, rientri, resi, rettifiche d'inventario. Se un documento cambia, cambia il registro.
- **Magazzino › Registro di magazzino**, per anno e per singolo articolo:
  - giacenza iniziale, carichi, scarichi, giacenza finale, costo medio e valore;
  - cliccando l'articolo si vedono i movimenti: data, documento (con il numero del DDT del fornitore), causale, fornitore, codice punzonato, carico, scarico, giacenza progressiva, prezzo di acquisto;
  - avvisi per giacenze negative, prezzi provvisori e carichi senza prezzo;
  - Excel (riepilogo e registro) e stampa con le pagine numerate per anno.
- **Perimetro:**
  - magazzini e furgoni sono giacenza, e i passaggi fra loro non compaiono;
  - il cantiere è consumo (scarico);
  - il fornitore è carico, il reso al fornitore è scarico;
  - la consegna diretta del fornitore in cantiere non passa dalla giacenza.
- **Valore a costo medio ponderato annuale** (OIC 13, art. 92 TUIR), spiegato nel riquadro «Come funziona» con un esempio:
  - prezzo della fattura del fornitore collegata al DDT, al netto dello sconto;
  - finché manca la fattura vale il prezzo dell'ordine, segnato «provvisorio»;
  - le spese accessorie della fattura non sono ripartite sugli articoli.
- **Articoli:** nuova spunta «📦 Nel registro di magazzino e nell'inventario». Come chiesto, la proposta iniziale è:
  - dentro gli articoli che generano movimenti;
  - fuori, per ora, segnaletica di cantiere, DPI e attrezzature (da approfondire).
- **Magazzino › Inventario:** si apre un inventario per un magazzino o un furgone a una data, periodico oppure **iniziale**. L'iniziale chiede anche il costo unitario, che diventa il valore della giacenza iniziale.
  - I conteggi si sommano (zone diverse).
  - Il confronto mostra contato, giacenza del programma alla data e differenza.
  - La conferma crea le rettifiche d'inventario in aumento e in diminuzione, anche per codice punzonato. Per i furgoni ci sono due causali nuove.
- **App 1.26.0, «📋 Inventario»** per chi ha la nuova funzione dell'app «Conteggi degli inventari» (di base magazzino e titolare):
  - scegli l'inventario aperto;
  - cerchi l'articolo (anche per codice del fornitore);
  - scrivi la quantità, il codice punzonato per le barriere e il costo per l'inventario iniziale;
  - i conteggi partono anche quando torna la rete.
- **Chiusura dell'anno** (nuovo permesso «Amministrazione: registro di magazzino e chiusura dell'anno», di base amministrazione e titolare):
  - fissa quantità e valori finali di ogni articolo, che diventano l'iniziale dell'anno dopo;
  - da quel momento ogni documento con data nell'anno chiuso è bloccato: DDT, prelievi, prestazioni, rettifiche;
  - si chiude solo un anno finito, dopo il precedente, senza inventari aperti; con giacenze negative serve una conferma.

## v304 — 10/12/2026 — Non conformità dei fornitori (P05) e valutazione dei fornitori

- **Acquisti › Non conformità e valutazione fornitori.**
- **Da dove nascono le NC (NC anno/numero):**
  - da sole, quando un DDT ricevuto è registrato con riserva o respinto, collegate al DDT, alle foto e all'anomalia;
  - a mano, «+ Non conformità»: fornitore, tipo (merce, servizio, ritardo, documenti, fattura, altro), documento collegato facoltativo e descrizione. Gli acquisti ricevono la notifica.
- **1. Caso della P05**, lo scelgono gli acquisti:
  - **l'anomalia non sussiste:** notifica al back office e all'amministrazione (DDT e fattura accettabili); la NC si chiude e anche la riserva del DDT;
  - **riconosciuta dal fornitore:** si comunica con la PEC che formalizza l'accordo e le misure;
  - **non riconosciuta (contestata):** PEC di contestazione con richiesta di reso e nota di credito. Notifica anche allo SGI e all'amministrazione. Nella fattura del fornitore collegata al DDT compare l'avviso «la fattura relativa va respinta».
- **2. Misure:** reso, sostituzione, nota di credito, sconto, altro.
  - Stanno nella tabella unica delle azioni correttive, la stessa di sollevamento e visite.
  - «Crea il reso» fa il nuovo documento «Reso a fornitore» (RF): scarica dal magazzino o dal cantiere verso il fornitore, anche per codice punzonato.
  - Ogni misura si chiude con il riscontro.
- **3. Comunicazione al fornitore:**
  - la PEC si prepara «dal modello» oppure con «🤖 Prepara la bozza con l'IA» (nuova voce dell'elenco IA, «PEC per le non conformità dei fornitori»);
  - nella bozza dell'IA il programma segnala numeri e date che non sono nei dati della NC;
  - si correggono destinatario, ufficio, oggetto e testo; parte solo con «📨 Invia la PEC» dalla casella aziendale, ed è collegata a fornitore e DDT nel registro PEC;
  - se è già stata comunicata in altro modo: «Comunicata in altro modo», con la nota.
- **Chiusura:** possibile solo dopo la comunicazione e con tutte le misure fatte. Gli avvisati ricevono la notifica e la riserva del DDT si chiude.
- **Valutazione dei fornitori:** punteggio su 100 dai dati del periodo, nessuna IA:
  - non conformità per consegna (quelle «non sussiste» non contano);
  - consegne arrivate dopo la data prevista dell'ordine (più la tolleranza);
  - consegne per cui è stato chiesto il documento di tracciabilità mancante.
- **Parametri della valutazione** in Amministrazione › Parametri generali › Valutazione dei fornitori:
  - periodo: 12 mesi;
  - consegne minime per avere la classe: 3;
  - pesi: NC 40, ritardi 30, tracciabilità 30;
  - tolleranza sui ritardi: 2 giorni;
  - classe A da 85 punti, B da 70, sotto è C.
- **Qualifica:** la decide l'ufficio acquisti (qualificato, sotto osservazione, non qualificato), con il motivo e lo storico.
  - Nell'ordine la qualifica si vede accanto al fornitore.
  - Con «non qualificato» l'ordine si conferma solo scrivendo il motivo, che resta nelle note dell'ordine.
- **Nuovi permessi:**
  - «Qualità (SGI): avvisi sulle non conformità dei fornitori contestate e valutazione dei fornitori»: di base ruolo «sicurezza» e titolare;
  - «Amministrazione: avvisi sulle non conformità dei fornitori»: di base ruolo «amministrazione» e titolare.
  - La NC la gestisce chi ha «Acquisti: anomalie del ricevimento merce e non conformità dei fornitori».
  - Il back office riceve gli avvisi tramite «Documenti» in modifica.

## v303 — 10/12/2026 — Ricevimento della merce (DDT volante, controlli della P05, registrazione)

- **Magazzino › Ricevimento merce (DDT):** chiunque può caricare la foto o il PDF del DDT con «📦 DDT ricevuto», dicendo dove è arrivata la merce (magazzino o cantiere). Chi non gestisce il magazzino vede solo i DDT caricati da lui.
- **App 1.25.0, pulsante «📦 DDT ricevuto» per tutti:**
  - dove è arrivata la merce (magazzino oppure cantiere: quelli di oggi per primi o con la ricerca);
  - foto di tutte le pagine del DDT;
  - due domande: le quantità corrispondono al DDT? la merce è integra? Con un «no» serve la nota;
  - funziona anche senza rete: il DDT parte quando la rete torna;
  - i magazzinieri ricevono una notifica.
- **Scheda del DDT,** che completa il magazziniere:
  - fornitore, numero, data, nostro ordine (solo gli ordini aperti di quel fornitore) e righe;
  - «Righe dall'ordine (residuo)» compila le righe;
  - per le barriere va indicato il codice punzonato;
  - una quantità oltre il residuo è segnalata.
- **«🤖 Leggi il DDT»** (nuova voce dell'elenco IA, «Lettura dei DDT ricevuti»), solo su pulsante:
  - propone il fornitore solo se la partita IVA letta è in anagrafica;
  - propone l'ordine solo se il numero letto è un ordine aperto di quel fornitore;
  - propone l'articolo solo se il codice letto è quello del fornitore o il nostro;
  - tutto il resto compare come testo letto, accanto alla riga;
  - niente si salva da solo.
- **Controlli di accettazione della P05:** riferimento all'ordine, ordine e DDT, DDT e merce (quantità; natura e qualità). Ogni controllo ha sì, no o non serve, con la nota e il nome di chi l'ha indicato dall'app.
- **Documenti richiesti** in base agli articoli del DDT (arrivato, arriva dopo, manca, non serve). La proposta iniziale si modifica nella scheda «Documenti richiesti»:
  - barriere: tracciabilità, DoP e marcatura CE;
  - DPI: marcatura CE e nota informativa;
  - attrezzature: dichiarazione CE e manuale;
  - articoli con scheda di sicurezza: scheda aggiornata.
- **Esito:** accettata, evasione parziale (solo con l'ordine), con riserva oppure respinta.
  - Con un controllo non superato l'esito può essere solo «con riserva» o «respinta», e serve la descrizione dell'anomalia.
  - **Con riserva:** la merce si preleva lo stesso, ma nelle righe di prelievo compare l'avviso. Gli acquisti ricevono la notifica e chiudono la riserva scrivendo come si è chiusa.
  - **Respinta:** non si carica nulla e gli acquisti ricevono la notifica.
  - **DDT senza ordine:** si registra lo stesso e gli acquisti ricevono la segnalazione.
- **Registra:**
  - crea il DDT del fornitore, con il carico in magazzino o la consegna in cantiere, i movimenti e i codici punzonati, ed evade l'ordine;
  - nel documento c'è il collegamento al DDT ricevuto (foto, controlli, esito);
  - dopo la registrazione le foto non si possono più cancellare.
- **Doppioni:** lo stesso file, oppure lo stesso numero di DDT dello stesso fornitore, blocca la registrazione.
- **Amministrazione › Parametri generali › «Registrazione del DDT dal back office»** (spento): se lo accendi, il magazziniere mette il visto (controlli ed esito) e il DDT lo registra il back office.
- **Nuovo permesso** «Acquisti: anomalie del ricevimento merce» (di base acquisti e titolare): chi lo ha riceve le notifiche e chiude le riserve.
- La gestione completa delle non conformità dei fornitori (i 3 casi della P05, la PEC preparata, la valutazione) è il prossimo modulo.

## v302 — 10/12/2026 — Fornitori delle barriere, collegamento dello storico, «Da fare»

- **Fornitori:** creati **Imeva S.p.A.** (Benevento, P.IVA 00041200627) e **Tubosider S.p.A.** (Asti, P.IVA 03141780019), con i dati letti dai loro DDT nell'archivio della tracciabilità. Codice fiscale e CAP di Imeva sono da completare.
  - **CAR** e **Hydrogeo** non li ho creati perché sono già in anagrafica: CAR Segnaletica Stradale SRL (il DDT 655 di CAR, Ponte, lo conferma) e Hydrogeo S.R.L. Così non ci sono doppioni.
- **Collegamento dello storico agli articoli:** file «Collegamento storico barriere.xlsx», da controllare. Non è stato importato nulla.
  - 67 righe sono collegate con certezza: la descrizione è identica a un solo codice.
  - 137 nastri hanno un collegamento proposto per stesse onde, lunghezza, spessore e acciaio. Va confermato.
  - 1.485 righe restano da collegare.
  - Dei 157 codici di «CODICI INCIDENTE», 139 esistono già come articoli; gli altri 18 restano da creare, in attesa.
- **«📝 Da fare»** nella pagina Codici punzonati, con i numeri di oggi:
  - articoli da segnare come barriere;
  - i 18 codici da creare;
  - l'import dello storico in attesa;
  - documenti e codici mancanti.

## v301 — 10/12/2026 — Barriere: codici punzonati e tracciabilità

Primo modulo del magazzino: la struttura per le barriere. Lo storico dell'archivio non è ancora importato (serve il tuo OK, vedi sotto).

- **Articoli:** nuova spunta «🔩 Si movimenta per codice punzonato». Se è attiva, compaiono le caratteristiche della barriera (elemento, sezione, spessore, lunghezza, interasse, acciaio, peso), tutte facoltative.
- **Movimenti:** le barriere si movimentano come il resto, con in più il codice punzonato su ogni riga (un pezzo o un lotto).
  - DDT del fornitore (anche con consegna diretta in cantiere): il codice nasce con la riga. Vuoto o «//» = manca, resta da completare.
  - Richiesta al magazzino, prelievo, carico del furgone, rientro: si sceglie fra i codici in giacenza (il programma li suggerisce). Alla conferma il codice è obbligatorio.
  - Prestazione: nei materiali usati si indica il codice. Se manca, la riga lo segnala. Lo scarico al cantiere e la lista di rientro si fanno per codice. Sostituisce i fogli «CODICI INCIDENTE».
- **Magazzino › Codici punzonati e tracciabilità:**
  - per ogni codice: articolo, fornitore, DDT, quantità, dove si trova adesso (magazzino, furgone, cantiere) e i movimenti;
  - si completa il codice mancante;
  - si carica il documento di tracciabilità (foto o PDF). Lo può caricare il magazziniere o l'ufficio acquisti.
- **Avviso:** se il giorno dopo l'arrivo il documento di tracciabilità manca, chi ha il nuovo permesso «Acquisti: richieste di tracciabilità ai fornitori» riceve una notifica nel programma (di base: acquisti e titolare). Una sola volta per DDT. Nessuna email parte da sola. L'avviso sparisce quando il documento è caricato.
- Nessuna intelligenza artificiale in questo modulo.

## v300 — 10/12/2026 — Viste personalizzate e catalogo delle viste

- **Amministrazione › Database › Viste** (solo l'amministratore generale), per la divisione in cui sei.
  - **Viste personalizzate:**
    - query di sola lettura con nome, sezione, descrizione e ruoli che le vedono;
    - posizione: la pagina «📊 Viste» e/o un pulsante nella scheda del cantiere, della prestazione o del fornitore;
    - possono chiedere un giorno o un periodo;
    - «Prova» mostra il risultato prima di salvare.
  - **Segnaposti:** `{{azienda}}`, `{{divisione}}`, `{{utente}}`, `{{oggi}}`, `{{id}}` (della scheda), `{{data}}`, `{{dal}}`, `{{al}}`.
  - **Limiti:** gli stessi delle query (sola lettura, 20 secondi, 5.000 righe). In più non si leggono le tabelle con dati sensibili: documenti dei dipendenti, ODS, disciplinari, selezione, paghe, PEC e posta.
  - **Catalogo:** le 28 viste del database, con le colonne e i punti del codice che le usano. Si ricava dal codice ogni volta, quindi è sempre aggiornato.
- **Pagina «📊 Viste»** nel menu, accanto a Documenti: compare solo a chi ha almeno una vista. Ogni vista si apre in tabella con ricerca, si scarica in Excel e si stampa. Nessun invio automatico.

## v299 — 10/12/2026 — Voci di sicurezza degli schemi

- **Segnaletica, scheda dello schema: «💶 Voci sicurezza».**
  - Per ogni listino scegli le voci dell'elenco prezzi che il committente paga per l'installazione dello schema, cercandole per codice o descrizione.
  - Per ogni voce indichi la quantità per installazione, oppure per ogni ora di lavoro della squadra.
  - Nessuna proposta automatica: le voci le sceglie chi compila.
- **Prestazione, lavorazioni eseguite: «🚧 Voci segnaletica».**
  - Aggiunge le voci degli schemi della squadra che sono nel listino del cantiere; quelle per ora sono moltiplicate per le ore dall'orario della squadra.
  - Dice quali schemi non hanno voci per quel listino. Le quantità restano da controllare prima di salvare.

## v298 — 10/12/2026 — Parametri generali, timbratura vicino al cantiere, soste dei mezzi

- **Amministrazione › Parametri generali**: per divisione, gli interruttori e i valori delle funzioni attivabili. Le due funzioni nuove partono spente.
- **Timbratura solo vicino al cantiere** (inizio e fine):
  - punto di riferimento: il punto del mezzo integrativo della segnaletica della squadra; se manca, punto di lavoro, poi inizio lavori, poi inizio del tratto, poi cantiere;
  - raggio 500 m, modificabile; fuori raggio l'app non accetta la timbratura e dice a quanti metri si è;
  - senza GPS, con precisione peggiore di 100 m (modificabile) o con timbratura inviata dopo per mancanza di rete: si registra con la segnalazione all'ufficio, come oggi;
  - chi timbra da luogo fisso è escluso.
- **Soste dei mezzi nella control room**: nella colonna GPS c'è «📍 soste»:
  - fermate fra due viaggi GPS di almeno 10 minuti, modificabile, con ora, durata e link alla mappa;
  - esercizi commerciali entro 200 m, modificabile, da OpenStreetMap: bar, caffè, ristoranti, fast food, pub, supermercati, alimentari, tabacchi, aree di servizio, distributori;
  - le letture si conservano per non ripeterle;
  - è un'indicazione, non una prova; prima di attivarla serve la verifica con consulente del lavoro o DPO (art. 4 Statuto dei lavoratori, informativa).

## v297 — 10/12/2026 — Articoli della segnaletica creati

- In produzione ho creato 25 articoli di segnaletica (10.32.01065 … 10.32.01089). Ognuno ha come immagine la figura ritagliata dalle tavole del Disciplinare ASPI rev. 03/2025: cartelli, pannelli di preavviso, barriera, frecce della testata, delineatore flessibile, lampeggiante giallo, lampada rossa e pannelli di distanza 100 m e 350 m.
- Il cono è l'articolo esistente 10.32.00030, segnato come segnaletica.
- 32 abbinamenti elemento → articolo. Esempi: un limite = cartello + lampeggiante; un divieto di sorpasso «60» = limite 60 + divieto + 2 lampeggianti; il pannello di preavviso dipende dallo schema; testata = 4 frecce con lampeggiante, come nella tavola F.2.
- Distinte proposte e salvate per gli schemi con la catena: F.2, F.3, F.4, F.12, F.14, F.15, F.16, F.18, F.36. Sono modificabili.
- Coni e delineatori della zona di lavoro e del raccordo non sono in distinta, perché dipendono dalla lunghezza e dalla durata: si aggiungono per squadra. I pannelli di preavviso di F.4 (deviazione) vanno scelti a mano nella distinta.
- Gli abbinamenti di uno schema si aggiungono a quelli generali (prima li sostituivano).

## v296 — 10/12/2026 — Segnaletica nel materiale della squadra

- **Anagrafica articoli**: nuovo campo «🚧 Segnaletica di cantiere».
- **Segnaletica, scheda dello schema**:
  - «🚧 Distinta cartelli»: i cartelli e i dispositivi di una installazione, modificabili;
  - «Proponi dalla catena»: calcola la distinta dagli elementi della catena (a destra e sinistra = 2);
  - «🚧 Abbinamenti cartelli»: quali articoli corrispondono a ogni elemento, con o senza valore, anche solo per uno schema.
- **Programmazione, tab Materiale**:
  - la sezione arancione «🚧 Segnaletica» arriva da sola dagli schemi scelti nel tab Luogo, anche per le programmazioni già fatte;
  - «Modifica per questa squadra» salva solo la differenza rispetto agli schemi.
- **Magazzino**:
  - alla validazione la segnaletica entra nella richiesta al magazzino, con la nota «Segnaletica» e su fondo arancione;
  - sulle righe di segnaletica il magazziniere ha «🚚 già sul furgone»: la riga si chiude e non va nella lista di prelievo, e resta così anche quando la squadra cambia;
  - nella stampa della lista di prelievo la segnaletica è in una sezione a parte;
  - niente scarico al cantiere e niente costo (scelta A); la segnaletica resta sul furgone e non entra nella lista di rientro.
- Gli articoli dei cartelli si creano dopo il tuo controllo delle immagini, ricavate dalle tavole del Disciplinare ASPI rev. 03/2025.

## v295 — 10/12/2026 — Programma giornaliero per i referenti dei centri

- In programmazione c'è il pulsante **«📊 Programma giornaliero»**. Crea l'Excel uguale al vostro foglio, con un solo foglio:
  - tabella blu con le attività programmate del giorno aperto;
  - tabella verde con le attività eseguite del giorno precedente con squadre;
  - stessi colori, liste a tendina, totale uomini e dichiarazione finale.
- Entrano solo le squadre validate della tua area.
- Da dove vengono i dati:
  - centro esercizio: CE più il numero (CEBO3 → CE3);
  - tipologia LAVORI/SERVIZI e N° contratto SAP: dall'attuativo, e valgono per i suoi ODL e rapportini;
  - ODL, rapportino, attività, autostrada, carreggiata, ubicazione, diurno/notturno, SIV, schema di cantierizzazione, preposto, telefono, targhe con portata e operai: dalla squadra e dal cantiere;
  - eseguito: Sì se la squadra è uscita o c'è la prestazione; terminato: Sì se c'è la prestazione;
  - note per la DL: dai motivi delle lavorazioni non eseguite, correggibili nell'anteprima (valgono solo per quell'invio).
- Anteprima, «Scarica Excel» con tutte le righe e «Invia»: una email per referente, con le righe dei suoi centri. I referenti sono i contatti dei centri (scopo «Programmazione e SIV»).
- Attuativo: nuovo campo **Tipologia attività** (Lavori / Servizi). Il «Codice del committente» dell'attuativo è il N° contratto SAP.

## v294 — 09/12/2026 — Spostamento dei costi tra prestazioni

- Nel documento prestazione c'è il pulsante **«⇄ Sposta costi»**.
  - Si spuntano le righe (ore di persone, mezzi, attrezzature; materiali; noleggi) e si indica quanto spostare: tutto o una parte.
  - Si sceglie la prestazione di destinazione: prima quelle dello stesso cantiere, poi per cantiere, numero o giorno (anche un altro giorno).
  - Se nella destinazione c'è già la stessa persona, lo stesso mezzo o lo stesso articolo alle stesse condizioni, la quantità si somma; altrimenti si crea la riga. I km del mezzo si dividono in proporzione alle ore.
- Cosa si aggiorna da solo:
  - le ore del personale nel registro unico, con cantiere e giorno della destinazione;
  - i mezzi collegati a un dipendente seguono le sue ore (lo dice un avviso);
  - gli scarichi di materiale dal mezzo al cantiere, quindi magazzino e analitica;
  - i ribalti già eseguiti nei mesi interessati (ore e km sono i loro driver).
- **Blocchi**, per non rompere i dati:
  - mese chiuso in analitica;
  - contabilità del giorno validata (quindi in SAL o in fattura);
  - quantità già contabilizzata più grande di quella che resterebbe;
  - ore del personale scelte dalla control room (prevalgono sui documenti);
  - materiali o noleggi da ordine o DDT verso un altro cantiere (il costo sta nel documento d'acquisto);
  - più di 24 ore su una riga;
  - prestazione modificata da un altro utente nel frattempo.
  Tutto avviene insieme o niente.
- **Storico e annullamento.** Ogni spostamento resta nello storico (quando, chi, verso o da quale prestazione, righe, motivo). «↶ Annulla» rimette le righe delle due prestazioni esattamente com'erano. Si può finché nessuna delle due prestazioni viene modificata dopo; annullando l'ultimo spostamento torna annullabile quello prima.
- Prova sulla copia: spostamento parziale e totale, unione con righe esistenti, ogni blocco, ribalto rifatto, scarichi di magazzino ricalcolati; dopo l'annullamento le righe e le ore sono identiche a prima (stessi id).

## v293 — 09/12/2026 — Stampa della prestazione

- Nel documento prestazione c'è il pulsante **«🖨 Stampa»**: apre una pagina da stampare (A4) con caratteri grandi e tabelle leggibili.
  - Testata: cantiere, committente, lavoro eseguito, caposquadra, furgone, posizione in autostrada, SIV.
  - Meteo del giorno (con il grafico, se scaricato).
  - Personale con le ore e il totale; mezzi con operatore, ore e km; attrezzature; materiali e noleggi.
  - Lavorazioni eseguite con eseguito e previsto, motivo e nota.
  - Note, schede di sicurezza del giorno, documenti di magazzino, altri allegati.
  - Foto in sequenza, due per riga, numerate e con didascalia: prima dei lavori (anche quelle fatte sulla programmazione della squadra), dopo i lavori, altre.
- I costi non compaiono; il link «Con i costi» li aggiunge su materiali e noleggi.

## v292 — 09/12/2026 — Centri CEBO1–CEBO5 creati

- In produzione ho creato i centri di esercizio CEBO1…CEBO5 (direzione DT3, sigla BO) dallo storico contabilità e li ho assegnati a 2.814 cantieri che non avevano un centro.
- Mancano i contatti dei centri: senza contatti, l'invio va all'indirizzo SIV del committente.
- aggiorna.php: azione `ce_storico`.

## v291 — 09/12/2026 — Preposto e limitazioni, invio ai centri di esercizio, squadre compatte

- **App 1.24.0: compagni di squadra per il preposto** (e il preposto segnaletica).
  - In «Squadra e mezzi» il preposto vede, per ogni compagno: visita medica in vigore o scaduta, limitazioni (dalla visita e dagli ODS), formazione e abilitazioni in vigore con le scadenze. Nessun PDF.
  - Si vede solo nei giorni della lavorazione e finché la prestazione non è inviata.
  - Arriva sul telefono dalla sera prima ma resta nascosto fino al giorno. Poi il server non lo manda più e l'app lo cancella anche dalle programmazioni salvate.
- **Limitazioni in programmazione.**
  - Le persone con limitazioni in vigore hanno ⚕ e sono colorate, sia nell'elenco delle persone sia nelle squadre.
  - Passando con il mouse si legge il testo della limitazione, con la fonte («visita del…», «ODS del…»). Chi consulta la programmazione in sola lettura vede solo «con limitazioni».
  - Vale l'ultima visita medica; un ODS conta se non è precedente a quella visita.
- **Centri di esercizio** (Anagrafiche → Centri di esercizio).
  - Ogni centro ha codice (es. CEBO1), nome, committente e contatti. Chi ha «Programmazione e SIV» riceve l'invio.
  - Il centro sta sul cantiere (nuovo campo nella scheda del cantiere) e la squadra lo mostra.
  - «Crea dai dati dello storico contabilità»: per ogni direzione di tronco si indica la sigla (DT3 → BO). Si creano CEBO1…CEBO5 dai numeri di centro degli ODL e si assegnano ai cantieri senza centro: nella prova circa 2.800 cantieri.
- **Invio della programmazione ai centri.**
  - Il pulsante «📧 Invia ai centri» sostituisce «Richiedi SIV» sulla singola squadra.
  - Manda una email per centro con tutte le squadre in validazione provvisoria del giorno (strada, carreggiata, corsia da chiudere, km dei punti, orario SIV, schemi, lavori, preposto). Testo e destinatari si possono modificare prima dell'invio. Senza centro, l'email va all'indirizzo SIV del committente.
  - Come prima, il numero SIV si scrive su ogni squadra e si valida in definitivo.
- **«Senza SIV»** sulla squadra: si valida subito in definitivo e non entra nell'invio.
- **«Ritira» chiede conferma**, con il numero e il cantiere della squadra.
- **Non programmati.**
  - In «Invia ai centri» e in «Valida tutte» compare l'elenco di persone e mezzi dell'area non inseriti in nessuna squadra, esclusi impegni del calendario e ferie.
  - Per chi vede tutte le aree contano le aree delle squadre del giorno.
- **Squadre compatte.** Una squadra non scelta mostra solo una riga: cantiere, stato, centro, persone (il preposto evidenziato) e mezzi. Si apre per esteso quando la scegli o la crei, oppure con la freccia ▸ / ▾; c'è anche «Apri tutte / Compatta tutte».

## v290 — 09/12/2026 — Punti degli schemi segnaletici: scegli, sposta, togli

- In Tabelle → Schemi segnaletici, nella posizione dei cartelli sullo schema:
  - un clic sul cerchietto lo sceglie (si evidenzia in giallo);
  - trascinandolo si sposta;
  - la ✕ rossa accanto al cerchietto scelto lo toglie;
  - «Togli tutti i punti», con conferma, svuota lo schema per rifarlo da capo.
- Come prima, i punti valgono quando si salva lo schema; un clic sull'immagine mette l'elemento scelto in quel punto.

## v289 — 09/12/2026 — «Ultima freccia della testata» al posto di «inizio del cantiere»

- Nella finestra Segnaletica, la riga del tratto dal portale ora dice «ultima freccia della testata al km …», per non confonderla con l'orario SIV. Lo stesso nome compare nel messaggio dopo l'analisi e nell'avviso di anticipo per gli ostacoli («ultima freccia della testata anticipata di … m»).

## v288 — 09/12/2026 — Titoli dei gruppi nei menu

- In Amministrazione → «Menu e nomi delle funzioni» ogni menu ha «+ Titolo»: si scrive il titolo in grigio (es. «Selezione», «Presenze») e lo si trascina sopra le funzioni che deve raggruppare. Con ✕ si toglie.
- All'apertura l'editor mostra i titoli che si vedono oggi (anche quelli ripetuti, come i due «Selezione» del menu Personale), così si possono correggere. Dopo il salvataggio valgono i titoli scelti.
- Un titolo resta nascosto se sotto non c'è nessuna funzione che l'utente può vedere.

 — Il preposto segnaletica è obbligatorio per validare

- Una squadra senza preposto segnaletica non si valida, come succede per il preposto. Nella squadra compare l'errore «manca: preposto segnaletica».

## v286 — 09/12/2026 — Visite, programmazione e mezzi: sette modifiche

- **Visite in cantiere: più bozze.**
  - Nel programma, «Salva bozza» accanto a «Salva la visita». Le bozze stanno nell'elenco con «✎ bozza»; il filtro «Bozze da completare» le mostra tutte. Si riprendono con «Riprendi e completa».
  - Una bozza non ha numero, non apre azioni correttive o anomalie dei mezzi, non manda avvisi e non conta nelle statistiche. Il numero arriva quando diventa definitiva.
  - App 1.23.0: più visite in corso sul telefono, ognuna con «▶» per riprenderla e «✕» per eliminarla. Una nuova visita non sostituisce più quella in corso.
  - Dall'app c'è anche «Invia come bozza», per completarla dal programma.
- **Rapportini urgenti in programmazione.**
  - Ogni tipo di lavorazione ha un'urgenza (alta, media, normale, bassa) e c'è un numero di giorni di anticipo (7). Si impostano in «Squadre tipo» con «⚡ Urgenza».
  - Nell'elenco dei cantieri vengono prima quelli con la fine prevista scaduta o entro i giorni impostati (rosso), poi per urgenza del tipo (arancio alta, giallo media) e, a parità di tipo, per fine prevista. Il filtro è «solo urgenti».
  - L'elenco ora propone anche i rapportini non ancora iniziati con la fine prevista vicina.
  - Attenzione: oggi nessun cantiere ha la fine prevista compilata, quindi il rosso comparirà solo quando la si compila in anagrafica.
- **Preposto segnaletica**: nuovo ruolo della squadra (sigla PSg). Il programma controlla il corso «D.I. 22/01/2019 preposto segnaletica» e avvisa se manca o se ce n'è più di uno. Può essere la stessa persona del preposto.
- **Funzione dei mezzi nella squadra.**
  - Accanto a ogni mezzo si sceglie la funzione: mezzo di protezione, traino dell'attenuatore d'urto, integrativo segnaletica, posa e rimozione della segnaletica, operativo, trasporto. Il simbolo compare sul mezzo.
  - Accanto al mezzo si vedono anche la portata e il gancio di traino, con la massa rimorchiabile.
  - Se il mezzo che traina l'attenuatore non ha il gancio in anagrafica, compare un avviso.
  - In anagrafica mezzi ci sono due campi nuovi: «Gancio di traino (campana)» (sì/no) e «Massa rimorchiabile (kg, dal libretto)», da compilare a mano dal libretto.
- **Campo autostrada.** Aprire l'elenco con ricerca della strada non conta più come uscire dal riquadro del luogo. Prima il salvataggio poteva ridisegnare la squadra mentre si sceglieva, e la scelta andava persa.
- **Etichette**: «Inizio (orario SIV)» e «Fine (orario SIV)» nel luogo della squadra; «Corsia da chiudere» al posto di «Corsia interessata» in programmazione, anagrafica, stampe, app e richiesta SIV.

## v285 — 09/12/2026 — Tolto l'elenco «Cantieri collegati» dalla scheda dei contratti

- Nella scheda dell'accordo quadro e dell'attuativo non compare più l'elenco dei cantieri collegati, che poteva arrivare a centinaia di link. Resta il riepilogo «Cantieri (n)» con la somma degli importi.

## v284 — 09/12/2026 — Elenchi prezzi della cartella 150 caricati sugli accordi quadro

- **Caricati 33 elenchi prezzi di accordi quadro e 7 di attuativi**, per un totale di circa 29.800 prezzi. Ogni contratto ha il suo listino «EP-codice» collegato, con i file di origine scritti nelle note.
  - Letti 190 file della cartella 150 (PDF, p7m firmati, Excel), in sola lettura. Prima i file del contratto (D_Contratto, F_Contabilità), poi quelli di gara solo se il contratto non ne aveva.
  - Dove lo stesso codice compare in più file, vale il file più recente.
  - Le voci con un codice già esistente tengono la loro descrizione: cambia solo il prezzo del listino.
  - Il ribasso dei listini è 0: i prezzi sono quelli degli elenchi.
- **Gli elenchi di progetto degli attuativi** (PI0393, PI0394, PI0395) sono caricati sull'attuativo, non sull'accordo quadro: gli attuativi 014.1 e 014.2, 015.1 e 015.2, 063.1, 083.1 e 083.2.
- **Non caricati**, perché la lettura non era affidabile e il programma non deve inventare abbinamenti:
  - 017: l'elenco è una scansione.
  - 033 Serenissima: codici e descrizioni spezzati.
  - 038, 119 e 120 Regione Marche: le descrizioni sono stampate prima del codice.
  - 042 Cesena: le voci sono NP e rimandi al Prezzario ER.
  - 112 e 113 Verde FC: i codici sono spezzati su due righe.
  - 063: ha già il listino EPU-L9-ATT2.
  - Gli elenchi «servizi a corpo», che hanno codici come X.004 ripetuti in ogni lotto con significati diversi.
- aggiorna.php: azioni `ep_elenco` (file della cartella 150 che sembrano elenchi prezzi, per contratto) ed `ep_carica` (crea il listino di un contratto dalle voci lette).

## v283 — 09/12/2026 — Elenchi prezzi sui contratti e prestazioni

- **Elenco prezzi nella scheda dell'accordo quadro e dell'attuativo** (nuovo riquadro «Elenco prezzi»).
  - «📄 Importa da un file Excel»: il programma riconosce da solo codice, descrizione, unità di misura e prezzo, anche in Excel non ordinati come quelli di ASPI. Riconosce i capitoli con le sottovoci, le descrizioni su più righe e i prezzi scritti «€ 7,21».
  - Prima mostra l'anteprima (voci riconosciute, esempi, voci senza unità di misura), poi crea o aggiorna il listino del contratto e lo collega.
  - Le voci con un codice già esistente tengono la loro descrizione: cambia solo il prezzo del listino.
  - Prova sull'elenco MOR 2021–2024 dell'App. 026: 1.392 voci riconosciute.
  - L'elenco mostra anche i file della cartella 150 che dal nome sembrano elenchi prezzi (40 per l'App. 026). L'agente 1.7.1 li legge per primi e per intero (fino a 200 pagine); quando sono letti si importano con «Anteprima e importa».
- **Agente 1.7.1**: lettura degli Excel corretta (celle vuote e testi su più righe) ed elenchi prezzi letti per intero.
- **Prestazioni.**
  - I dati delle anagrafiche Strade (cantieri, contratti, committenti, 15 MB) non si riscaricano più a ogni apertura di pagina se non sono cambiati: il server risponde «invariato» in pochi millisecondi. Quando servono, arrivano senza i valori vuoti ripetuti (da 15 a 6,6 MB).
  - Calcolo delle cartelle da leggere da 1,8 s a 0,04 s.
  - aggiorna.php: azione `prestazioni` (carico, query in corso, tabelle più grandi, prova della CPU).

## v282 — 09/12/2026 — «Prova il collegamento» usa l'ID del workspace scritto nel campo

- La prova usa l'ID del workspace scritto nel campo anche prima di salvarlo. Se funziona, ricorda di premere «Salva».

## v281 — 09/12/2026 — Campo della chiave IA senza compilazione automatica

- Il browser riempiva da solo il campo «Chiave API di Anthropic» con una password salvata. Ora il campo è segnato come «nuova password» e i gestori di password lo ignorano.

## v280 — 09/12/2026 — Allegati dei documenti apribili dall'elenco

- Nei documenti del personale e dei mezzi, il segno «📎 n» è un pulsante: un allegato solo si apre subito, più di uno compare in un elenco. Non serve più entrare in «Modifica».

## v279 — 09/12/2026 — IA: la chiave richiede l'ID del workspace

- **Causa dell'errore** (chiamata di «Trovare l'articolo giusto» del 09/12): la chiave API inserita non è legata a un workspace di Anthropic. Anthropic la rifiuta se la richiesta non indica l'ID del workspace. Il problema riguarda tutti i pulsanti 🤖.
- **Correzione**: in Amministrazione → Intelligenza artificiale c'è il campo «ID del workspace» (wrkspc_…), che il gestionale manda con ogni richiesta. In alternativa si può usare una chiave creata dentro un workspace.
- **Nuovo pulsante «🔌 Prova il collegamento»**: controlla chiave, workspace e modelli disponibili senza costi, e dice se uno dei modelli impostati non è disponibile per la chiave. L'errore del workspace ora è spiegato in italiano sui pulsanti 🤖.
- aggiorna.php: azione `ia_diagnosi` (ultime chiamate e modelli, senza segreti).

## v278 — 09/12/2026 — Simulazione dell'aumento SOA e bozze di riserva dagli eventi

- **Qualificazione SOA e CEL → «Simulazione dell'aumento».** Per ogni categoria somma i lavori certificati dai CEL nel periodo (15 anni prima della data del contratto con la SOA, scelta nella pagina). Controlla il 90% della classifica e i lavori di punta (un lavoro ≥ 40%, due ≥ 55%, tre ≥ 65%). Dice la classifica raggiungibile e quanto manca alla successiva, più la cifra d'affari minima.
  - Regole dell'allegato II.12 (art. 18 e 21, testo con il correttivo 2024) verificate sul testo e modificabili dall'amministratore; da far controllare a chi segue la qualificazione.
  - Finché i CEL non sono tutti registrati, i risultati sono parziali.
- **Riserve dei contratti → «Bozze proposte».** Dalle sospensioni registrate, anche quelle lette dai documenti, il programma propone la bozza di riserva con il fatto e il calcolo dell'allegato II.14 art. 8 c. 2:
  - spese generali infruttifere;
  - lesione dell'utile, con il tasso di mora che si indica ogni semestre;
  - persone e mezzi fermi, dai documenti prestazione del cantiere e dai costi orari.

  Segnala le sospensioni oltre un quarto della durata o sei mesi (art. 121 c. 5) e propone anche la consegna oltre il termine. «Crea la bozza» la crea con il calcolo nelle note; «Scarta» non la ripropone più.
- **Correzione**: il termine di 15 giorni per esplicare la riserva vale per i contratti con il codice 2016 (DPR 207/2010, DM 49/2018). Con il D.Lgs. 36/2023 la riserva va quantificata già all'iscrizione: il riferimento ora lo dice.

## v277 — 09/12/2026 — Lettura dei documenti della cartella 150 (con OCR) e pulsante «Da fare»

- **Agente 1.7 per il PC della control room.** Va reinstallato con il pacchetto di Archivio cartella 150 → Scansione.
  - Oltre all'indice, legge il testo dei documenti che il gestionale gli chiede, in sola lettura.
  - Legge solo le sezioni D_Contratto, L_Verbali-Certificati e F_Contabilità (e I_ se è dei verbali) delle cartelle collegate ai contratti.
  - Formati: PDF, PDF firmati .p7m (anche con più firme), Word .docx, Excel .xlsx. I .doc e .xls vecchi no.
  - Le scansioni senza testo passano dal riconoscimento del testo (OCR) già presente in Windows: nessun programma da installare, il riconoscimento avviene sul PC.
  - Il testo va solo al gestionale, in HTTPS. Prima i file più recenti; 40 minuti a ogni giro, 20 se c'è anche la scansione dell'indice.
- **Proposte nella scheda del contratto**, riquadro «Dati letti dai documenti».
  - Con regole fisse: tipo di documento e data (consegna, sospensione, ripresa, ultimazione, SAL, certificato di pagamento, conto finale, collaudo o CRE, CEL), numero e importo del SAL, righe del CEL per categoria, CIG e CUP se il contratto non li ha, ribasso, oneri, giorni di consegna e durata, penale, repertorio, riserve.
  - Ogni proposta ha la frase del documento e il file. «Usa» apre l'evento già compilato, oppure scrive CIG, CUP o il campo solo se è vuoto, oppure registra la riga del CEL (e il CEL, se manca) con la quota nostra. «Scarta» la toglie.
- **IA su pulsante** «🤖 Proponi con l'IA» per un file (nuovo punto «Dati dai documenti del contratto» nell'elenco delle funzioni IA). Ogni valore deve avere le parole esatte del documento, che il programma ritrova nel testo; altrimenti lo scarta.
- Il testo resta compresso 45 giorni, poi si cancella; l'esito resta. Pagina Archivio cartella 150 → «Lettura dei documenti»: avanzamento e impostazioni (sezioni, OCR, lettura attiva).
- Il pulsante «📝 Note operative» ora si chiama **«📝 Da fare»**, ovunque.

## v276 — 09/12/2026 — Qualificazione SOA e CEL (fase 5, passi 1–3)

- **Pagina «Qualificazione SOA e CEL»** (menu Lavori).
  - **Attestazione**: caricata la n. 58776/17/00 del 27/03/2025 (La Soatech) dai PDF di Filippo. Categorie OG 1 II, OG 3 V, OG 8 IV, OG 9 II, OG 13 III-bis, OS 12-A VI, OS 24 III-bis, OS 34 II. Scadenza triennale 30/06/2027, quinquennale 30/06/2029, certificazione SICI fino al 21/06/2027. La 56443AL/17/00 resta come storico. Il riquadro «Documenti» serve per allegare i PDF.
  - **Promemoria** all'ufficio contratti 90 giorni prima della verifica triennale, del rinnovo e della certificazione. I giorni si cambiano; vanno verificati sul testo vigente.
  - **CEL**: il CEL si registra come evento del contratto. Qui si scrivono le sue righe: categoria, classifica, importo eseguito, quota nostra (raggruppamento o consorziata esecutrice), periodo.
  - **Conclusi senza CEL**: i contratti conclusi o scaduti senza CEL registrato, da recuperare.
  - **Per anno e categoria**: «certificato» dai CEL e «contabilizzato» dai SAL. Il contabilizzato è ripartito tra le categorie del contratto in proporzione agli importi del bando, come deciso; senza importi va tutto alla prevalente. C'è l'Excel e il dettaglio per ogni importo.
- **Consorzio Stabile 3 Emme** aggiunto tra le società del gruppo nei dati ANAC: IGSA ne fa parte come consorziata esecutrice.
- **Categorie delle riserve** modificabili dall'amministratore (Riserve dei contratti → Giorni e soglie).

## v275 — 09/12/2026 — Società del gruppo nei dati ANAC

- Un appalto aggiudicato a una società del gruppo (IGSA, GSA - Gestione Servizi Ambientali, Intergeos), anche come mandante, ora conta come nostro. Prima veniva segnalato «da verificare» come probabile subappalto. Nella riga si vede quale società del gruppo è aggiudicataria e con che ruolo.
- Elenco delle società del gruppo (codice fiscale e nome) nella pagina Dati ANAC, modificabile dall'amministratore.
- Casi da verificare: da 68 a 43 contratti. Restano quelli aggiudicati ad altri, cioè i probabili subappalti (Consorzio 3 Emme, AVR, De Zottis, Bigalli e altri).

## v274 — 09/12/2026 — Riserve dei contratti, eventi proposti dai nomi dei file, aggiudicatari ANAC

- **Riserve dei contratti** (fase 4, passi 1 e 2), con il nuovo permesso «Riserve dei contratti» (di base al titolare; agli altri lo date da Amministrazione → Permessi).
  - Riquadro «Riserve» nella scheda dell'accordo quadro e dell'attuativo: numero, categoria, fatto che la origina (anche un evento già registrato, come la sospensione), esito e importo riconosciuto.
  - Per ogni riserva le iscrizioni: verbale, ordine di servizio, registro di contabilità, SAL o conto finale, con l'importo di quel momento, «da esplicare» e il file della cartella 150. L'importo attuale è quello dell'ultima iscrizione; lo stato (bozza, iscritta, confermata nel conto finale) si ricava.
  - Pagina «Riserve dei contratti» (menu Lavori): elenco con filtri, termini, totali per contratto con la soglia dell'accordo bonario, giorni e soglie modificabili dall'amministratore.
  - Termini: iscrivere sul primo atto utile, esplicare entro 15 giorni, riportare nel SAL successivo, confermare entro 30 giorni dal conto finale. Compaiono anche in Scadenze dei contratti; promemoria all'ufficio contratti 3 giorni prima. Giorni e riferimenti da verificare sul testo vigente.
  - Nella scheda, i file della cartella del contratto con «riserv» nel nome, da collegare.
  - Nessuna intelligenza artificiale.
- **Eventi proposti dai nomi dei file** (fase 3b, passo 1). Nel riquadro «Eventi del contratto e scadenze», i file della cartella 150 che dal nome sembrano verbali di consegna, sospensione, ripresa e ultimazione, conto finale, CRE o collaudo, CEL, certificati di pagamento o SAL n. X. La data si prende dal nome; «Registra…» apre l'evento già compilato con il file. Il contenuto dei file non si legge.
- **Aggiudicatari ANAC**: dal file aggiudicatari (5,4 milioni di righe) caricate le 183 righe dei nostri 106 CIG.

## v273 — 09/12/2026 — Tolte le istruzioni IO-02.1 e IO-02.2

- Su richiesta di Filippo, tolte dalla documentazione aziendale le istruzioni IO-02.1 e IO-02.2 (aggiunte nella v270). Cosa resta da fare sui contratti è nelle «📝 Note operative» delle pagine (v272).

## v272 — 09/12/2026 — Note operative dei contratti

- Pulsante **📝 Note operative** nelle pagine Archivio della cartella 150, Dati ANAC dei contratti, Scadenze dei contratti e nel riquadro «Dati del contratto» della scheda dell'accordo quadro e dell'attuativo.
- Dentro c'è cosa resta da fare, con i numeri di oggi: proposte ANAC da applicare, CIG non validi, destinatari dei promemoria, modelli da approvare, contratti senza eventi, autorizzazione a fatturare per Autostrade, figure della stazione appaltante, cartelle da collegare. Le voci fatte diventano verdi.
- Sotto, «Mancano ancora»: lettura dell'archivio, classifiche SOA dal bando, file ANAC mancanti, collegamento PDND, domande della Fase 3b.

## v271 — 09/12/2026 — Correzione: pagine caricate due volte e scheda del dipendente che non si apriva

- **Causa.** Dalla v263 alla v270 l'indirizzo del programma nella pagina (app.js?v=…) era rimasto alla v262, mentre il server dichiarava la versione nuova.
  - Ogni pagina nuova (anche ogni scheda aperta in un'altra finestra) vedeva la differenza e si ricaricava da sola. Tutto veniva caricato due volte, compreso il personale (circa 8 MB di dati).
  - Il ricaricamento perdeva l'indirizzo della scheda (#strdip/…), quindi si apriva la tabella invece del dipendente.
  - Chi aveva in memoria il programma della v262 poteva non vedere le funzioni nuove.
- **Correzione.** Indirizzo aggiornato alla v271; ora la pagina si carica una volta e la scheda del dipendente si apre nella nuova finestra.
- **Prevenzione.** La pubblicazione ora si ferma se la versione della pagina non coincide con quella del server.

## v270 — 09/12/2026 — Istruzioni operative dei contratti Strade e dati ANAC completati

- **Documentazione aziendale**, sotto la PR-02 Contratti, due nuove istruzioni operative, con matrice, passi, registrazioni e indicatori calcolati:
  - **IO-02.1** Strade: archivio della cartella 150, dati del contratto, SOA, CPV e dati ANAC;
  - **IO-02.2** Strade: eventi, scadenze e solleciti dei contratti.
- **CIG mensili 2021–2025** presi dalla cartella Download di Filippo (60 file, 4,3 milioni di righe) e caricati con quelli del 2020: dati del bando per 160 dei 208 CIG. Proposte di CPV su 215 contratti.
- Mancano ancora i CIG del 2026, quelli del 2018–2019 e il file degli aggiudicatari.

## v269 — 09/12/2026 — Flusso esecutivo dei contratti: eventi, scadenze, solleciti (fase 3)

- **Eventi del contratto**, nella scheda di ogni accordo quadro e attuativo, con data, numero, importo, il SAL di riferimento e il documento (anche un file della cartella 150, cercato per nome).
  - Eventi: consegna, sospensione e ripresa, SAL adottato, certificato di pagamento, autorizzazione a fatturare, fattura, incasso, ultimazione, conto finale, collaudo o CRE, rata di saldo, svincolo, CEL.
- Nuova pagina **Scadenze dei contratti** (Strade e autostrade → Anagrafiche), con quattro schede:
  - **Scadenze**: per ogni passo aperto la scadenza calcolata (giorni del contratto, altrimenti quelli di base) e lo stato di promemoria e solleciti; si registra la chiusura del passo.
  - **Giorni e solleciti**: si cambiano giorni e regole senza toccare il programma.
  - **Modelli di lettera**: bozze parametrizzate con segnaposto (contratto, CIG, RUP, SAL, importi, scadenze, riferimenti); l'amministratore le approva e ogni modifica toglie l'approvazione.
  - **Destinatari interni**: chi riceve i promemoria per l'ufficio contratti e per l'amministrazione.
- Decisioni applicate, come nel documento:
  - tre livelli: promemoria interno (notifica, parte da solo ogni giorno), sollecito formale, messa in mora;
  - il gestionale prepara la PEC dal modello approvato e la apre nel modulo PEC collegata al contratto; la manda sempre una persona;
  - un solo sollecito per regola e scadenza.
- **Autorizzazione a fatturare** (per esempio Autostrade per l'Italia): nuovo campo dei dati del contratto. Se c'è, tra SAL e fattura compare il passo «autorizzazione a fatturare».
- La consegna di un accordo quadro che ha attuativi si segue sugli attuativi.
- Giorni e riferimenti di legge sono la proposta del documento: vanno verificati prima di usare le lettere. Gli 11 modelli sono da approvare.

## v268 — 09/12/2026 — Primi dati di ANAC caricati

- Caricati i file di ANAC mandati da Filippo:
  - categorie delle opere: 12,2 milioni di righe lette, 172 dei nostri 208 CIG trovati;
  - CIG pubblicati nel 2020 (12 file mensili): 4 dei nostri CIG.
- Le categorie che non sono SOA (FS servizi, FB forniture, 999 non definita, AA qualificazione propria) ora compaiono come «parte non SOA», non più come non riconosciute. Molti contratti sono di servizi con lavori scorporabili.
- Dal file dei CIG si prende il CPV segnato come prevalente.
- Le proposte non sono state applicate: le applica Filippo dalla pagina.

## v267 — 09/12/2026 — Collegamento automatico ad ANAC: prova dal server e strade ufficiali

- Nella pagina Dati ANAC dei contratti c'è il pulsante **«Prova il collegamento ad ANAC»** (solo amministratore).
  - Il server del gestionale fa due letture pubbliche di ANAC, senza credenziali e dichiarandosi come programma IGSA: la pagina del dataset delle categorie e l'interfaccia del catalogo.
  - Mostra se ANAC risponde o rifiuta; non salva dati.
  - Se risponde, il passo successivo è lo scaricamento mensile automatico.
- Strade per il collegamento automatico, in parallelo:
  - adesione di IGSA alla PDND e richiesta del servizio «Consultazione BDNCP» di ANAC;
  - richiesta ad ANAC di poter scaricare i dati aperti in automatico.
- Riquadro informativo aggiornato.

## v266 — 09/12/2026 — Dati ANAC dei contratti: SOA e CPV proposti dai dati ufficiali

- **Vocabolario CPV caricato**: 9.453 codici con descrizione italiana dal file ufficiale CPV 2008. Uno solo (03117140-7) non ha la descrizione italiana nel file e non è stato caricato.
- Nuova pagina **Dati ANAC dei contratti** (Strade e autostrade → Anagrafiche), con il riquadro informativo.
  - Si caricano i file pubblici di ANAC scaricati dal browser da dati.anticorruzione.it, in CSV o in zip: categorie delle opere, CIG per anno, aggiudicatari.
  - Il sito di ANAC non accetta letture automatiche, quindi non c'è un collegamento diretto.
  - Il file si legge nel browser, anche se è di qualche GB; al gestionale arrivano solo le righe dei nostri CIG (208 CIG validi).
- **Proposte per ogni accordo quadro e attuativo**: categorie SOA (prevalente e scorporabili) e CPV di ANAC, confrontati con quelli del contratto. Ogni contratto risulta «da applicare», «uguale», «uguale all'accordo quadro» o «diverso».
  - «Applica» o «Applica tutte le proposte» aggiungono le righe solo dove il contratto non ne ha. Quello scritto a mano non si tocca.
  - L'attuativo uguale al suo accordo quadro non riceve righe: vale quello dell'accordo quadro.
- **Da verificare**:
  - contratti in cui IGSA non è tra gli aggiudicatari (probabile subappalto: le categorie sono dell'appalto principale);
  - attuativi per cui ANAC indica un accordo quadro diverso da quello del gestionale;
  - categorie che ANAC scrive in un modo non riconosciuto.
- Senza CIG valido restano 65 contratti, da compilare a mano. Classifica e importo per categoria ANAC non li dà.

## v265 — 09/12/2026 — Cartella 150: agente dedicato sul PC della control room

- **Agente dedicato alla sola cartella 150_Cantieri**, da installare su un PC sempre acceso (la control room). Si scarica da Archivio cartella 150 → Scansione → «⬇ Scarica l'agente per la cartella 150».
  - Si installa a parte, in C:\IGSA\AgenteArchivio150, con l'operazione pianificata «IGSA Agente Archivio 150». Un agente di Project già presente su quel PC non viene toccato.
  - Non legge Project né Titano.
  - L'installazione controlla che il PC veda la cartella e fa una prova di 6 minuti.
- **Un solo PC fa le scansioni**: dal primo contatto dell'agente dedicato, gli altri agenti (per esempio GSABANB003) non leggono più la cartella. Nella scheda Scansione si vede quale PC è e si può togliere.
- **Prima lettura di continuo, anche di giorno**: l'agente dedicato fa una scansione dopo l'altra (2 ore e mezza ciascuna) finché non ha letto tutti i file, poi solo agli orari della notte per i file nuovi o cambiati. La prima volta rimanda l'elenco completo e sostituisce quello del PC di prima.

## v264 — 09/12/2026 — Dati del contratto d'appalto, SOA e CPV (fase 2 di gare, contratti, SAL e riserve)

- Nella scheda di ogni **accordo quadro** e **attuativo** c'è un nuovo riquadro «Dati del contratto d'appalto, SOA e CPV».
  - **Categorie SOA**: più righe per contratto, ognuna con categoria, ruolo (prevalente, scorporabile, subappaltabile), classifica richiesta e importo. Le 52 categorie OG e OS e le classifiche da I a VIII sono quelle del codice (allegato II.12).
  - **Codici CPV**: più righe, con ruolo principale o secondario, e ricerca per codice o per parole. Il vocabolario CPV si carica una volta dal file ufficiale europeo con il pulsante del riquadro (amministratore).
  - **Dati del contratto**:
    - identificazione: repertorio, PEC della stazione appaltante, codice univoco ufficio;
    - economici: importo a base, ribasso, oneri della sicurezza, importo massimo dell'accordo quadro, anticipazione;
    - pagamenti: termine, SAL a importo o a periodo, split payment;
    - tempi: consegna, durata, penali;
    - garanzie e polizze; revisione prezzi; collaudo o CRE.
  - **Figure**: RUP, direttore dei lavori, coordinatore della sicurezza, collaudatore della stazione appaltante, con email o PEC, e il nostro capo cantiere.
- **Attuativo senza ricopiare**: un campo vuoto vale quello dell'accordo quadro, scritto in grigio. Categorie, CPV e figure valgono quelle dell'accordo quadro finché l'attuativo non ne ha di proprie (pulsante «Imposta … proprie dell'attuativo»).
- **Controlli al salvataggio**: una sola categoria prevalente e un solo CPV principale; il SAL è a importo o a periodo, non entrambi; codice ufficio di 6 caratteri; percentuali tra 0 e 100.
- **Archivio cartella 150**: tre scansioni per notte (20:30, 23:30, 02:30, 2 ore e mezza ciascuna) invece di una. Alla prova di stamattina la lettura andava a circa 8 MB al secondo: con una scansione per sera la prima lettura dei 512 GB avrebbe richiesto una settimana, così circa tre notti.

## v263 — 09/12/2026 — Indice della cartella 150_Cantieri (fase 1 di gare, contratti, SAL e riserve)

- **Archivio cartella 150** (Strade e autostrade → Anagrafiche): l'indice dei 334.798 file della cartella 150_Cantieri. I file restano sul server dell'ufficio; nel gestionale ci sono cartelle, nomi, date, dimensioni e l'impronta di ogni file. Circa 80 MB di database.
  - **Cerca**: per parole del nome del file o delle cartelle, sezione (A_Gara, D_Contratto…), accordo quadro o attuativo, tipo di file, periodo. «Copia percorso» per aprire il file in ufficio da Esplora risorse. Degli zip si vede il contenuto senza estrarli.
  - **Documenti mancanti**: per ogni accordo quadro e attuativo, le sezioni trovate (con il numero di file) e quelle attese che mancano. Quali sezioni sono attese si sceglie nella scheda «Scansione». Proposta iniziale, da confermare:
    - accordi quadro: Gara, Aggiudicazione, Contratto;
    - attuativi: Contratto, Contabilità, Verbali-Certificati.
  - **Cartelle da collegare**: le cartelle con il codice nel nome (es. 063.001_…) si collegano da sole all'attuativo o all'accordo quadro, e nella prova sono 313. Le altre si collegano a mano, con proposte da CIG o codice del committente scritti nel percorso. La proposta è una regola fissa, non intelligenza artificiale.
  - **Doppioni**: file identici al byte in più cartelle, con lo spazio che occupano. Il gestionale non cancella nulla.
  - Nella scheda dell'accordo quadro e dell'attuativo: cartella collegata, sezioni presenti e mancanti, ricerca dei suoi file.
- **Agente 1.6.0**: lo stesso agente di Project, la sera alle 20:30, percorre la cartella in sola lettura e manda solo le differenze.
  - La prima volta legge tutti i file per l'impronta: circa 512 GB in più sere, al massimo 2 ore e mezza per sera. Poi legge solo i file nuovi o cambiati; un file spostato non si rilegge.
  - Se non riesce a leggere una cartella, i suoi file non contano come cancellati.
  - Avvisi agli amministratori (notifica ed email) se la cartella non si vede, se ci sono errori di lettura, se una scansione si interrompe o se l'indice non torna.
- Da fare in ufficio: lanciare Documenti\AgenteProject160\aggiorna_agente.ps1 come amministratore. Lo script aggiorna l'agente, scrive la cartella nel file .ini (chiede il percorso se non la vede) e fa una prova di 15 minuti.

## v262 — 09/12/2026 — Migrazione a Odoo, fase 3c: fatture con IVA e partite abbinate in Odoo di prova

- **Fatture con IVA**: 6.816 registrazioni di fatture 2026 sono ora fatture di Odoo con le loro imposte (6.420 d'acquisto, 220 note di credito fornitori, 162 di vendita, 14 note di credito clienti), quindi entrano nei registri IVA di Odoo.
  - Una fattura sostituisce la scrittura solo se Odoo dà gli stessi importi di Project conto per conto; le imposte registrano sugli stessi conti IVA di Project.
  - 614 restano scritture contabili, con il motivo: più aliquote non abbinabili con certezza alle righe, split payment (Project lo gira a parte), totali negativi.
- **Apertura per fattura**: per 270 clienti e fornitori il saldo al 1/1/2026 è diviso nelle fatture aperte dello scadenzario di Project, con la scadenza. Per 89 lo scadenzario di Project non dà lo stesso saldo della contabilità: in Odoo resta il saldo unico e sono nell'elenco da verificare.
- **Abbinamenti**: circa 9.100 partite (stesso cliente o fornitore, stesso anno e numero di partita di Project) abbinate tra fatture, note di credito e pagamenti.
  - Resta aperto ciò che è aperto in contabilità: clienti 6.607.451,01 € (139 righe), fornitori 17.076.245,71 € (2.460 righe).
  - Lo scadenzario di Project dà invece clienti 6.834.393,74 € e fornitori 17.959.851,14 €: la differenza è nello scadenzario di Project.
- **Quadrature**: dopo tutto questo, ancora nessuna differenza conto per conto.
- Elenco per l'amministrazione: Documenti\Migrazione_Odoo_da_verificare.xlsx (partitari da verificare, registrazioni rimaste scritture).

## v261 — 09/12/2026 — Migrazione a Odoo, fase 3b: contabilità 2026 in Odoo di prova, quadra conto per conto

- **Apertura al 1/1/2026**: una sola scrittura nel giornale «Apertura dei conti» (APE), che unisce le 3 registrazioni BA di Project senza i conti di riepilogo 05 (in Odoo non servono). Le righe di clienti e fornitori portano il loro partitario.
- **Registrazioni 2026**: 15.254 scritture in Odoo, una per registrazione di Project, riga per riga (conto, cliente o fornitore, dare, avere), con riferimento alla causale e al numero di Project. Non ci sono le 32 registrazioni con tutti gli importi a zero.
- **Quadrature**: la colonna «Saldo in Odoo» confronta Odoo con i saldi ufficiali di Project. Coincidono tutti i conti: apertura e movimenti 2026, nessuna differenza.
- **Restano da fare** per la gestione corrente:
  - fatture come veri documenti di Odoo, con le imposte, per i registri IVA e la liquidazione;
  - abbinamento di fatture e pagamenti (partite aperte);
  - passaggio continuo di anagrafiche e documenti dal gestionale a Odoo.

## v260 — 09/12/2026 — Migrazione a Odoo, fase 3a: anagrafiche contabili create in Odoo di prova

- **Prima nota 2026 di Project controllata**: 15.286 registrazioni e 58.663 righe. Coincidono al centesimo con i saldi ufficiali, conto per conto: apertura su 213 conti, movimenti mese per mese su 555 conti.
- **Creato in Odoo di prova** con il pulsante «⬆️ Crea in Odoo di prova» della pagina Migrazione (rieseguibile: salta ciò che c'è già):
  - **conti**: 837 con codici e descrizioni di Project; 3 conti di riepilogo non portati;
  - **imposte**: 79 collegate, attivate o create. Le indetraibili (4%, 10%, 22% al 100%, 22% al 50% e al 60%) hanno la quota indetraibile fuori dalla liquidazione;
  - **giornali**: 9 (vendite, acquisti, liquidazione e sezionali);
  - **termini di pagamento**: 69; 6 condizioni nascoste o bloccate in Project non portate;
  - **clienti e fornitori**: 1.489 codici, uniti per partita IVA o codice fiscale, con conto, pagamento, PEC, codice destinatario e IBAN. Alcuni esteri sono stati creati senza codice fiscale o partita IVA perché Odoo li ha rifiutati.
- Il gestionale scrive solo nel database della migrazione: se coincide con quello del collegamento normale, rifiuta.

## v259 — 08/12/2026 — Migrazione a Odoo, fase 2: clienti e fornitori, quadrature, prima nota 2026

- **Clienti e fornitori** (quinta tabella della migrazione). Sono 1.489: solo quelli usati nel 2025–2026 o con scadenze aperte (73 clienti, 1.416 fornitori).
  - Chi ha la stessa partita IVA o lo stesso codice fiscale diventa un solo contatto in Odoo, cliente e fornitore insieme: 36 codici vengono uniti.
  - Il programma controlla:
    - partita IVA (cifra di controllo) e codice fiscale;
    - indirizzo;
    - per i clienti, codice destinatario o PEC;
    - condizione di pagamento esistente.
  - 32 sono da decidere. Ci sono 20 codici di pagamento che non esistono in Project (B00D, PAG), 9 soggetti senza partita IVA né codice fiscale e 3 clienti senza codice destinatario né PEC.
- **Quadrature**: è il riferimento dai saldi ufficiali di Project.
  - Apertura al 1/1/2026: quadra (dare − avere = 0).
  - Movimenti 2026: 264,6 milioni in dare e in avere, su 588 conti.
  - Dopo l'importazione, accanto comparirà la colonna di Odoo con le differenze.
- **Agente 1.5.1**: manda prima nota dal 1/1/2026 (testate e righe) e scadenze, solo con i campi che servono. Il filtro nuovo è «da», cioè dal valore indicato in poi. Gli agenti più vecchi saltano questi archivi. Lo script di aggiornamento è in Documenti\AgenteProject151.

## v258 — 08/12/2026 — Migrazione a Odoo, passo 1: tabelle di corrispondenza (prova)

- **Database Odoo di prova** (igsa-srl-prova, Odoo 20 Enterprise con la localizzazione italiana: piano dei conti, fattura elettronica, Ri.Ba., CBI). È separato dal collegamento normale; in questo passo su Odoo si legge soltanto.
- **Amministrazione → Odoo → «Migrazione da Project a Odoo»**: quattro tabelle di corrispondenza. Il programma propone con regole fisse (non intelligenza artificiale), l'amministrazione conferma, corregge o rimanda («da decidere»), con nota ed Excel da far girare:
  - **Piano dei conti** (840 conti movimentabili): in Odoo si tengono codici e descrizioni di Project, così i controlli si fanno conto per conto; il tipo di conto di Odoo viene dal mastro; i conti clienti e fornitori diventano partitari. 34 sono da decidere: fondi di ammortamento, mutui, utile d'esercizio, rimanenze, conti «da assegnare».
  - **Codici IVA** (64): per ogni codice, l'imposta di vendita e quella d'acquisto di Odoo (stessa aliquota e natura della fattura elettronica). Le particolari (indetraibili, in deroga, leasing, beni strumentali, nature mancanti) vanno create.
  - **Registri IVA** (9): vendite, acquisti e liquidazione sui giornali di Odoo; i sezionali (CEE, inversione contabile, estero, ricevute) solo se la commercialista li vuole.
  - **Pagamenti** (75): rate e giorni dai dati di Project. Per 20 condizioni la descrizione non coincide con i dati (per esempio «15 gg» con 30 giorni impostati) o manca la percentuale dell'acconto: sono da decidere.
- **Storico acquisti di Project** (agente 1.5.0 installato): 163.143 righe dei documenti dei fornitori (2024–2026), 83.118 prezzi nello storico. 30.307 righe hanno articoli che non sono nell'anagrafica del gestionale e 19.202 righe non hanno prezzo.

## v257 — 08/12/2026 — Un altro fornitore vende a meno: avviso, cambio fornitore, ordine spacchettato; storico completo degli acquisti di Project

- **Avviso forte** (riquadro rosso) nella richiesta d'acquisto e nell'ordine al fornitore quando, per un articolo, un altro fornitore ha un prezzo più basso di quello scelto:
  - prezzi confrontati: listino ufficiale in vigore, ultimo prezzo del listino ricostruito degli ultimi 24 mesi, altre offerte della richiesta d'acquisto;
  - solo alla stessa unità di misura e al netto dello sconto;
  - per ogni riga: fornitore più conveniente, prezzo, documento e data, risparmio in euro e in percentuale.
- **Cosa si può fare**:
  - **Cambia fornitore**: tutte le righe al fornitore indicato (proposto solo se ha un prezzo per tutte le righe e il totale è più basso);
  - **Spacchetta**: ogni riga al fornitore più conveniente. Nella richiesta d'acquisto, dopo l'autorizzazione, c'è un pulsante «📄 Ordine a …» per ogni fornitore. Nell'ordine, le righe più convenienti altrove passano in nuovi ordini in bozza, uno per fornitore;
  - **Mantieni la scelta**: all'invio in autorizzazione e alla conferma dell'ordine serve il motivo, che resta nello storico della richiesta d'acquisto e lo vede chi autorizza.
- Nell'ordine al fornitore è ammesso anche il prezzo più basso di un altro fornitore (offerta, listino o storico), purché non superi quello autorizzato nella richiesta d'acquisto.
- **Storico completo degli acquisti di Project**: l'agente 1.5.0 manda le righe dei documenti dei fornitori (solo documento, data, fornitore, articolo, unità di misura, quantità, prezzo e sconti). Il gestionale le mette da solo nei listini ricostruiti a ogni giro. Per attivarlo va aggiornato l'agente con lo script in Documenti\AgenteProject150.
- Calcoli del programma, senza intelligenza artificiale: si propone solo un prezzo trovato davvero.

## v256 — 08/12/2026 — Listini fornitori ricostruiti con lo storico dei prezzi

- **Listini ufficiali**: c'erano già (Acquisti → Listini fornitori, con autorizzazione) e restano come prima; ora sono nella scheda «📒 Listini ufficiali».
- **Listini ricostruiti** (scheda «🧩 Listini ricostruiti»): per ogni fornitore, gli articoli che non sono nel suo listino ufficiale con i prezzi trovati man mano:
  - ordini, DDT, fatture e carichi del gestionale (non bozze, annullati o rifiutati; prezzo al netto dello sconto);
  - ultimi prezzi d'acquisto di Project, aggiornati a ogni sincronizzazione.
- **Storico**: ogni prezzo resta salvato con data, documento e quantità; cliccando un articolo si vede la sua storia, con ultimo prezzo, minimo e massimo. Si può esportare in Excel e confrontare con il listino ufficiale.
- **Richiesta d'acquisto**: nel confronto delle offerte, per ogni fornitore si propone prima il prezzo del listino ufficiale in vigore («📒 listino») e, se l'articolo non c'è, l'ultimo prezzo del listino ricostruito («🧩 ricostruito», con documento e data). Aggiungendo un fornitore il prezzo si compila da solo; nell'elenco vengono prima i fornitori con prezzi noti.
- Sono calcoli del programma, senza intelligenza artificiale: si propone solo un prezzo realmente trovato in un documento.

## v255 — 08/12/2026 — Il menu non si riduce più passando da una funzione all'altra

- **Il difetto.** Alcune pagine aprivano un altro menu e per rivedere tutto il menu bisognava tornare alla pagina iniziale:
  - pagine presenti in più divisioni o senza il prefisso dello stradale: Fornitori, Richieste d'acquisto, PEC, Tabelle da Project, Documentazione aziendale;
  - pagine di amministrazione: Collegamento Project, Intelligenza artificiale, Utenti.
- **Ora** il menu resta quello della divisione in cui si lavora, qualunque pagina si apra.
- Le funzioni di amministrazione sono raccolte nel menu **«🔐 Amministrazione ▾»**, sempre visibile a chi può amministrare: si aprono senza perdere il menu della divisione.

## v254 — 08/12/2026 — Visita in cantiere: persone dall'anagrafica, anche più di una (app 1.22.0)

- **App, Visite in cantiere → Dati della visita**:
  - «➕ Aggiungi persone dall'anagrafica»: si cerca per cognome o nome e si toccano le persone presenti, anche più di una di seguito; ognuna si può togliere con ✕ o segnare assente come quelle della squadra.
  - Nella visita senza programmazione il preposto si sceglie dall'anagrafica («🔍 Scegli il preposto»); il nome scritto resta solo per chi non è in anagrafica.
  - Il campo di testo resta solo per le persone non in anagrafica (altre imprese, committente).
- **Gestionale, scheda della visita**: «+ aggiungi una persona dall'anagrafica» con lo stesso funzionamento.
- Le persone aggiunte si salvano con il loro riferimento all'anagrafica (non come testo) e compaiono nella scheda e nella stampa del verbale con quelle della squadra.

## v253 — 08/12/2026 — Documenti delle barriere dal portale e scheda «Portale» nell'app (app 1.21.0)

- **Perché nella v252 non c'erano i PDF.**
  - La «scheda PDF» di ogni barriera del portale contiene solo gli stessi campi già mostrati (codice, km, tipologico, materiale, norma, produttore…).
  - I documenti utili sono quelli del **tipologico**: li ho trovati sul portale in questa versione.
- **Documenti dei tipologici delle barriere**, sotto ogni barriera nella scheda «🛣️ Portale»:
  - 🖼️ **Scheda del tipologico** (immagine della sezione tipo);
  - 📘 **Manuale di installazione**;
  - 📐 **Disegno**, quando il portale li ha.

  Per esempio H3BL-MARC2013 (Marcegaglia, classe H3) ha scheda, manuale di installazione e disegno.
  - Si prendono dal portale al momento dell'apertura (meno di un secondo), passando dal gestionale: non si salvano sul server e non occupano spazio su Hostinger.
  - Si aprono solo i documenti dei tipologici presenti nella lettura salvata della squadra.
- **App del caposquadra 1.21.0**: nella squadra c'è il pulsante «🛣️ Dal portale Autostrade».
  - Mostra la lettura salvata, con le barriere, gli altri elementi e i pulsanti Scheda, Manuale di installazione e Disegno.
  - I documenti aperti restano sul telefono.
  - Se l'ufficio non l'ha ancora letta, il caposquadra può premere «Leggi dal portale»; c'è anche «Rileggi».
  - L'ultima lettura resta sul telefono e si vede anche senza rete.
- Riquadri «ⓘ Come funziona» aggiornati.

## v252 — 08/12/2026 — Programmazione a schede e informazioni dal portale Autostrade per tipo di lavorazione

- **Programmazione più ordinata.** Ogni squadra ha ora le sue **schede**, ciascuna con un riepilogo nel titolo (numeri, ⚠, !):
  - 👥 **Squadra**: persone e mezzi, descrizione, turno;
  - 📍 **Luogo**: posizione, orari, segnaletica;
  - 🎯 **Produzioni**;
  - 📦 **Materiale**;
  - 📎 **Documenti**;
  - 🛣️ **Portale**.

  Nel titolo della squadra restano lo stato, gli errori e i pulsanti di validazione; i pulsanti 🎯 📦 📎 sono diventati schede.
- **Scheda «🛣️ Portale»** (committenti con il portale Autostrade attivo): i dati del portale che servono al tipo di lavorazione, sul tratto del cantiere.
  - **Barriere di sicurezza** della carreggiata e spartitraffico, con i km dentro il tratto: tipologico, funzione, classe, materiale, continuità, norma o catalogo, produttore, lunghezza, ultima ispezione, note del catalogo; i tratti senza barriera sono evidenziati.
  - **Elementi entro 250 m dal tratto**: opere d'arte, opere idrauliche e geotecniche, aree verdi, rilievo fitostatico, recinzioni, interferenze (es. linea aerea 132 kV), intersezioni, rischio idraulico, antirumore, impianti, piazzole, curve e dossi, cantieri SIV, piani nazionali.
  - Ogni elemento riporta il km del punto più vicino e la distanza.
  - Solo campi del portale, nulla di dedotto.
  - La lettura si salva con data e autore e si rilegge con «⟳ Leggi dal portale»; se la posizione o le scelte cambiano, la scheda segnala «da rileggere».
  - Riquadro «ⓘ Come funziona».
- **Tabella di conversione** in Squadre tipo → **🛣️ Dati dal portale**: per ogni tipo di lavorazione si scelgono i dati da mostrare. È già compilata, per esempio:
  - **Ripristino barriere**: barriere, opere, SIV, piani, interferenze, intersezioni;
  - **Disgaggio**: opere, presidi geotecnici e rocciosi, SIV, interferenze, rischio idraulico;
  - **Sfalcio**: aree verdi, opere, barriere, impianti, recinzioni, interferenze, piazzole;
  - **Potature**: rilievo fitostatico, aree verdi, linee aeree.

  Non sono compilati: Pulizia rete, Pulizia meccanizzata, Bonifica, Noleggio cassoni, Assistenza e guardiania.
- Prova sul portale: A14 km 7+200–7+800, carreggiata crescente, 14 barriere e 6 gruppi di elementi, in circa 30–40 secondi.

## v251 — 08/12/2026 — «Riallinea adesso» per Titano e avvisi (notifica + email) sui cambiamenti dei programmi collegati

- **Gasolio → Da Titano → «⟳ Riallinea adesso»**: l'agente rimanda tutti i file di Titano dal 1° gennaio al controllo successivo (entro 15 minuti); la scheda mostra quando è stato chiesto, da chi e quando l'agente l'ha eseguito, e la versione dell'agente. Serve l'agente 1.4.2.
- **Avvisi dei collegamenti esterni**: quando cambia qualcosa nel funzionamento o nella base dati di un programma collegato, gli amministratori ricevono una **notifica e un'email**:
  - **Project**:
    - struttura di una tabella cambiata (campi aggiunti, tolti o diversi), tabella nuova, tabelle sparite (un solo avviso per giro);
    - accesso rifiutato, giri mancati o interrotti, agente assente, conteggi diversi, molte eliminazioni;
  - **Titano**: righe dei file con un tracciato diverso, pompa nuova, agente che non legge la cartella, nessuna riga nuova da 4 giorni;
  - **Portale Autostrade**: accesso non riuscito, servizio che non restituisce più dati;
  - **Intelligenza artificiale**: chiave non accettata, modello non disponibile;
  - **GPS Record**: scaricamento automatico non riuscito.
- Lo stesso fatto non si ripete; le email dello stesso tipo partono al massimo una volta ogni 12 ore. Registro degli avvisi (schema 161); gli ultimi avvisi di Titano sono nella sua scheda.
- I riquadri «ⓘ Come funziona» dicono, per ogni collegamento, quali avvisi arrivano. Quelli di Project e Titano dicono anche dove sono i file dell'agente sul PC, quando funziona, cosa si può cancellare e come reinstallarlo.

## v250 — 08/12/2026 — «ⓘ Come funziona» per ogni collegamento esterno

- In ogni sezione di un collegamento esterno c'è un riquadro «ⓘ Come funziona il collegamento con …» con lo stesso schema: come funziona, cosa si aggiorna da solo, sicurezza, cosa devi fare tu, se non va.
  - **Project** (Amministrazione → Collegamento Project): agente sul PC GSABANB003 ogni 15 minuti, giri alle 06:30 e 13:30 o con «Allinea adesso», copia automatica. Le anagrafiche del gestionale si aggiornano invece con le Importazioni, decise da un amministratore.
  - **Titano** (Gasolio → Da Titano): stesso agente, file Scarico controllati ogni 15 minuti, tabella provvisoria e importazione a mano.
  - **Intelligenza artificiale**, **Odoo** e **GPS Record** (impostazioni di Record nel controllo giornaliero).
  - **Portale Autostrade (AGE)**: nella scheda del committente, accanto alla casella «Usa il portale Autostrade».

## v249 — 08/12/2026 — Titano: una riga per operazione anche quando Titano la corregge

- **Prima lettura completa.** L'agente 1.4.1 ha mandato tutti i file Scarico del 2026: 22.144 operazioni distinte.
- **Cosa è emerso.** Titano scrive l'operazione nel file del giorno e, nei file dei giorni dopo, può correggerne il mezzo e i km. Per esempio il 05/01 «mezzo 164, km 0», poi nel file del 15/01 «mezzo 272, km 71.707». Così la stessa operazione risultava due volte, una come «già nel registro» e una come «da importare».
- **Cosa cambia.**
  - Un'operazione è riconosciuta da pompa, giorno, ora, operatore e litri.
  - Le versioni successive aggiornano mezzo, km ed erogatore della stessa riga, tenendo sempre quella del file più recente.
  - Se la riga era già importata nel registro, viene segnata «corretta in Titano dopo l'importazione», da controllare.
  - Le righe già ricevute sono state unite (schema 160).
- **Situazione dopo l'unione.** 18.446 operazioni già nel registro e 3.411 da importare:
  - 2.506 delle pompe 01 e 02, che nel registro non ci sono;
  - le altre sono degli ultimi giorni, più pochi casi vecchi da verificare.
- Riquadro «ⓘ Come funziona» aggiornato.

## v248.1 — 08/12/2026 — Titano: tutti i file Scarico, non solo l'ultimo; agente più veloce

- La prima prova ha mostrato che Titano non scrive un file cumulativo ogni giorno: scrive un file Scarico per ogni giorno di scarico, di solito con le sole righe nuove (a volte con tutto lo storico). L'agente 1.4.0 mandava solo l'ultimo file e, per trovarlo, elencava tutta la cartella di rete: circa 18 minuti.
- Agente 1.4.1: cerca direttamente i file per nome del giorno (la prima volta dal 1° gennaio 2026, poi gli ultimi 10 giorni), senza elencare la cartella. Manda ogni file nuovo o cambiato, sempre in sola lettura, e ricorda quelli già mandati. Il programma scarta le righe già ricevute.
- Da aggiornare sul PC con lo stesso script di prima.

## v248 — 08/12/2026 — Collegamento con Titano (prelievo carburanti) in sola lettura, con tabella provvisoria

- **Come arrivano i dati, senza rischi per la rete**:
  - Titano scrive da sé ogni giorno il file Scarico_gg-mm-aaaa.txt nella sua cartella (\\gsarasrvapp\Titano).
  - L'agente del collegamento Project (versione 1.4.0), che gira già in ufficio, apre quel file **in sola lettura** solo quando cambia e manda le righe dell'ultima settimana al programma, collegandosi solo in uscita (HTTPS, con il suo codice).
  - Non si tocca il database di Titano, non servono sue credenziali, nella sua cartella non si scrive nulla, non si apre nessuna porta.
- **Mezzi e logistica → Gasolio → nuova scheda «Da Titano»** (tabella provvisoria, come richiesto):
  - le righe arrivano qui e **non entrano nel registro finché non si importano**;
  - quelle già nel registro (importate dall'Excel: stesso giorno, litri, tipo e cisterna) si riconoscono da sole («Già nel registro», 8.215 delle righe 2026); reimportare l'Excel dopo non duplica quelle arrivate da Titano.
- **Abbinamenti da confermare**:
  - **pompe** Titano → cisterne. 04 Ravenna; le pompe nuove dal 30/11 sono proposte dagli operatori che le usano: 19 Alfonsine (74%, da confermare), 20 Fiesso, 21 Olgiate, 22 Romagnano, 24 Valsamoggia, 26 Verona. La pompa 01 (tracciato diverso, dal 02/12) non ha una proposta;
  - **codici mezzo** di Titano → mezzi, attrezzature o cisterne mobili (travasi), con la proposta imparata da cosa c'era nel registro per quel codice e la percentuale dei casi;
  - «Conferma le proposte sicure» (almeno 90% dei casi e almeno 3 casi). Riquadro «ⓘ Come funziona»: non è intelligenza artificiale.
- **Importare**:
  - si scelgono le righe («Seleziona le pronte»), anche senza mezzo se serve, si scartano le prove (segnate «prova?») e si possono rimettere;
  - le righe di giorni che il registro ha già e che non vi corrispondono sono segnate «possibile doppione» (in Titano lo stesso carico a volte è registrato due volte) e non sono tra le pronte;
  - nel registro: origine «software», con ora, operatore, km e controlli ricalcolati; i carichi arrivano senza fornitore e DAS, da completare.
- Per attivarlo va aggiornato l'agente sul PC dell'ufficio (vedi istruzioni del rilascio).

## v247 — 08/12/2026 — Contabilizzazione, seconda versione; moduli ANAS e altri formati dello storico

- **Operativo → Contabilizzazione, giorno del cantiere**, nuovi pulsanti:
  - **«⏱ Proponi dai costi del giorno»**: le voci orarie con la quantità presa dalle ore di oggi di mezzi, tipi di mezzo e persone, solo dove lo storico ha una corrispondenza (presenza in almeno metà delle giornate con quella chiave, almeno 10 casi, di solito con le stesse ore). Se non ce ne sono, lo dice.
  - **«🤖 Proponi con l'IA»** (cantieri con listino; riquadro «come funziona»; nuovo punto IA «Contabilità del giorno», Opus):
    - l'IA riceve persone (numero e ore, senza nomi), mezzi e attrezzature con le ore, materiali, lavori della prestazione, lavorazioni eseguite dichiarate, produzioni attese, giornate storiche simili, voci del listino; nessun costo;
    - propone solo voci del listino; la quantità solo se si ricava dai dati, con il calcolo scritto: **il programma rifà il calcolo e controlla che ogni numero sia nei dati del giorno**, altrimenti toglie la quantità e la voce resta «da misurare»;
    - si aggiungono alla contabilità solo le voci spuntate e con la quantità; la scelta è registrata.
- **Le contabilità validate nel gestionale** entrano nel confronto delle giornate simili e nelle corrispondenze, con più peso delle giornate provvisorie del server; se le provvisorie si escludono, restano quelle del gestionale.
- **Nuova pagina Operativo → «Produzioni: obiettivo ed eseguito»**: per periodo e caposquadra, per ogni squadra le produzioni attese, le lavorazioni eseguite dichiarate, la percentuale, i motivi sotto l'obiettivo, se il preposto ha confermato di aver compreso; riepilogo per caposquadra e dei motivi; Excel.
- **Storico del server, altri formati caricati**: contabilità di un solo giorno («R_ - Contabilità», «Buca a caldo»), contabilità con intestazione diversa: 26 rapportini in più con le giornate (in tutto 11.186 giornate di 3.151 rapportini).
- **Moduli ANAS di pronto intervento** (cartella «Anas alta»): 253 moduli letti, **234 rapportini** nello storico del committente «ANAS S.P.A-Struttura Territoriale Emilia Romagna» con 241 giornate e le voci (data, turno, ubicazione, causa, azioni). Come per ogni importazione dello storico, i 36 codici di voce ANAS che non c'erano sono diventati articoli della tipologia «Articoli contabilità».
- Note operative aggiornate (cosa manca ancora: contabilità mensili della segnaletica, rapportini giornalieri lavori, rapportini digitalizzati senza numero).

## v246 — 08/12/2026 — Produzioni attese senza listino, riquadro «come funziona» dello storico, note operative

- **Correzione**: nelle produzioni attese di un cantiere senza listino il menu delle voci mostrava solo i titoli «A misura» e «In economia», vuoti. Ora senza listino non compaiono né il menu né «+ Voce»: c'è solo il motivo, che serve per validare la squadra. Nei menu non compaiono più gruppi vuoti.
- **«ⓘ Come funziona la proposta dallo storico»** nella finestra «Proponi da storico»: le due viste (tipo di lavorazione; giornate simili e ore di oggi), le regole delle «ore di oggi» e il fatto che non è intelligenza artificiale ma calcoli del programma. Accanto al pulsante 🤖 delle produzioni attese c'era già il riquadro dell'IA.
- **«📝 Note operative»** nelle produzioni attese, nella contabilità del giorno e nella finestra «Proponi da storico»: listini da collegare, costi orari mancanti, codici da abbinare (Excel), tipo di lavorazione dei cantieri, controllo delle voci «ore di oggi», giornate provvisorie, cosa manca ancora.

## v245 — 08/12/2026 — Giornate storiche dalle contabilità del server, proposte da giornate simili

- **Caricate le contabilità storiche del server (K:)**: 5.769 file letti (contabilità R‹numero› e rapportini digitalizzati di Project, cartelle CEBO 1–5, ADS, contratti).
  - Nel gestionale: **11.143 giornate di 3.126 rapportini**, con 27.194 voci del giorno e 85.149 righe di persone, mezzi e materiali (ore e costo); 94 rapportini nuovi aggiunti allo storico ASPI.
  - Base **provvisoria**: in Storico contabilità si escludono dalle proposte o si cancellano con un pulsante (solo amministratore).
  - I nomi delle persone non riconosciute nell'anagrafica non si salvano: solo ore e costo. Nessun allegato: per ogni giornata solo il percorso della cartella sul server.
  - Lasciati fuori per ora: moduli ANAS, contabilità mensili della segnaletica, file senza numero di rapportino.
- **Storico contabilità → rapportino**: nuova sezione «Giornate» con le voci di ogni giorno, persone, mezzi, materiali, costo e cartella.
- **«📊 Proponi da storico» nella contabilità del giorno e nella prestazione**: nuova vista «Giornate simili e ore di oggi».
  - Confronta la giornata di oggi (persone, mezzi e attrezzature con le ore, descrizione dei lavori, tipo di lavorazione, autostrada) con le giornate storiche e propone le voci delle più simili, con la quantità tipica e i rapportini di esempio («perché?»).
  - Per le voci orarie, la quantità presa **dalle ore di oggi** di quel mezzo o tipo di mezzo, solo dove nello storico quella voce compare in almeno metà delle giornate con quel mezzo e di solito con le stesse ore; il motivo dice quante giornate e in che percentuale.
  - La vista di prima, «Tipo di lavorazione», resta.
- **IA della programmazione («🤖 Proponi le voci»)**: riceve anche le persone e i mezzi programmati e le giornate storiche più simili con le voci contabilizzate quel giorno, da citare nel motivo. Elenco delle funzioni IA aggiornato.
- **55 codici di voce non trovati tra gli articoli** (1.433 righe, per esempio MZ.040.01, EB.007): conservati con il codice originale e fuori dalle proposte; Excel «Codici_contabilita_da_abbinare» con i candidati, da completare.

## v244 — 08/12/2026 — Collegamento con Odoo, parte 1: impostazioni e prova

- Nuova pagina **Amministrazione → Collegamento Odoo**, accanto a «Collegamento Project» (che resta): indirizzo di Odoo, database (su Odoo Online si ricava dall'indirizzo), utente e **chiave API**, salvata cifrata nelle impostazioni e mai mostrata.
- Pulsante **«Prova il collegamento»**, solo lettura su Odoo. Controlla:
  - che Odoo sia raggiungibile, e con quale versione;
  - l'accesso con utente e chiave;
  - le aziende presenti in Odoo;
  - i permessi di lettura su contatti, fatture, pagamenti e conti analitici.

  Mostra l'esito controllo per controllo, con l'errore di Odoo quando c'è.
- Dopo la prova si abbina ogni azienda del gestionale alla sua azienda di Odoo.
- Il gestionale parla con Odoo direttamente via internet (API esterna, disponibile nel piano Odoo «Custom»), senza agenti sui PC.
- Parte 2, dopo la prova riuscita: invio di clienti, fornitori e fatture, e ritorno dello stato dei pagamenti, su un'azienda di prova in Odoo.

## v243 — 08/12/2026 — Avanzamento delle proprie richieste d'acquisto nell'app (app 1.20.0)

- **Elenco «Richieste d'acquisto» nell'app**: per ogni richiesta lo stato colorato (arancio in corso, verde pronta o autorizzata, rosso annullata o rifiutata), «in parte pronta» se il magazzino ne ha già una parte, e la data dell'ultimo aggiornamento.
- **Scheda della richiesta**:
  - riquadro «a che punto è», in parole semplici: per esempio il magazzino sta verificando, il materiale è pronto dal … e va ritirato, l'ufficio acquisti chiede i prezzi, in autorizzazione in attesa di …, autorizzata e ordine fatto. Dice anche se una parte è già pronta in magazzino e mostra i documenti collegati (lista di prelievo, ordine);
  - le tappe con ✓, data, ora e persona: inviata, verificata dal magazzino, presa in carico dagli acquisti, chiesta l'autorizzazione, autorizzata. Se il materiale è tutto in magazzino: pronta dal …, ritirata. Se la richiesta è annullata o rifiutata c'è una ✕, e il motivo compare nel riquadro;
  - per ogni articolo, quanto è pronto in magazzino e quanto va acquistato;
  - lo storico con le note di magazzino e acquisti.
- Come nel gestionale, chi fa la richiesta non vede prezzi e importi: le note delle autorizzazioni, che possono contenerli, non sono nell'app.

## v242 — 08/12/2026 — Richieste d'acquisto modificabili fino alla richiesta di autorizzazione (app 1.19.0)

- Il richiedente può **modificare la RdA già inserita** (pulsante «✏️ Modifica la richiesta», nel gestionale e nell'app) finché l'ufficio acquisti non chiede l'autorizzazione ai titolari. Dopo la prima richiesta di autorizzazione non si modifica più, nemmeno se la RdA viene rimandata agli acquisti.
- Si possono cambiare righe (aggiungere, togliere, quantità, articolo, note), oggetto, descrizione, data di esecuzione e fornitore proposto. **Il cantiere non si cambia** (si annulla e si rifà).
- Se il magazzino ha già messo a disposizione una parte di una riga, quella riga non si toglie, l'articolo non si cambia e la quantità non scende sotto quella pronta (🔒 sulla riga).
- **Ogni modifica è registrata riga per riga**: riga aggiunta, tolta o modificata con il dettaglio «prima → dopo» (es. «quantità 10 → 15»), chi e quando. Le offerte delle righe tolte o con un altro articolo si cancellano; il totale si ricalcola.
- **Avviso all'ufficio**: notifica ed email a chi sta lavorando la RdA (magazzino se è ancora da verificare, ufficio acquisti dopo) e a chi l'ha presa in carico, con l'elenco delle modifiche.
- **Visibile nella RdA**: riquadro arancione «✏️ Modifiche del richiedente» con l'elenco e lo stato «da vedere / visto da … il …»; sulla riga l'etichetta «modificata» o «riga nuova»; nell'elenco delle RdA l'etichetta «✏️ modificata».
- **Presa visione**: l'ufficio acquisti preme «👁 Ho visto le modifiche»; **finché non lo fa non può chiedere l'autorizzazione**. Il magazzino, completando la verifica, prende visione da sé.
- Procedura PR-05 aggiornata.

## v241 — 08/12/2026 — Produzioni attese in programmazione, analisi costi-ricavi, lavorazioni eseguite (app 1.18.0)

Prima delle due versioni sulla contabilizzazione: l'obiettivo nasce in programmazione, il caposquadra lo conferma e lo rendiconta.

- **Voci del listino a misura o in economia**: il programma le classifica dall'unità di misura (ore e giornate = economia, il resto = a misura). Sulla voce di contabilità, in Anagrafica articoli, si può correggere: «a misura», «in economia» o «dall'unità di misura».
- **Programmazione → squadra → 🎯 Produzioni attese**:
  - il capo cantiere sceglie le voci del listino del cantiere e scrive le quantità obiettivo;
  - **la squadra non si valida** senza almeno una voce a misura o senza il motivo (pronto intervento, lavoro in economia, ordine all'ultimo minuto);
  - **🤖 Proponi le voci**, con il riquadro «come funziona»: guarda descrizione e tipo del cantiere, lavori della squadra, storico e voci già contabilizzate e propone **solo quali voci**, mai le quantità. Il programma scarta le voci che non sono nel listino e i motivi che citano dati assenti.
- **Analisi costi-ricavi subito**:
  - ricavi obiettivo = quantità × prezzo di listino con il ribasso;
  - costi = persone, mezzi e attrezzature della squadra per le ore programmate, ai costi orari del mese precedente;
  - si vedono margine, percentuale e semaforo (verde dal 15%, giallo da 0, rosso sotto);
  - **solo totali, mai il costo della singola persona**;
  - se mancano costi orari il semaforo è grigio e il programma dice che il margine non è attendibile.
- **App del caposquadra**: nella squadra c'è «🎯 Produzioni attese» con le voci e le quantità, senza prezzi. Il preposto preme **«Ho compreso l'obiettivo»** (registrato con chi e quando) e **non può prendere in carico** prima di farlo. Se l'ufficio cambia gli obiettivi, la conferma va rifatta.
- **Prestazione → 🎯 Lavorazioni eseguite**:
  - riporta le voci obiettivo e per ognuna va scritta la quantità fatta (anche 0);
  - sotto l'obiettivo il motivo è obbligatorio: meteo, chiusura negata, guasto mezzo, materiale mancante, ordine della direzione lavori, altro con nota;
  - si possono aggiungere altre voci del listino;
  - **senza lavorazioni eseguite la prestazione non si rende definitiva**;
  - nel gestionale la prestazione ha la stessa sezione, consultabile e modificabile.
- L'elenco delle funzioni IA (Amministrazione → Intelligenza artificiale e PR-19) comprende il nuovo punto «Voci a misura da programmare».
- Seconda versione, da fare: «Proponi dai costi del giorno» e «🤖 Proponi con l'IA» in contabilità, report obiettivo/eseguito.

## v240 — 07/12/2026 — Menu completo anche nella PEC

- Aprendo la PEC dalla divisione Strade e autostrade il programma passava al menu del Facility, e si vedevano solo Anagrafiche, Acquisti, Documenti, PEC e Impostazioni. Ora la PEC tiene il menu della divisione in cui si lavora, come Documenti e Note spese.

## v239 — 07/12/2026 — Note operative nei pernotti

- In Alloggi e pernotti c'è il pulsante «📝 Note operative», con le cose da fare:
  - latitudine e longitudine degli alloggi aziendali, per vedere la distanza nella ricerca;
  - strutture trovate sul web da creare come «struttura ricettiva» tra i fornitori prima di prenotarle.

## v238 — 07/12/2026 — L'IA non inventa nulla (regola e controlli), dove dormire per i pernotti

- **Principio fondamentale in PR-19, senza eccezioni: l'IA non inventa nulla.**
  - **Regola in ogni richiesta.** Il programma scrive in testa a *ogni* richiesta all'IA, in tutti i punti, la regola di usare solo i dati forniti e le pagine trovate e di dichiarare quello che manca. La regola non si può togliere dalle impostazioni.
  - **Controlli prima di mostrare la risposta:**
    - contestazioni e provvedimenti: ogni data, ora o numero che non sta nei dati della pratica è segnalato in rosso; le fonti non trovate dalla ricerca sono tolte, non più «da verificare»; i controlli finiscono anche nel parere salvato con la lettera;
    - CCNL: restano solo i valori e le infrazioni con le parole esatte del contratto, mostrate accanto;
    - articoli: solo articoli esistenti; descrizioni proposte con parole che l'utente non ha scritto sono scartate; motivi con dati non presenti non sono mostrati;
    - pernotti: vedi sotto.
  - **La decisione resta umana.** Nessun controllo automatico può escludere ogni errore di un modello linguistico, quindi nessuna proposta diventa un dato senza la lettura e il clic di una persona.
- **Dove dormire** (Pernotti → richiesta autorizzata → «🔎 Cerca dove dormire», solo gestionale):
  - **Richiesta:** latitudine e longitudine del punto (nuovi campi, facoltativi); se mancano si usano quelle del cantiere.
  - **Camere:** tutte singole, doppie dove possibile o fino a 3 per camera; il numero di camere è modificabile.
  - **Requisiti modificabili:** parcheggio per furgoni, arrivo tardi, colazione presto, distanza massima, prezzo massimo a persona per notte. Si salvano come predefiniti.
  - **Le nostre soluzioni, senza IA:**
    - alloggi aziendali con posti liberi in tutte le notti;
    - strutture già usate, con il prezzo medio pagato davvero nelle ultime prenotazioni e il costo stimato.
    Gli alloggi aziendali oggi non hanno le coordinate: compaiono a parte con la distanza sconosciuta.
  - **Link con i prezzi veri del giorno:** Booking (zona, date, persone, camere, ordinato per prezzo), Google Hotel e la mappa.
  - **🤖 Cerca altre strutture in zona**, con la ricerca web: il programma tiene solo le strutture che vengono da una pagina trovata davvero, il prezzo solo con la pagina da cui viene (indicativo, da confermare), indirizzo e telefono solo se si leggono nelle pagine. Mette in evidenza le 3 più economiche con un prezzo trovato e dice quante ne ha tolte.
  - **«Usa»** apre la prenotazione già compilata: struttura e, per le nostre, il prezzo. Le strutture trovate sul web che non sono tra i fornitori vanno create in anagrafica.
- Corretto un errore nei messaggi delle impostazioni delle visite: il nome del campo non compariva.
- La pagina del gestionale carica di nuovo il programma aggiornato: il numero di versione dello script era rimasto fermo alla v236.

## v237 — 07/12/2026 — Ricerca degli articoli con l'IA, doppioni, riquadri «come funziona», politica IA (PR-19), RdA dall'app (1.17.0)

- **Trova l'articolo nelle richieste d'acquisto** (gestionale e app): accanto a ogni riga c'è 🔎. Si scrive cosa serve come lo si dice in cantiere («disco per tagliare inox da 230»).
  - Prima cerca il programma, senza IA: descrizioni, misure, codici dell'articolo e dei fornitori, parole già usate da voi. Esclude le voci di contabilità.
  - Con **🤖 Aiutami a trovarlo** (anche con la **foto** dell'etichetta o del pezzo) l'IA mette in ordine solo gli articoli veri trovati dal programma, con il motivo e la probabilità. Fa al massimo 2 domande con le risposte a pulsante.
  - Si sceglie con un clic. Se nessuno va bene, la riga resta con la descrizione e la nota «articolo da creare»: lo crea l'ufficio acquisti.
- **Parole imparate**: quando si sceglie un articolo, il programma ricorda le parole usate (tabella `art_sinonimi`). La volta dopo lo trova da solo, senza IA.
- **Richieste d'acquisto dall'app** (🛒, app 1.17.0): cantiere (quelli programmati oggi per primi), cosa serve, entro quando, articoli con ricerca, IA e foto, invio agli acquisti. Il flusso è lo stesso del gestionale e serve il permesso RdA in modifica; il permesso dell'app è acceso per chi fa le RdA.
- **Controllo dei doppioni** nella scheda articolo: **🤖 Controlla se esiste già** dice per gli articoli simili «sembra lo stesso» o «variante», con il motivo e il pulsante «Apri». Propone anche descrizione, unità di misura e tipologia secondo la regola, ognuna con «Usa».
  - Non blocca: se si salva comunque, il programma chiede conferma e registra il possibile doppione.
- **Regola di scrittura delle descrizioni** proposta dall'analisi dei 7.150 articoli, modificabile in Amministrazione → Intelligenza artificiale. In sintesi: oggetto – caratteristiche – misure (230x1,9 mm, Ø 160 mm) – marca – «cod.» del produttore; unità di misura standard.
  - Oggi circa un terzo delle descrizioni ha il codice scritto in modi diversi (COD., cod., COD-) e le unità di misura sono disordinate (n, 1, UNO, mt…). Non ho cambiato nessun articolo esistente.
- **Riquadro «ⓘ Come funziona il pulsante 🤖»** accanto a ogni pulsante IA (contestazioni, CCNL, RdA, articoli): cosa fa, come funziona, dati inviati, modello, costo, «propone e non decide».
- **Amministrazione → Intelligenza artificiale**:
  - 5 punti con interruttore e «come funziona»;
  - **modello per punto**: Opus per i testi legali, Sonnet per gli articoli;
  - regola delle descrizioni;
  - registro con la **scelta finale dell'utente** dopo ogni proposta.
- **PR-19 «Uso dell'intelligenza artificiale»** nella documentazione aziendale contiene:
  - principi (solo su pulsante, solo nei punti programmati, solo proposte, decisione umana, nessun accesso al database);
  - dati;
  - amministrazione;
  - formazione;
  - errori;
  - tabella dei punti generata dal programma, indicatori e registrazioni;
  - **informativa ai lavoratori** (art. 11 L. 132/2025), da far validare al consulente del lavoro e da consegnare prima di usare l'IA nelle contestazioni.
- PR-17 e PR-19 sono collegate. Ho riorganizzato il codice delle RdA: un'unica funzione per gestionale e app, senza duplicazioni.

## v236 — 07/12/2026 — Contestazioni disciplinari e intelligenza artificiale (solo su pulsante)

Nuova voce Personale → Contestazioni disciplinari: la pratica va dalla richiesta al provvedimento e alla verifica in busta paga, secondo l'art. 7 della Legge 300/1970.

- **Richiesta**: la fa il capo cantiere, chi ha il permesso o chi è «responsabile» nell'organigramma aziendale. Contiene data e ora, cantiere o luogo, esposizione precisa del fatto, una o più persone (una pratica per persona, protocollo CD anno/numero-A, -B), testimoni e allegati. Se la prova viene da GPS o telecamere, il programma ricorda le condizioni dell'art. 4.
- **Chat della pratica** tra ufficio personale, richiedente e direzione: chi scrive avvisa gli altri.
- **Presa in carico** dell'ufficio personale. Il CCNL è proposto dal contratto in corso alla data del fatto.
- **Tabella delle infrazioni del CCNL**: si spuntano e vanno nelle «norme violate» della lettera. Accanto, il **riepilogo delle contestazioni precedenti**, con la recidiva limitata agli ultimi 2 anni e i documenti disciplinari già nella scheda del dipendente.
- **Lettere** (contestazione, provvedimento, chiusura senza provvedimento): partono dai modelli aziendali rivisti in chiave legale, modificabili in «Modelli delle lettere». Il percorso è: bozza → approvazione e firma del legale rappresentante (Amadei; la firma stampata è la sua immagine di firma) → stampa o Word → invio (a mano, raccomandata, PEC, email; WhatsApp solo come anticipo, con link personale e «aperto il…») → ricezione certa (data e modo).
- **Termini dal CCNL** (scheda «Codici disciplinari dei CCNL»):
  - giustificazioni (minimo 5 giorni);
  - primo giorno utile per il provvedimento;
  - termine ultimo;
  - 20 giorni per l'impugnazione.
  Il semaforo mostra la prossima scadenza e un avviso giornaliero va all'ufficio personale. Il programma blocca multe oltre 4 ore e sospensioni oltre 10 giorni, e oltre i massimi del CCNL.
- **Busta paga**: multe e sospensioni restano «da verificare in busta paga» finché l'ufficio paghe indica il mese; c'è un sollecito dopo 40 giorni.
- **Registro** stampabile (SA8000) e cronologia di ogni passaggio.
- **Intelligenza artificiale (Claude Opus 5.5)** lavora solo quando l'utente preme 🤖, in tre punti:
  - bozza della contestazione;
  - bozza del provvedimento;
  - codice disciplinare dal PDF del CCNL.
  Riceve dati senza nomi: il lavoratore diventa [LAVORATORE], dei testimoni si invia solo il numero e degli esempi solo il corpo. Restituisce la bozza e, a parte, un parere sintetico con fonti e giurisprudenza: le fonti non trovate con la ricerca web sono segnate «da verificare».
- **Amministrazione → Intelligenza artificiale**:
  - come funziona («mai usata senza richiesta dell'utente, solo nei punti programmati»);
  - i punti con interruttore;
  - chiave API cifrata;
  - modello;
  - limite di spesa mensile (50 USD);
  - spesa per mese e registro di ogni chiamata.
- **Archivio storico importato**: 117 pratiche (108 dalle cartelle, 9 solo dal registro Excel) e 434 file. Altri 3 file erano già nelle schede del personale e non sono stati duplicati.
- **Da completare a cura vostra**:
  - chiave API;
  - codice disciplinare di ogni CCNL (con il pulsante 🤖 dal PDF; mancano i PDF di Agricoltura TN, VCO, nazionale e Collaboratore);
  - immagine della firma di Amadei (pulsante «✍ La mia firma» nella pagina, visibile a chi approva);
  - ruolo dell'ufficio paghe nella divisione Strade (oggi nessuno ha il ruolo amministrazione nella divisione Strade).

## v235 — 07/12/2026 — Visite di sicurezza in cantiere (verbale di sopralluogo) collegate alla programmazione

Sostituisce il verbale di sopralluogo su carta/PDF. Funziona dall'app «IGSA lavoro» (1.16.0) e dal gestionale (Sicurezza → Visite in cantiere).

- **Dalla programmazione**: l'ispettore sceglie la squadra del giorno; luogo (autostrada, km, carreggiata), cantiere, lavoro, preposto, persone, mezzi e schemi vengono dalla programmazione, non si riscrivono. Nella programmazione c'è il bollino «🦺» con il numero di visite della squadra (apre le visite o ne inizia una). Si può fare anche una visita senza programmazione.
- **Checklist parametrizzata** (Impostazioni): voci del cantiere per gruppo (Segnaletica, Autorizzazioni a manovra, Personale e DPI, Emergenza, Moduli, Comportamenti: le 7 voci del vecchio verbale divise in 19) e voci dei mezzi (8, ripetute per ogni mezzo della squadra). Per ogni voce: gruppo, testo, «cosa guardare», gravità proposta, suggerimento del programma, ordine, attiva. Nomi e sigle degli esiti (NV, C, C/Cs, NC), gravità con i giorni per l'azione correttiva, tipi di visita e di azione si cambiano.
- **Per ogni voce**: esito, gravità se NC, nota (obbligatoria per NC) e foto (obbligatoria per NC dall'app, si può spegnere). Tolte le caselle «foto sì / foto no»: le foto sono attaccate alla voce.
- **Suggerimenti dal programma** accanto alle voci: abilitazioni e formazione scadute delle persone, preposto programmato, schede «3 minuti» e checklist compilate quel giorno (chi e a che ora), schemi e SIV, documenti e scadenze dei mezzi.
- **Mezzi**: una non conformità apre un'anomalia del mezzo (Anomalie mezzi, fonte «visita», con il rif. del verbale); se grave il mezzo risulta fermo.
- **Azioni correttive**: ogni non conformità del cantiere apre un'azione con il preposto come responsabile e la scadenza secondo la gravità (1, 7 o 30 giorni); si chiude scrivendo cosa è stato fatto e se ha funzionato (verifica di efficacia).
- **Sospensione dei lavori** per pericolo grave e immediato, con il motivo; **firme** con il dito del preposto (o il motivo se non firma) e dell'ispettore; posizione del telefono registrata.
- **Avvisi**: non conformità gravi e lavori sospesi subito al ruolo «Sicurezza»; esito al preposto (notifica nel programma e nell'app); il lunedì le azioni scadute.
- **Verbale stampabile** nuovo (rif. «VS 2026/n», esito colorato, voci verificate con foto, azioni, firme).
- **Copertura e statistiche**: preposti senza visita da più di N giorni, indice di conformità, voci con più non conformità, per mese e per ispettore.
- **Niente dati doppi**: nomi, cantiere, area, lavoro e persone si leggono da anagrafiche e programmazione; esito e conteggi si calcolano dalle voci; si salvano solo le voci verificate; una voce già usata nei verbali, se cambia testo, diventa una voce nuova.
- Permessi: «Sicurezza: visite in cantiere» (Modifica a sicurezza, titolare, direzione; lettura a capo cantiere e control room) e «App: visite di sicurezza» (ruolo sicurezza). Procedura PR-11 aggiornata.
- Schema 151.

## v234 — 07/12/2026 — Segnaletica tutta parametrizzata, note nella programmazione, tolta la traduzione automatica

- **Programmazione squadre → «📝 Note»**: cosa completare negli schemi segnaletici (catene di F.19, F.35, F.49 e degli altri schemi, posizioni dei cartelli sul disegno, dove si cambiano i parametri) e le quattro funzioni non ancora fatte (scelta automatica dell'F.15, ultima uscita aperta, trascinamento dei cartelli sul disegno, spazio a sinistra in base alle barriere).
- **Tabelle → Autostrade → Parametri**: ora si cambiano anche:
  - limite della strada usato se l'autostrada non lo indica, primo limite proposto, riduzione tra un limite e il successivo, limite più basso;
  - distanza minima dai pannelli a messaggio variabile, tolleranza per la piazzola, lunghezza della zebratura alla cuspide;
  - quali ostacoli evitare (gallerie, ponti e viadotti, corsie di accelerazione e decelerazione, svincoli, aree di servizio e di parcheggio);
  - soglie delle misure integrative (giorni per i delineatori e il radar, giorni per la segnaletica gialla e il fotovoltaico), passo dei cavalletti, franco dalla fine del raccordo.
  - I campi accettano qualsiasi numero intero nei limiti (prima il passo di 10 bloccava valori come l'arrotondamento a 10 m). Con 0 un parametro vale davvero 0 (es. tolleranza 0: nessuno spostamento).
- **Formazione**: tolta la «Traduzione automatica» delle domande (unico uso di intelligenza artificiale nel programma); resta il link a Google Traduttore. Cancellate le impostazioni della chiave.
- Schema 150.

## v233 — 07/12/2026 — Segnaletica: km di ogni cartello, ostacoli, memoria del tratto, Street View

- **Catena dei cartelli degli schemi** (Tabelle → Schemi segnaletici): ogni schema ha l'elenco degli elementi nel verso di marcia con la distanza dal precedente, come nel righello delle tavole (segnaletica integrativa, lavori, limiti, preavvisi, raccordo, frecce, ultima freccia di ogni testata, cavalletto, zona di lavoro, fine prescrizioni), il valore (limite, pannello) e il lato. Già scritte, dalle tavole del Disciplinare ASPI rev. 03/2025, per F.2, F.3, F.4, F.12, F.14, F.15, F.16, F.18 e F.36 (per F.19, F.35 e F.49 si scrivono a mano o col pulsante «catena di base» dove c'è). Si può indicare dove sta ogni cartello sul disegno per avere i km scritti sopra.
- **Programmazione → Segnaletica → «Cartelli e km»**: il km di ogni cartello dalla testata, arrotondato ai 10 m.
  - Un cartello che cade su galleria, ponte o viadotto, corsia di accelerazione o decelerazione, svincolo, area di servizio o pannello a messaggio variabile viene spostato entro 60 m, preferendo piazzole e zebrature alla cuspide e tenendo almeno 100 m dai vicini; se non c'è posto lo segnala.
  - Limite di velocità della strada (in Tabelle → Autostrade o sulla squadra): i limiti della tavola più alti vengono abbassati in progressione (es. strada a 90: 80, 60).
  - Km correggibili a mano (in giallo), «Torna ai km proposti», titolo del foglio proposto come nei fogli di Autostrade («A13 SUD dal KM … al KM … _ Chiusura 2-1 _ … · Notte 21/10/26»), fine dell'area di lavoro, stazioni o uscite chiuse (preavviso prima dell'ultima uscita aperta).
  - **Memoria del tratto**: «Posizionamenti già fatti su questo tratto» riprende i km di una squadra precedente con gli stessi schemi e la testata entro 300 m, spostati con la testata.
  - **Misure integrative** dalla durata e dal tipo di cantiere: coni o delineatori, segnaletica orizzontale e fotovoltaico oltre 7 giorni, «lavori a 3 km – possibili code» e radar oltre 2 giorni, cavalletti ogni 500 m, franco di 150 m.
- **Analisi del tratto** (portale Autostrade): con la sola corsia di emergenza chiusa niente «favorire il rientro» e mezzo integrativo a 50 m dal «lavori» (DdS 4/2025); «favorire il rientro» 1.000 m prima del primo elemento della catena (anche la segnaletica integrativa a 300 m); avviso del secondo operatore sul mezzo integrativo con più testate; fine del cantiere dopo la fine dell'area di lavoro.
- **Street View**: link accanto al punto di lavoro nella programmazione, ai punti del cantiere e a ogni cartello, già girato nel verso di marcia; anche nel foglio della segnaletica dell'app.
- Anteprima, stampa e foglio dell'app con titolo, tabella dei cartelli con i km, stazioni chiuse e misure integrative.
- Schema 149. Nessun dato cancellato.

## v232 — 07/12/2026 — Utenti del programma collegati ai dipendenti

- Collegati in automatico 21 utenti al loro dipendente (scheda del dipendente → «Timbrature e programma» → «Utente del programma»), solo dove il legame è certo: nome dell'utente uguale a cognome e nome di un solo dipendente dell'azienda, che non aveva già un utente. Ora quelle persone timbrano, chiedono ferie, note spese e pernotti e ricevono le notifiche come dipendenti.
- Non collegati: «admin» (Filippo Fenati è già collegato all'utente filippo.fenati) e alba.gentilini (nessun dipendente con quel nome). In anagrafica c'è anche un secondo «Fenati Filippo» potenziale (id 460), doppione da eliminare.
- Un utente può essere collegato a un solo dipendente per azienda: nel database c'è il vincolo e la scheda del dipendente avvisa a chi è già collegato.
- Schema 148. Nessun dato cancellato.

## v231 — 07/12/2026 — Accessori di sollevamento, anomalie anche delle attrezzature, qualità nel menu legale (app 1.15.0)

- **Nuova funzione «Accessori di sollevamento»** nel menu Sicurezza (accanto alle schede «3 minuti»), secondo la P15.000 e la P15.I01 rev. 01:
  - **elenco e scadenze** con il prossimo controllo (scaduto, in scadenza, mai controllato), sede (magazzino o mezzo), esito e azioni aperte; filtri per tipo, sede e stato;
  - **scheda** dell'accessorio: è un'attrezzatura con codice «AS-0001» e i dati propri (tipo, matricola o lotto, portata, lunghezza, colore, grado, bracci, fabbricante, norma, valori nominali per le misure), storico dei controlli con le foto, azioni correttive, documenti (dichiarazione CE, certificato, manuale). Non entra in programmazione, prestazioni e costi orari;
  - **controllo** dal gestionale o dall'app: checklist del tipo (domande sì/no e misure), il programma calcola l'esito minimo dai criteri di scarto (es. catena: dm = (d1 + d2) / 2 sotto il 90% di dn, allungamento oltre il 5%; gancio: apertura oltre il 110%). Esiti: idoneo, idoneo da tenere sotto controllo, non idoneo (fuori servizio). Con esito diverso da idoneo le note sono obbligatorie e si apre l'azione correttiva; il non idoneo avvisa subito il ruolo sicurezza;
  - **registro dei controlli**, **azioni correttive**, **dismessi** e stampa dei registri M015_001 e M015_002;
  - **targhette**: file SVG per il laser (codice e QR con correzione d'errore alta) e stampa; pulsante **«Note operative»** con le indicazioni per le targhette a basso costo e i passi per un accessorio nuovo;
  - **impostazioni**: tipi con checklist, periodicità e norma modificabili (si può ripristinare la checklist di base della famiglia), preavviso e colori dei trimestri.
- **Registro Excel importato**: 41 accessori (4 dismessi) e 20 controlli dai file M015_001 e M015_002, con l'ID del vecchio registro nella scheda. «ottimo» e «buono» = idoneo, «discreto» = da tenere sotto controllo, «ritirato» = non idoneo. Per le 5 brache «discreto» è aperta un'azione di ricontrollo: in 2 casi (AS-0012 e AS-0027) il registro riporta tagli, che con i nuovi criteri rendono la braca non idonea. Le catene hanno la portata in kN nel registro: va inserita in kg nella scheda.
- **Avvisi** ogni giorno al ruolo «Sicurezza»: controlli in scadenza (al preavviso e il giorno stesso) e, il lunedì, il riepilogo di quelli scaduti.
- **Persona competente**: nuovo tipo di nomina «Persona competente per il controllo degli accessori di sollevamento» (Organigramma e nomine); chi ce l'ha compare per primo tra i verificatori.
- **App 1.15.0**: pulsante «Accessori di sollevamento» (per i ruoli sicurezza e magazzino): QR letto dalla foto della targhetta (anche inciso chiaro su fondo scuro) o codice scritto a mano, checklist a pulsanti grandi con le misure, esito, note e foto; funziona anche senza rete.
- **Azioni correttive in una tabella unica** (prima era solo della formazione interna): la formazione continua come prima, gli accessori usano la stessa tabella con l'origine «sollevamento».
- **Anomalie mezzi e attrezzature** (nuovo nome): nel gestionale e nell'app si sceglie «Mezzo» o «Attrezzatura» e poi l'oggetto dall'anagrafica (niente più targa scritta a mano). Un'attrezzatura ferma compare come errore nella programmazione, come i mezzi.
- **Documentazione aziendale** (manuale, procedure PR-01…PR-18, allegati) spostata nel menu «Qualità, legale, assicurazioni»; la PR-07 richiama la P15. P15.000 e P15.I01 rev. 01 archiviate nella gestione documentale (Sistema qualità → Procedure e istruzioni).
- Schema 147. Nessun dato cancellato (la tabella delle azioni della formazione è stata rinominata, con i suoi dati).

## v230 — 07/12/2026 — Registro PEC, parte 1 (gestionale e app 1.14.0)

- **Nuova voce «PEC»** nel menu (Strade e Facility, una casella per azienda). Pagina come un programma di posta: cartelle a sinistra (da smistare, in entrata, in uscita, richieste di risposta, in attesa di lettura, da conservare, scartate, tutte; le mie PEC e quelle da riscontrare), elenco al centro con ricerca, PEC a destra. Frecce su e giù per passare da una PEC all'altra.
- **Niente PEC sul server**: la casella si legge in IMAP senza cancellare nulla (resta usabile in Outlook). Il programma salva solo la scheda (busta, testo, elenco degli allegati con l'impronta); gli allegati si aprono leggendoli dalla casella in quel momento. Lettura automatica ogni 5 minuti mentre il programma è aperto, o subito con «Leggi la casella».
- **Smistamento**: collegamenti (accordo quadro, attuativo, ODL, cantiere, documento, contratto, committente, fornitore, persona, mezzo, attrezzatura; più di uno), ufficio competente dall'organigramma aziendale, persone a cui mostrarla con «monitora lettura» e «riscontro entro». Il programma propone mittente (fornitore o committente), codici nell'oggetto, ufficio e persone dell'ultima PEC dello stesso mittente: si controlla e si smista, anche con «Smista e apri la successiva». La posta ordinaria o la pubblicità si scarta (si può ripristinare). Il numero di registro (E 2026/00001, U 2026/00001) si assegna allo smistamento o all'invio.
- **Destinatari** (gestionale e app): vedono la PEC solo dopo lo smistamento, ricevono la notifica, la lettura è registrata; «Riscontro dato» con una nota; «Chiedi di rispondere» con la bozza della risposta per lo smistatore.
- **Invio** dallo smistatore: nuova PEC (con collegamenti e ufficio obbligatori) o risposta (eredita collegamenti, ufficio e persone); la copia va nella cartella «Inviata» della casella. Le PEC inviate da Outlook si leggono dalla cartella «Inviata» e si smistano.
- **Ricevute** sotto la PEC come albero (accettazione, consegna per destinatario, mancata consegna) e stato della consegna nell'elenco. Le risposte dei corrispondenti si collegano da sole alla nostra PEC.
- **Conservazione**: le PEC smistate in entrata e quelle in uscita con l'esito della consegna diventano «da conservare»; l'invio a IX di Able Tech si collega appena arrivano le loro API (vedi docs/REGISTRO_PEC.md, con l'elenco delle cose da chiedere).
- **Casella** (pulsante «Casella», per lo smistatore): indirizzo, password (salvata cifrata), server IMAP e SMTP del gestore, cartelle; «Salva e prova» riconosce la cartella della posta inviata.
- Permesso «pec»: Modifica = smistatore (di base amministrazione), Sola lettura = vede tutte le PEC (di base titolare e direzione); gli altri vedono solo le PEC assegnate.
- Schema 146. Nessun dato cancellato.

## v229 — 07/12/2026 — Permessi per ruolo a tutta larghezza

- La tabella «Permessi per ruolo» usa tutta la larghezza della pagina, con colonne più strette (nomi dei ruoli su due righe se serve) e la scelta «Nessuno» al posto di «Nessun accesso»: con lo schermo largo tutti gli 11 ruoli delle Strade stanno senza scorrere in orizzontale. La colonna delle funzioni e l'intestazione restano ferme scorrendo.
- Schema invariato (145).

## v228 — 07/12/2026 — Organigramma aziendale: nomine per area nelle caselle

- La casella legata a un tipo di nomina (es. «Dirigente per la sicurezza») nell'organigramma aziendale mostrava solo le nomine valide per tutta l'azienda: la nomina di Luca Belotti è per l'area A14 e non compariva («nessuna nomina valida»). Ora compaiono anche le nomine per area, con le aree tra parentesi: «Belotti Luca (A14)». Vale anche per l'app e per la stampa del manuale.
- Schema invariato (145).

## v227 — 07/12/2026 — Ferie: niente doppia autorizzazione, app più veloce (app 1.13.1)

- **Ferie già autorizzate che tornavano da autorizzare**: il flusso ha due passi (direzione, poi ufficio personale). Chi può autorizzare anche il passo successivo (l'amministratore, o un ruolo presente in più passi) dopo il primo «Autorizza» si ritrovava la stessa richiesta da autorizzare. Ora con un solo «Autorizza» la richiesta passa tutti i passi che quella persona può autorizzare (nello storico: «stesso autorizzatore del passo precedente»); se il passo dopo è di altri, va a loro come prima.
- Le richieste già ferme in quella situazione sono state completate con l'aggiornamento (il dipendente riceve l'avviso «Ferie autorizzate»).
- **Velocità**: elenco «Da autorizzare», riquadro della home e dettaglio leggono flusso, ruoli e giorni una volta sola invece che per ogni richiesta (in prova con 220 richieste: elenco da 218 a 13 ms, home da 155 a 45 ms). Vale anche per la pagina Ferie e permessi del gestionale.
- **App 1.13.1**: dopo «Autorizza» o «Rifiuta» si torna all'elenco (la richiesta decisa non si riapre).
- Schema 145.

## v226 — 07/12/2026 — Correzione: campo «Persona» sovrapposto in Alloggi e pernotti

- Nei moduli di Alloggi e pernotti (assegnazione, nuova richiesta) i campi di ricerca (persona, ODL, cantiere…) occupavano più spazio della colonna e coprivano il campo accanto. Ora restano nella loro colonna.
- Schema invariato (144).

## v225 — 07/12/2026 — Correzione: voce di menu «Alloggi»

- La vecchia voce «Alloggi» (tabella degli alloggi nelle tabelle del personale, tolta con la v223) apriva la pagina delle tabelle del personale. Tolta; nel menu personalizzato il suo posto è preso da «Alloggi e pernotti».
- Schema 144.

## v224 — 07/12/2026 — Contratti e preventivi: righe di canone con quantità e totale, tariffe extra con importo, U.M. e note

- **Righe di canone** (sezioni «Canone»): voce, quantità, unità di misura, importo (numero), totale della riga (quantità × importo; quantità vuota = 1) e note; sotto le righe il **totale**, che si aggiorna mentre scrivi. Vale nei contratti (anche negli allegati scritti), nei preventivi e nei loro modelli.
- **Tariffe extra**: voce, importo come numero, unità di misura (es. ora) e note.
- Word e PDF di contratti e preventivi stampano le nuove colonne (quelle vuote non escono) e la riga del totale; nel PDF le parole troppo lunghe per la colonna vanno a capo.
- Dati esistenti convertiti: la tabella «CANONE MENSILE» dell'Allegato C dei contratti e del modello è diventata una sezione di canone; negli importi scritti a testo il numero è passato nel campo importo e il resto nelle note (es. «€ 21 (iva esclusa)» → 21 e «(iva esclusa)»; «Maggiorazione del 30%» resta nelle note, «€ … (IVA esclusa)» lascia l'importo vuoto).
- Il totale del preventivo (pulsante del valore totale e importo dell'elenco) somma i totali delle righe di canone.
- Schema 143. Nessun dato cancellato.

## v223 — 07/12/2026 — Alloggi e pernotti, parte 1: richieste, autorizzazione, prenotazioni, assegnazioni, fatture (Strade; app 1.13.0)

- **Nuova pagina Personale → Alloggi e pernotti** (Strade), con le schede Richieste, Nuova richiesta, Prenotazioni, Occupazione alloggi, Fatture da ricevere, Alloggi aziendali, Assegnazioni.
- **Richiesta di pernotto** (documento RPN): zona, prima notte e partenza, per cosa serve (accordo quadro, attuativo, ODL, cantiere, oppure corso o visita medica del calendario), persone dall'anagrafica (con date diverse per persona se serve), note. La fa il capo cantiere dall'app o dal gestionale; va in autorizzazione alla direzione con un solo passo (flusso «Richieste di pernotto» in Amministrazione → Flussi autorizzativi). Una volta autorizzata, la control room riceve la notifica.
- **Prenotazione** (documento PRN, solo da una richiesta autorizzata): in hotel o B&B, cioè un fornitore di tipo «Struttura ricettiva» (nuovo tipo di fornitore), con prezzo a notte senza IVA, IVA (10% proposta), codice di prenotazione, ora entro cui gli ospiti confermano la presenza, VdS e CdC di Project, conto e voce dell'analitica; oppure in un alloggio aziendale, con il controllo dei posti notte per notte. Una richiesta si può prenotare in più strutture; la richiesta diventa «prenotata» quando tutte le notti sono coperte. Annullando la prenotazione le persone tornano da prenotare.
- **Analitica**: il centro di costo è la persona (il cantiere resta come riferimento); la prenotazione è un impegno, la fattura lo rende definitivo.
- **Fatture da ricevere**: le notti in hotel non ancora fatturate, per hotel e mese; quando arriva la fattura si genera la fattura del fornitore (FF) per hotel e mese, che evade le prenotazioni e passa a Project.
- **Alloggi aziendali**: tipo (di proprietà o in affitto, con il contratto passivo dell'affitto), indirizzo, comune, provincia, coordinate (serviranno per la conferma serale della presenza), posti letto, area.
- **Assegnazioni con il periodo** (dal, al; senza fine finché non si chiude), con il controllo che la persona non sia in due alloggi e dei posti. Il vecchio campo «Alloggio» della scheda dipendente non c'è più: gli alloggi attuali sono diventati assegnazioni da oggi (68 in produzione) e la scheda mostra l'alloggio in corso, in sola lettura. Le prenotazioni in un alloggio aziendale creano le loro assegnazioni.
- **Occupazione alloggi**: per ogni alloggio e notte quante persone ci dormono (e chi, passando il mouse), verde, giallo o rosso rispetto ai posti; sotto, chi è in hotel nel periodo.
- **App 1.13.0**, pulsante «Pernotti» (di base capo cantiere, titolare, direzione, control room): chiedi un pernotto, le mie richieste con dove è stato prenotato (indirizzo, mappa, telefono, codice), da autorizzare per la direzione (con il numero sul pulsante della home).
- Richieste e prenotazioni non si cambiano dai Documenti: solo da questa pagina.
- Permessi: «alloggi» (control room, direzione e titolare modificano; capo cantiere, amministrazione e personale vedono) e, nell'app, «app_pernotti».
- Prossimo passo (v224): avvisi della prenotazione via WhatsApp (modello da approvare in Meta), email e app al capo cantiere e agli ospiti; conferma della presenza ogni notte con la posizione (hotel entro l'ora indicata, alloggi entro 24 ore, parametro; non serve con le ferie); quadro «dove dorme stanotte»; RdA dall'app con le offerte dei fornitori.
- Schema 142. Nessun dato cancellato (l'alloggio del dipendente è passato nelle assegnazioni prima di togliere la colonna).

## v222 — 07/12/2026 — Preventivi del Facility: righe da trascinare

- Nelle tabelle delle sezioni «Offerta» (canone) e «Tariffe» (tariffe extra) del preventivo ogni riga ha una maniglia ⠿ a sinistra: trascinandola (con il mouse o con il dito) la riga si sposta; l'ordine si salva con il preventivo. Vale anche nel modello del preventivo e nelle sezioni dei contratti.
- Schema invariato (141).

## v221 — 07/12/2026 — Note spese: app e gestionale (Strade e Facility; app 1.12.0)

- **App** (pulsante «Note spese», di base per capi cantiere, titolari e direzione; non per operai e capisquadra): «Nuova spesa» → tipologia (con il limite scritto sotto) → data e ora, importo, come hai pagato (carta personale, carta aziendale, carta carburante, Telepass: niente contanti), documento (scontrino, fattura intestata all'azienda, ricevuta), esercente, i campi della tipologia (persone al pasto e ospiti, notti, targa, litri e km del contachilometri, km percorsi per l'auto propria), cantiere se la spesa è per un cantiere, note, foto del documento e della ricevuta del POS (obbligatoria dove serve). Al salvataggio il telefono prende la posizione; senza rete la spesa resta sul telefono e parte da sola. Nella stessa schermata le note dei mesi con gli esiti, le eccedenze, la risposta ai chiarimenti, l'eliminazione (finché non è verificata) e l'invio all'amministrazione.
- **Controlli automatici** su ogni spesa: limite della tipologia (per spesa, per persona, per notte, al giorno, al mese) con l'eccedenza; posizione al momento della registrazione confrontata con la posizione del mezzo in Record a quell'ora (il mezzo della spesa o quello guidato dalla persona quel giorno; quando ci sarà il modulo delle assegnazioni, quello assegnato), altrimenti con il cantiere; possibili doppioni (stessa foto o stesso importo e giorno); spesa in un giorno di ferie; carburante il giorno in cui il mezzo ha preso gasolio dalla cisterna e km lontani da Record; registrazione tardiva; fattura da registrare.
- **Gestionale, Personale → Note spese**: elenco per persona e mese (da verificare, inviate, approvate, rimborsate); scheda con le foto accanto ai dati, avvisi, posizione con la mappa; per ogni spesa approva, chiedi un chiarimento (notifica alla persona, che risponde dall'app), rifiuta; cambia tipologia; centro di costo sulla persona o su un cantiere; approva l'eccedenza; imponibile; originale ricevuto. Con tutte le spese verificate si approva la nota: il costo va in analitica (centro = la persona; poi il ribalto a ore).
- **Fatture**: per le spese con fattura intestata all'azienda si genera la fattura del fornitore (fornitore, numero, data, IVA), già pagata dal dipendente; passa a Project, che la abbina a quella dello SDI. Il costo in analitica passa dalla nota alla fattura.
- **Rimborsi in busta**: per il mese, rimborso esente e imponibile per persona (solo le spese pagate con la carta personale, senza l'eccedenza non approvata), file CSV per il consulente delle paghe, «segna rimborsate nella busta del mese».
- **Tipologie e limiti** (parametri per divisione): 15 tipologie iniziali con limiti da sistemare (es. pranzo 30 € a persona, cena 35 €, alloggio 100 € a notte, auto propria 0,40 €/km), campi da chiedere, ricevuta del POS obbligatoria, conto e VdS di Project, voce dell'analitica.
- **Le mie spese** anche dal gestionale, per chi ha la scheda dipendente (es. Facility, che per ora non usa l'app).
- Permessi: «note_spese» (amministrazione modifica; titolare e direzione vedono) e, nell'app, «app_note_spese».
- Schema 141. Nessun dato cancellato.

## v220 — 07/12/2026 — Contabilità analitica, parte 3: ribalti sui cantieri e costo del personale (Strade)

- I SAL sono provvisori, come la contabilità: il livello «maturato» non c'è più (anche nel database).
- Scheda «Ribalti», per mese: per ogni tipo di centro da ribaltare il costo del mese (consuntivo, per voce di spesa), quanto si può ribaltare, quanto è stato ribaltato e lo stato (da fare, fatto, da rifare se dopo sono cambiati costi o ore). Si esegue un tipo o tutti; si rifà o si toglie.
- Driver: **ore** dei documenti prestazione per persone, mezzi e attrezzature; **km** dei documenti prestazione per le cisterne (i litri erogati dalla cisterna ai mezzi nel mese × i km di quei mezzi sui cantieri); **percentuali a mano** per le gare (si indicano nella stessa scheda, fino al 100%).
- Traccia: le scritture del centro d'origine restano; sul centro va un accredito per voce e sui cantieri le quote con il riferimento al centro d'origine e la quantità del driver (es. «10 ore su 19,42»). Quello che non ha driver resta sul centro.
- Scheda «Movimenti»: casella «con i ribalti» (senza = i costi restano su mezzi, persone, cisterne…); dalle righe di ribalto un pulsante apre le scritture del centro d'origine.
- Scheda «Costo del personale»: ogni mese si carica il file Excel; si sceglie la colonna della persona (codice fiscale, codice di Project o cognome e nome) e per ogni colonna di importi la voce di spesa; «Verifica» mostra persone abbinate, totale, righe non abbinate e l'eventuale import precedente; «Importa» scrive il costo definitivo del mese sul centro di ogni persona (un nuovo import dello stesso mese sostituisce il precedente). Poi il ribalto delle persone a ore lo porta sui cantieri.
- I mesi chiusi non si toccano: ribalti e import solo nei mesi aperti.
- Schema 140. Nessun dato cancellato oltre al livello «maturato» (in produzione non c'erano righe).
- Da fare in seguito: gestione dei mezzi (ammortamenti, manutenzioni dell'officina interna) come nuove fonti di costo dei mezzi; ricavi maturati e budget; esportazione verso Project quando arriva il tracciato.

## v219 — 07/12/2026 — Contabilità analitica, parte 2: registrazioni dai documenti, livelli, competenza, chiusura dei mesi (Strade)

- I documenti dello stradale scrivono l'analitica da soli: una testata per documento e righe per mese di competenza, ognuna legata alla riga del documento. Quando il documento o la sua evasione cambia, le righe si riscrivono.
- Livelli: **impegnato** (ordini a fornitore e ordini cliente non ancora consegnati), **provvisorio** (DDT, contabilità dei cantieri, RP, DDT a cliente), **maturato** (SAL non fatturati), **definitivo** (fatture e scarichi di magazzino). Ogni riga conta una volta sola: la parte evasa da un documento successivo passa al livello dopo (es. DDT provvisorio → fattura definitiva, al prezzo della fattura).
- Competenza: il periodo della riga se c'è (ripartito sui mesi in proporzione ai giorni, l'arrotondamento all'ultimo mese); per la contabilità il giorno del lavoro; per gli ordini la consegna prevista; per fatture e SAL il documento provvisorio di origine (es. la fattura che evade un DDT di novembre è di novembre).
- Magazzino: la merce che entra a magazzino (articoli che movimentano) non è un costo quando si compra; diventa costo del cantiere allo scarico (al cantiere o in vendita), al **costo medio ponderato** continuo, calcolato con il prezzo della fattura del fornitore (o del DDT finché la fattura non c'è). Se arriva la fattura, gli scarichi successivi si ricalcolano.
- RP di formazione, visite e mezzi: centro di costo proposto = la persona o il mezzo dell'evento.
- Chiusura dei mesi (scheda «Chiusura dei mesi»): un mese chiuso non cambia più; se poi cambia un documento di quel mese, la differenza va come **rettifica** nel primo mese aperto, con il riferimento al mese chiuso. Si chiude in ordine e si riapre solo l'ultimo chiuso (le rettifiche tornano nel loro mese). Pulsante per riscrivere l'analitica da tutti i documenti.
- Scheda «Movimenti»: per centro di costo e voce di spesa, colonne per livello e consuntivo, ricavi, costi e margine del centro; clic su una voce per vedere le registrazioni (mese, giorni, rettifica, documento) e sotto ogni registrazione la riga del documento; il documento si apre in un'altra finestra.
- Gli id delle righe dei documenti ora restano gli stessi quando il documento si modifica: servono al legame con l'analitica e alla quadratura con Project.
- Annotato per Project (docs/MIGRAZIONE_PROJECT.md): id di testate e righe nell'esportazione per la quadratura e per trovare in Project quello che manca nel gestionale; ritorno delle scadenze pagate e non pagate per incassi e pagamenti.
- Schema 139. Nessun dato cancellato. In produzione non ci sono ancora documenti che scrivono l'analitica.

## v218 — 07/12/2026 — Contabilità analitica, parte 1: piano delle voci, centri di costo, analitica sulle righe (Strade)

- In Controllo di gestione c'è la nuova pagina «Analitica: voci di spesa e centri di costo», con tre schede: Voci di spesa, Tipi di centro di costo, Centri di costo. Si gestisce con il nuovo permesso «str_analitica», che di base vale come i costi orari.
- Il piano è caricato dal tuo file: 21 gruppi e 62 voci, ognuna con la natura (costo o ricavo) e i tipi di centro di costo ammessi; 10 tipi di centro (Cisterne a km; Mezzi, Persone e Attrezzature a ore; Gare a percentuali; Alloggi, Sedi e Generale nel bilancio d'area; Cantieri diretti).
- Il centro di costo non è più solo il cantiere: è un'anagrafica di un tipo (cantiere, mezzo, persona, attrezzatura, cisterna, alloggio) oppure un centro libero (sede, generale, gara). Quelli legati alle anagrafiche si creano da soli la prima volta che si usano. Ogni centro può avere un'area di bilancio; se non la ha, vale quella dell'anagrafica.
- Sull'articolo si indica la voce di spesa dell'analitica. Sulle righe dei documenti dello stradale compare una riga «Analitica» con voce di spesa e centro di costo: la voce arriva dall'articolo, il centro dal cantiere della riga (se la voce ammette i cantieri). Il centro si cerca per nome tra i tipi ammessi dalla voce. I documenti generati da altri (OF dalla RdA, DDT, fatture) si portano dietro voce e centro.
- Controlli: una voce di ricavo non va su un documento passivo e viceversa; un centro di tipo non ammesso dalla voce viene rifiutato (es. gasolio solo su cisterne).
- Le VdS, i centri di costo e i conti di Project restano dove sono e servono solo per passare i documenti a Project.
- Nel menu personalizzato la voce nuova è stata messa accanto ai costi orari, in «Controllo di gestione».
- Schema 138. Nessun dato cancellato.
- Prossimi passi: registrazioni di analitica (testate e righe) scritte dai documenti, con competenza per mese ripartita a giorni, movimenti provvisori (DDT e scarichi) e definitivi (fatture), impegni dagli OF, chiusura del mese con rettifiche e vista con le righe di documento di origine; poi ribalti e ricavi maturati.

## v217 — 06/12/2026 — Facility: ordini, DDT e fatture fornitore dalle RdA (rilascio 4b)

- Nel Facility, menu Acquisti, c'è la nuova pagina «Ordini, DDT e fatture». È la stessa gestione documenti di Strade (testa e righe, evasione riga per riga), limitata ai tipi del ciclo passivo e attivo Facility: OF, DF, FF, FT.
- Gli ordini fornitore si generano solo da una richiesta d'acquisto autorizzata, con il prezzo preso dal listino o dalla riga del documento precedente. Dall'OF si passa al DDT e poi alla fattura fornitore.
- Sulla fattura fornitore ci sono la richiesta di pagamento e lo stato pagata/non pagata, come in Strade.
- I documenti creati nel Facility restano nel Facility: Strade non li vede e viceversa. Il cantiere si sceglie tra i cantieri Facility. Causale di magazzino, luoghi, caposquadra e voce di elenco non compaiono perché servono solo in Strade.
- Nuovi permessi Facility: «documenti_cicli» per la pagina e «documenti_pagamenti» per segnare i pagamenti. Valgono già come i permessi RdA e rate esistenti.
- Schema invariato (137). Nessun dato cancellato.

## v216 — 06/12/2026 — Facility: fatture vere dalle rate e dagli extra (rilascio 4a)

Richiesta di Filippo: nel Facility togliere l'indicazione della fattura nelle rate generate e inserire la fatturazione vera e propria dalle rate; lo stesso per gli extra (non si segna più la fattura ma si genera), sempre in fattura a parte; cancellare ciò che diventa obsoleto.

- **Rate** (Contabilità → Rate da fatturare): si scelgono le rate di un cliente di fatturazione e «Genera la fattura»: nasce la fattura (documento FT, una riga per rata con cantiere e periodo). Il numero è quello interno; il numero fiscale lo darà Project. «Togli dalla fattura» rimette la rata tra quelle da fatturare (la fattura vuota si elimina). Una rata non si fattura due volte.
- **Extra** (Rapportini): sui rapportini fatturabili si spunta «in fattura» e «Genera le fatture degli extra»: una fattura per cliente di fatturazione, **separata dalle rate**, con una riga per richiesta extra (valore delle righe rendicontate o importo della richiesta, meno quanto già fatturato). I rapportini diventano «Fatturato» con il numero della fattura; «Togli dalla fattura degli extra» li riporta a «Fatturabile». Non si segna più «fatturato» a mano.
- Permesso «Rapportini: generare le fatture degli extra» (prima «segnare Fatturato»).
- **Dati di prima:** i numeri di fattura scritti su rate e rapportini sono diventati fatture (una per azienda, cliente, numero e data) con il numero di prima come riferimento fiscale.
- **Tolti** dal programma e dal database: numero, data e importo della fattura sulle rate (l'importo sta nella riga della fattura), numero, data, «fatturato il/da» sui rapportini, la finestra «Segna come fatturato» e quella con il numero della fattura delle rate. Copia di sicurezza cifrata.

Database: schema 137. Provato in locale: fattura da tre rate, rata già fatturata, togliere una rata, fattura extra da due rapportini con il valore rendicontato, passaggio a fatturato a mano rifiutato, togliere un extra; migrazione dei numeri di prima simulata e verificata. Dati di prova tolti. In produzione: controlli integrità invariati (105).

## v215 — 06/12/2026 — Contratti passivi, rate da fatturare, fatture del fornitore e pagamenti (rilascio 3)

Richiesta di Filippo: introdurre i contratti passivi (solo Strade) con il processo autorizzativo, testata e righe con VdS e centro di costo di Project, periodo, canone e frequenza; dai contratti si generano le fatture passive (rate come nei contratti attivi del Facility); il pagamento sta sulla fattura del fornitore.

**Contratti passivi** (Acquisti › Contratti passivi)
- Testata: fornitore, numero del contratto del fornitore, data, oggetto, note. Righe (canoni): descrizione, **VdS** e **centro di costo** di Project (obbligatori), conto (facoltativo), dal / al (senza fine = in corso), canone del periodo, frequenza (mensile, bimestrale, trimestrale, quadrimestrale, semestrale, annuale, una tantum), anticipata o posticipata (scelta per riga).
- Flusso autorizzativo «Contratti passivi» (Amministrazione → Flussi autorizzativi), stesso schema di RdA e listini: chi propone, chi autorizza, soglie sul **valore del contratto** (canone × periodi; se in corso, un anno). Ogni modifica lo riporta in autorizzazione; le righe già fatturate non si tolgono.
- Nuovo permesso «Acquisti: contratti passivi» (di base come i listini dei fornitori).

**Rate da fatturare** (scheda della stessa pagina)
- Come le rate dei contratti attivi del Facility: mese e anno, anche le arretrate, raggruppate per fornitore, importo modificabile.
- La rata è il periodo della riga: anticipata = si fattura nel primo mese, posticipata nell'ultimo; l'ultimo periodo tagliato dalla fine è in proporzione ai giorni. Le rate non sono salvate: si calcolano dai contratti autorizzati.
- Si scelgono le rate, si scrivono numero e data della fattura ricevuta e si genera la **fattura del fornitore** (con VdS, centro di costo e periodo su ogni riga, per Project). Ogni periodo si fattura una sola volta.

**Fatture del fornitore e pagamenti**
- La fattura del fornitore si genera anche dall'**RP** confermato (pulsante «→ Fattura del fornitore» nell'RP) e, come prima, da ordini e DDT.
- Sulla fattura: «Chiedi pagamento» (email all'amministrazione) e «Segna pagata» / «Rimetti da pagare» (permesso dei pagamenti). Project restituirà poi il pagamento (rilascio 4).
- Sugli eventi del calendario lo stato è calcolato: da fatturare, in fattura (con il numero), pagato quando le fatture delle sue righe di RP sono pagate. Tolti i pulsanti di pagamento dalle pagine dei costi.
- Dati di prima: gli eventi già segnati pagati sono diventati fatture del fornitore già pagate collegate al loro RP (nota «completa numero e data della fattura del fornitore»).

Database: schema 136 (righe dei documenti con VdS, centro di costo, conto, periodo, frequenza; pagamento sulla testata; tolte le colonne di pagamento degli eventi). Provato in locale: contratto senza VdS, proposta e valore, rate prima e dopo l'autorizzazione, rate arretrate, fattura dalle rate e rata già fatturata, riga fatturata non eliminabile, richiesta e registrazione del pagamento, fattura da RP e stato pagato dell'evento, migrazione dei pagamenti simulata. Dati di prova tolti. In produzione: controlli integrità invariati (105).

## v214 — 06/12/2026 — RP di prefatturazione come documento, generato da calendario e listino (rilascio 2b)

Richiesta di Filippo: modificare leggermente la funzione dei costi di corsi, visite ecc.: una schermata dove si generano testa e righe dell'RP prendendo gli eventi del calendario e gli articoli del listino.

- **Nuovo RP** (Personale › Costi formazione e visite, Mezzi › Costi mezzi e attrezzature): si selezionano gli eventi dello stesso fornitore e «+ Nuovo RP con i selezionati». La schermata propone una riga per ogni persona presente (o mezzo e attrezzatura); per ognuna si sceglie l'articolo del listino **autorizzato** del fornitore valido alla data dell'evento (anche «stesso articolo a tutti»), la quantità e se serve la descrizione; il prezzo è quello del listino.
- L'RP si salva in bozza o si conferma; confermato si riapre se serve; si elimina finché nessun evento è pagato. Dall'elenco degli RP e dalla colonna RP degli eventi si apre la schermata; la stampa mostra una riga per persona o mezzo con articolo, quantità e prezzo.
- Il **costo dell'evento** è la somma delle sue righe nell'RP: non si inseriscono più voci dentro l'evento. Un evento è in un solo RP; un RP è di un solo fornitore e un solo ambito.
- Richiesta di pagamento all'amministrazione e «pagato» restano sugli eventi fino al rilascio delle fatture passive.
- Non si toglie da un evento chi ha righe in un RP, non si elimina un evento in un RP.
- Dati di prima: gli RP già fatti sono diventati documenti RP confermati con lo stesso numero; gli eventi con costi non ancora in un RP sono in RP **in bozza** (uno per fornitore e ambito, nota «Costi inseriti negli eventi prima della v214») da controllare e confermare; i costi «a corpo» di prima sono righe «Costo a corpo».
- Tolti dal programma e dal database: voci di costo dentro l'evento, vecchia tabella degli RP, importo e RP sull'evento (ora calcolati), API e codice relativi. Copia di sicurezza cifrata.

Database: schema 135 (righe dei documenti collegate a evento e partecipante). Provato in locale: RP da due eventi con «stesso articolo a tutti», salvataggio e conferma, articolo fuori listino, evento già in un RP, ambiti misti, partecipante con righe, evento in un RP, costo e richiesta di pagamento, stampa, riapertura, RP dei mezzi ed eliminazione; migrazione dei dati di prima simulata e verificata. Dati di prova tolti. In produzione: controlli integrità invariati (105).

## v213 — 06/12/2026 — Flusso autorizzativo per tipo di documento; listini dei fornitori come documenti (rilascio 2a)

Richiesta di Filippo: il processo autorizzativo deve valere anche per i listini, con uno standard unico per tutti i documenti; i listini non hanno quantità e si «evadono» finché sono validi.

**Flusso autorizzativo per tipo di documento** (Amministrazione → Flussi autorizzativi, nuovo tipo «Listini dei fornitori»)
- Stesso schema di RdA e ferie: il passo «richiesta» dice chi propone, i passi «autorizzazione» chi autorizza, in ordine, con «uno» o «tutti» gli approvatori e le soglie di importo.
- Proposta di base: propone chi gestisce i listini o il calendario e i costi di formazione, visite e mezzi; autorizza la direzione. Si possono aggiungere passi (es. titolare, poi direzione).
- Ogni proposta, approvazione o rifiuto (con motivo obbligatorio) resta nello storico del documento; notifiche a chi deve decidere e a chi ha proposto.
- Sostituisce i due permessi della v210 («proporre» e «autorizzare» i listini), che sono stati tolti.

**Listini dei fornitori come documenti**
- Ogni listino è un documento (testata: fornitore, codice, nome, valido dal/al; righe: articolo, UM, prezzo) con il flusso «listini». La pagina Acquisti → Listini fornitori resta la stessa, con la scheda «Autorizzazione dei listini»; i pulsanti Autorizza / Rifiuta compaiono a chi deve decidere il passo corrente, e si vede a che passo è il listino.
- Una modifica riporta il listino in autorizzazione; le righe già usate da altri documenti restano collegate (un articolo usato non si toglie: si chiude il listino e se ne fa una nuova versione).
- Nei costi, nelle RdA, negli ordini e nei prezzi degli articoli valgono solo i listini autorizzati e validi alla data.
- Nel Facility i listini dei fornitori restano autorizzati da subito (nessun cambiamento).
- I listini dei clienti (elenchi prezzi dei committenti) restano com'erano; dalla loro tabella sono state tolte le colonne che servivano solo ai fornitori.

Database: schema 134 (storico delle approvazioni dei documenti, passo e data di fine sulla testata; listini dei fornitori spostati nei documenti con copia di sicurezza cifrata). Provato in locale con acquisti, titolare e direzione: proposta, notifiche, passo non suo, rifiuto senza motivo, approvazione, flusso a due passi, uso nei costi solo dopo l'autorizzazione, Facility invariato; dati e password di prova ripristinati. In produzione: controlli integrità invariati (105).

## v212 — 06/12/2026 — RdA come documento con righe, ordini al fornitore solo da RdA autorizzata (rilascio 1 della standardizzazione dei documenti)

Richiesta di Filippo (piano in quattro rilasci: documenti con testata e righe, evasione, flusso autorizzativo per tipo, consegna a Project):
1) la RdA è un documento con testata e righe come gli altri; 2) nessun ordine al fornitore senza RdA, senza eccezioni; il prezzo viene dal listino o dalla riga del documento precedente.

- **RdA:** le righe sono righe del motore dei documenti (stessa tabella di OF, DDT, fatture). La lista di prelievo e l'ordine al fornitore **evadono** la riga della RdA come ogni altro documento; la quantità evasa della RdA è la somma di prelievi e ordini. Le offerte dei fornitori restano sulla riga.
- **Ordine al fornitore (OF):**
  - si genera solo dalla RdA **autorizzata** (il pulsante «Genera ordine» compare solo lì; il server rifiuta negli altri stati);
  - non si crea più da «Nuovo documento»; ogni riga deve venire da una riga di RdA autorizzata;
  - quantità al massimo quella da acquistare (richiesta − disponibile in magazzino − già ordinato);
  - prezzo uguale a quello dell'offerta scelta nella RdA per quel fornitore o al listino autorizzato del fornitore alla data dell'ordine;
  - se nella RdA non resta niente da ordinare il programma lo dice.
- Nell'ordine il link «Da: RdA …» apre la richiesta d'acquisto.
- Tolti dal programma e dal database: la tabella separata delle righe delle RdA e il collegamento speciale riga di documento → riga di RdA (sostituiti dall'evasione normale). Copia di sicurezza cifrata delle righe di prima in allegati/archivio.
- Database: schema 133. Provato in locale tutto il percorso (bozza, verifica del magazzino con lista di prelievo, offerte, autorizzazione, ordine con i controlli di quantità e prezzo, evasione); dati di prova tolti. In produzione: controlli integrità invariati (105).

Prossimi rilasci: 2) listini come documenti evadibili per data e RP generato da calendario e listino; 3) contratti passivi e fatture passive; 4) Facility: fatture da rate ed extra (separate), ciclo passivo, e consegna a Project con ritorno di numero, SDI e pagamenti.

## v211 — 06/12/2026 — Carreggiata: Nord, Sud, Ovest, Est

Richiesta di Filippo: la carreggiata nella programmazione deve poter avere i valori Nord, Sud, Ovest, Est.

- Il campo Carreggiata (programmazione, e con lo stesso componente cantieri e documenti prestazione) offre sempre **Nord, Sud, Ovest, Est**, e si salva la direzione scelta.
- Le carreggiate salvate prima («verso km crescenti/decrescenti») compaiono con il loro nome (es. Nord sulla A1) e restano valide; al primo salvataggio diventano la direzione.
- Per il portale Autostrade, il posizionamento dei cartelli e la verifica della testata serve il verso dei km: il programma lo ricava dalla strada (direzione dei km crescenti; per una direzione di traverso, come Est su una strada Nord-Sud, dai cippi se la strada si sposta abbastanza in quel senso).
- Se il verso non si può sapere, il programma lo dice chiaramente (es. «sulla A1 i km crescono verso Sud: scegli Sud o Nord»); la carreggiata scelta resta comunque salvata e stampata.
- Nessuna modifica al database (schema 132). Provato in locale; in produzione controlli integrità invariati (105).

## v210 — 06/12/2026 — Listini fornitori proposti e autorizzati dalla direzione

Richiesta di Filippo: i listini fornitore devono essere in stato proposto (da qualsiasi area autorizzata da parametro) e autorizzati dal ruolo direzione (anche questo parametrizzato), con una scheda per l'autorizzazione dei listini.

**Proposta**
- Ogni listino nuovo o modificato è **proposto**. Una modifica a un listino autorizzato lo riporta a «proposto» (scelta di Filippo): non si usa finché non è autorizzato di nuovo; le voci di costo già inserite restano.
- Propone chi ha il nuovo permesso «Listini fornitori: proporre» (Ruoli e permessi). Di base ce l'ha chi gestisce i listini o il calendario e i costi di formazione, visite e mezzi, quindi si propone anche da «Costi formazione e visite» e «Costi mezzi e attrezzature» (pulsante «Listino del fornitore»). La pagina Acquisti › Listini fornitori la vede anche chi propone o autorizza.

**Autorizzazione**
- Autorizza chi ha il permesso «Listini fornitori: autorizzare», di base il ruolo **direzione** (il titolare se la direzione non c'è); si cambia in Ruoli e permessi.
- Nuova scheda **«Autorizzazione dei listini»** nella pagina dei listini: i proposti (apri, autorizza, rifiuta) e i rifiutati con il motivo. Gli stessi pulsanti sono nella scheda del listino proposto.
- Il rifiuto richiede il motivo. Chi autorizza riceve la notifica (campanella ed email) a ogni proposta, chi ha proposto riceve l'esito; la notifica apre il listino.
- All'autorizzazione si ricontrolla che gli articoli non abbiano già un prezzo autorizzato nello stesso periodo.

**Dove valgono solo i listini autorizzati:** voci di costo degli eventi, prezzi negli articoli e nelle RdA, conteggio dei listini in vigore nella documentazione. Nei costi si vede se c'è un listino del fornitore in attesa di autorizzazione.

**Altro**
- Chi propone elimina solo listini non autorizzati; nessuno elimina un listino usato in voci di costo (si segna non attivo o si chiude).
- Divisioni Facility: nessun cambiamento (il flusso vale nella divisione Strade).
- Database: schema 132, colonne di approvazione su `listini`; i listini esistenti restano autorizzati.

Provato in locale con utenti acquisti, titolare e direzione: proposta e notifiche, autorizzazione negata a chi non ha il permesso, rifiuto senza e con motivo, nuova proposta, autorizzazione dalla scheda, uso nei costi solo dopo l'autorizzazione, modifica che riporta a proposto, apertura dalla notifica, Facility invariato. Dati e password di prova ripristinati. In produzione: schema 132, controlli integrità invariati (105).

## v209 — 06/12/2026 — Calendari e costi separati tra Personale e Mezzi, costi per persona, mezzo e attrezzatura, impegni nel programma

Richiesta di Filippo: separare le gestioni (una sotto Mezzi, una sotto Personale, sia il calendario sia i costi e pagamenti); gli eventi del calendario devono essere recepiti nel programma (il capo cantiere li vede ma non può trascinare la persona o il mezzo in squadra quel giorno); i costi degli eventi si inseriscono per singola persona, mezzo o attrezzatura, con l'articolo e il listino del fornitore.

**Menu separati**
- Personale: «Calendario formazione e visite» e «Costi formazione e visite».
- Mezzi e logistica: «Calendario mezzi e attrezzature» e «Costi mezzi e attrezzature».
- Ogni pagina mostra solo i suoi eventi, pagamenti e RP. L'email all'amministrazione rimanda alla pagina giusta.

**Costi per persona, mezzo e attrezzatura**
- Il costo dell'evento non si scrive più a mano: è la somma delle voci.
- Ogni voce ha la persona (o il mezzo o l'attrezzatura) dell'evento e l'articolo del listino del fornitore in vigore alla data dell'evento. Il prezzo viene dal listino e si può correggere.
- Se l'articolo non è nel listino del fornitore, il programma lo dice: va aggiunto in Listini fornitori.
- «Stesso articolo a tutti» aggiunge una voce per ogni partecipante (non assente).
- Sotto le voci, il totale per persona o per mezzo. Nell'RP ogni voce mostra il nome e il codice dell'articolo.
- Se l'evento è pagato o in un RP, non si toglie chi ha voci di costo.

**Programma dei lavori**
- Le persone, i mezzi e le attrezzature con un evento nel calendario quel giorno compaiono attenuati con 📅 e il motivo: non si trascinano in squadra.
- Il server rifiuta l'inserimento anche da altre strade (app, squadra tipo, copia dal giorno prima: chi è impegnato viene saltato e il numero è mostrato).
- La validazione è bloccata se in squadra c'è chi è impegnato; l'avviso in squadra è ora un errore.

**Database:** schema 131. Le voci di costo hanno la persona o il mezzo dell'evento e il listino (chiavi esterne); nessun dato toccato.

Provato in locale: voci per persona e per mezzo/attrezzatura, errori (voce senza persona, articolo fuori listino, importo a mano), RP con nomi, blocco della rimozione, programma (persona, mezzo e attrezzatura rifiutati, validazione bloccata, copia con 2 saltati). Dati locali ripristinati. In produzione: schema 131, controlli integrità invariati (105).

## v208 — 06/12/2026 — Mezzi e attrezzature: tipi di documento nel calendario e con costi, pagamenti e RP

Richiesta di Filippo: stabilire per tipo di documento di mezzi e attrezzature quale si gestisce nel calendario e quale genera costi da mandare in pagamento e negli RP.

**Due impostazioni per ogni tipo di documento** (Mezzi e attrezzature › Tipi di documento, colonne 📅 e €)
- **📅 nel calendario:** il tipo si sceglie negli eventi dei mezzi del calendario.
- **€ genera costi:** l'evento ha il costo, che va in Costi e pagamenti. Il costo sta sull'evento, quindi € attiva anche il calendario.
- Impostazione iniziale (si cambia dai tipi di documento):
  - calendario e costi: revisione, verifica del tachigrafo, verifiche di gru e apparecchi di sollevamento, manutenzioni e riparazioni, bollo, assicurazione, autorizzazioni;
  - solo calendario: registro di controllo;
  - né l'uno né l'altro: libretto, licenza conto proprio, carte, leasing, proprietà, CE, manuali, garanzia, foto, sinistri, multe, comunicazioni, altro.

**Calendario**
- Gli eventi dei mezzi valgono anche per le **attrezzature**: si aggiungono dall'elenco (diviso in mezzi e attrezzature) o dai suggeriti «scaduti e in scadenza».
- Il documento si aggiorna come per i mezzi. Nella scheda dell'attrezzatura compaiono i suoi eventi.
- Nel tipo di documento si vedono solo i tipi 📅; quelli con € sono segnati.
- Se il tipo genera costi, nella scheda dell'evento c'è il campo «Costo (€)».

**Costi e pagamenti** (prima «Costi formazione e visite»)
- Due schede: 👷 Personale (formazione e visite) e 🚚 Mezzi e attrezzature (gli eventi dei tipi con €).
- Per i mezzi c'è lo stesso percorso del personale:
  - costo o voci dal listino del fornitore;
  - «Chiedi pagamento all'amministrazione» (email);
  - «Segna pagati»;
  - «Genera RP».
- **RP:**
  - la numerazione resta unica per azienda e anno;
  - un RP è di un solo fornitore e di un solo ambito: personale o mezzi, mai misti;
  - la stampa dell'RP dei mezzi elenca mezzi e attrezzature.
- La funzione si apre anche a chi ha il calendario dei mezzi. Chi registra i pagamenti vede i costi anche senza il calendario.
- **Controllo di gestione:** i costi pagati qui non si sommano ai costi mensili dei mezzi, come deciso, per non contarli due volte con le fatture.

**Prove in locale**
- Un tipo senza 📅 viene rifiutato nell'evento.
- Evento di revisione con un mezzo e un'attrezzatura e costo 150 €; svolto solo per il mezzo: il documento del mezzo prende la data, quello dell'attrezzatura «da fare» si toglie.
- Voci di costo per 165 €, richiesta di pagamento all'amministrazione, RP-2026-001 per il fornitore con la stampa dei mezzi, poi pagato.
- Un RP misto personale + mezzi viene rifiutato.

I dati di prova sono stati tolti.

## v207 — 06/12/2026 — Formazione interna: Indirizzi operativi e Disciplinare ASPI, 448 domande senza ripetizioni nell'anno, domande modificabili

**Documenti ASPI** (caricati in produzione e collegati ad Autostrade per l'Italia)
- Nella gestione documentale (Sicurezza › Formazione interna) ci sono gli originali completi, in italiano:
  - «Indirizzi operativi per la sicurezza dell'operatore su strada», rev. 08 del 27/05/2025;
  - «Disciplinare per l'installazione, conduzione e rimozione dei cantieri», rev. 03 del 06/08/2025.

  I PDF sono stati alleggeriti (9,5 MB e 34 MB) per scaricarli dal telefono.
- **Traduzioni dei capitoli operativi interi** in 8 lingue (inglese, francese, rumeno, albanese, macedone, arabo, urdu, bengalese):
  - Indirizzi operativi: capitoli 1-5, pertinenze di servizio e merci pericolose, con 11 figure del manuale;
  - Disciplinare: capitoli 3-10, con le foto degli esempi di oggetti dimenticati (FOD).
- Nuove schede brevi FI-14 «Cantieri mobili» e FI-15 «Cantiere in ordine» (FOD, parcheggio dei mezzi, sorveglianza), in tutte le lingue.
- **App: lingue dei documenti.** L'operaio vede solo i documenti in italiano e nella lingua della sua anagrafica, non più tutte le lingue.

**Test: niente domande ripetute nell'anno**
- Domande ora 448 (prima 222): 226 nuove, prese dai due documenti. 79 hanno un'immagine (schemi e figure dei manuali, foto FOD).
- Nuovi argomenti: «Cantieri mobili» e «Cantiere in ordine». «Piste» diventa «Caselli e aree di servizio».
- **Regola:** una domanda non torna allo stesso operaio per 12 mesi.
  - Prova su 12 test mensili: 240 domande tutte diverse.
  - Al 13° mese tornano solo domande viste 12 mesi prima.
- Ogni test resta di 20 domande in 15 minuti, con almeno 6 immagini.

**Domande modificabili** (Formazione interna › Domande)
- «+ Nuova domanda» e «Modifica» su ogni domanda. Si possono cambiare:
  - testo, risposte e spiegazione, in italiano e nelle traduzioni;
  - argomento, livello e immagine;
  - attiva o disattivata.
- **Filtri:**
  - lingua e argomento;
  - stato: modificate, aggiunte, disattivate, non tradotte;
  - ricerca nel testo.
- «Torna al testo del programma» annulla una modifica. Una domanda aggiunta si elimina; se è già uscita in un test viene disattivata.
- **Lingue:**
  - una domanda nuova, o con l'italiano cambiato, arriva all'operaio straniero solo quando è tradotta nella sua lingua;
  - se correggi solo la forma dell'italiano, una spunta tiene valide le traduzioni.
- **Traduzione:**
  - accanto a ogni lingua c'è il link a Google Traduttore;
  - con la chiave API di Anthropic, impostata da «Traduzione automatica», compare «Proponi traduzioni».

**Da sapere**
- Le traduzioni sono state fatte con cura, ma conviene farle rileggere da colleghi madrelingua. In ogni traduzione è scritto che in caso di dubbio vale l'originale.
- La chiave per la traduzione automatica non è impostata: finché manca si usa il link a Google Traduttore.

## v206 — 06/12/2026 — Formazione interna: documenti ASPI tradotti e collegati al committente, test più pratici con immagini e schemi

**Documenti ASPI** (caricati in produzione e collegati ad Autostrade per l'Italia)
- Gli 8 originali inviati sono nella gestione documentale (Sicurezza › Formazione interna), in italiano:
  - disposizione di servizio n. 4/2025 (solo le pagine della disposizione, senza la risposta IGSA);
  - disposizione n. 8/2024;
  - procedura di attraversamento delle piste;
  - ordine di servizio n. 1 «software4»;
  - schema per lo sfalcio notturno;
  - linee guida sperimentali;
  - numeri della Sala Radio per tronco;
  - DI 22/01/2019 (testo completo).
- I documenti operativi sono tradotti per intero in 8 lingue (inglese, francese, rumeno, albanese, macedone, arabo, urdu, bengalese), con gli schemi e la tabella della Sala Radio (tronco 3 evidenziato). Del DI 2019 e dello standard HSE c'è una sintesi dei punti pratici, anche in italiano (dello standard HSE è arrivato solo il testo).
- Ogni traduzione dice che vale il testo originale in caso di dubbio.
- In tutto 199 documenti per ASPI. Nell'app l'operaio li trova nei documenti importanti, sotto il pulsante del committente, nella sua lingua.
- Con «Genera / aggiorna» le traduzioni dei documenti del committente si creano solo per i committenti di cui sono caricati gli originali. La sintesi del DI 2019 vale per tutti.

**Test più impegnativi**
- 20 domande in 15 minuti (prima 15).
- Domande ora 222 (prima 120): 102 nuove, pratiche e più complesse, prese dai documenti ASPI.
- Nuovo argomento «Schemi segnaletici» e nuova scheda FI-13 «Leggere gli schemi».
- Ogni test ha almeno 6 domande con immagine (in media circa 9) e al massimo 4 di base:
  - **schemi ASPI ritagliati senza titolo:** quale corsia si chiude, distanze, durata del cantiere dai coni/delineatori/linea gialla, cantieri mobili, sfalcio;
  - **scene da giudicare:** discesa dal mezzo, ruote sterzate, attraversamento, posa dei coni, posizione del mezzo di protezione, retromarcia, galleria, illuminazione notturna, sbandieratore dopo la curva;
  - **cartelli:** strettoia, passaggio obbligatorio, divieti, delineatori, barriera, pannello Kemler.
- Le domande hanno tre livelli (base, pratica, complessa), visibili nella banca domande.
- Nell'app l'immagine si apre a tutto schermo e si può ingrandire.
- App 1.11.0.

Le traduzioni sono di lavoro: è bene che le guardi una persona di madrelingua.

## v205 — 06/12/2026 — Formazione interna sicurezza: schede in 9 lingue, test mensili, azioni correttive e refresh; Costi formazione e visite

**Costi formazione e visite** (prima «Corsi e pagamenti»)
- Nuovo nome della sezione, che ora mostra solo gli eventi del personale (non i mezzi).
- Il costo dell'evento si scrive anche dalla scheda dell'evento nel calendario (campo «Costo (€)»). Il campo è bloccato se l'evento ha già voci di costo, è pagato o è in un RP.
- Gli eventi senza costo mostrano «nessun costo» invece di «da pagare».

**Formazione interna** (Personale → Formazione interna, funzione «Formazione interna»), per l'area sicurezza:
- **Schede IGSA:** 12 schede brevissime e grafiche, una per argomento:
  - DPI;
  - Sala Radio ed emergenze;
  - fermata e discesa dal mezzo;
  - a piedi e attraversamento;
  - sbandieramento;
  - posa;
  - rimozione e retromarcia;
  - mezzo integrativo;
  - notte e maltempo;
  - gallerie e merci pericolose;
  - piste dei caselli;
  - sfalcio e banchina.

  Ogni scheda ha «Fai così», «Mai», i numeri da ricordare, una frase da ricordare e i numeri di emergenza. Sono ricavate dagli Indirizzi operativi, dal DM 10/07/2002 e dal materiale HSE inviato. Ci sono in 9 lingue: italiano, arabo, rumeno, bengalese, inglese, albanese, francese, urdu e macedone (arabo e urdu da destra a sinistra).
- **Gestione documentale:**
  - con «Genera / aggiorna le schede IGSA» le schede diventano documenti della categoria Sicurezza › Formazione interna (nuova sottocategoria), con la lingua e legati al committente;
  - si possono aggiungere altri materiali (PDF, video, presentazioni), con committente e lingua, anche dai Documenti;
  - nell'app si trovano nei Documenti importanti, con un pulsante grande per ogni committente, nella lingua dell'operaio (solo consultazione, senza conferma di lettura).
- **Test mensili:** ogni mese a ogni operaio con l'app viene assegnato un test di 15 domande in 15 minuti, scelte da 120 domande (10 per argomento):
  - c'è una domanda per argomento più tre sugli argomenti sbagliati, prima quelle mai viste;
  - domande e risposte sono in ordine casuale, nella lingua scelta;
  - alla fine l'operaio vede il punteggio, con complimenti (≥ 80%), «superato, ripassa» (≥ 60%) o un monito, e la correzione di ogni errore con la risposta giusta e il perché;
  - il test non blocca l'app, che mostra un avviso in home.
- **Tabella dei risultati:** per ogni test si vedono stato, punteggio, esito, argomenti sbagliati, data e durata, e si possono aprire le risposte. Si filtrano gli insufficienti, si selezionano e si creano le **azioni correttive** (ripasso, refresh, affiancamento, richiamo).
- **Refresh formativo:**
  - dalle azioni si programma un evento nel calendario del personale con i dipendenti, gli argomenti da colmare e il docente;
  - il docente compila il report dall'app: verbale, foto ed esito di ciascuno (superato, da ripetere, assente), sempre con il materiale formativo a portata di mano;
  - alla chiusura l'evento risulta svolto, il verbale va nel fascicolo dei presenti e le azioni superate si chiudono;
  - la funzione «docente dei refresh» dell'app va data al ruolo che serve, in Ruoli e permessi.
- **Banca domande:** si consultano per lingua e argomento, con la risposta giusta in verde.

**App 1.10.0:**
- pulsanti «Formazione sicurezza» e «Refresh formativi»;
- test con il tempo che scorre;
- risultato con la correzione;
- materiale per committente;
- testi nelle 12 lingue dell'app.

Per l'app installata serve ricompilare l'APK/AAB.

**Database (schema 128):**
- nuove tabelle `fi_test`, `fi_azioni`, `fi_refresh` e `fi_refresh_part`, con chiavi esterne;
- colonna `allegati.lingua`.

Non ci sono copie dei materiali: le schede sono documenti normali e i testi stanno in un unico file per lingua.

**Da fare:**
- generare le schede per i committenti da Formazione interna → Materiale;
- far rivedere le traduzioni a persone di madrelingua.

## v204 — 06/12/2026 — Allineamenti: intestazione su una riga, controlli della stessa altezza

Segnalazione di Filippo: pulsanti disallineati nell'intestazione (campanella e utente scesi su una seconda riga) e in altre pagine.

**Come ho trovato i disallineamenti:** una prova automatica ha aperto tutte le pagine delle due divisioni e ha misurato, riga per riga, altezza e posizione di pulsanti, caselle ed elenchi. All'inizio c'erano problemi in 41 pagine. Le cause principali:
- caselle di testo e date senza stile, alte 20 px, accanto a elenchi da 30 px e pulsanti da 33 px;
- pulsanti allineati al centro accanto a campi con l'etichetta sopra.

**Intestazione**
- Logo, aziende, divisione, campanella e utente stanno sempre sulla prima riga, centrati. Se lo schermo è stretto va a capo solo il menu, sotto le sue voci.
- Pulsanti delle aziende e della divisione della stessa altezza; voci del menu centrate.
- Su schermi fino a 1700 px si riducono gli spazi e resta solo il simbolo ⌂ della divisione: il menu Strade sta su una riga fino a 1440 px di larghezza.
- I titoli dei gruppi nei menu a tendina non sono più in maiuscolo, secondo lo stile IGSA.

**Pagine**
- Caselle di testo, date, numeri, elenchi e pulsanti hanno la stessa altezza (32 px), lo stesso bordo e lo stesso carattere in tutte le barre di filtri e di comandi; i pulsanti piccoli accanto ai campi si adeguano.
- Nelle righe con l'etichetta sopra i campi, pulsanti e caselle di spunta si allineano in basso, alla riga dei campi.
- Nella Documentazione aziendale le etichette «Azienda» e «Documento» sono sulla stessa riga degli elenchi.
- Le tabelle (celle con caselle di modifica) non cambiano.

Dopo la correzione restano solo differenze volute: le voci dell'editor dei menu (caselle senza bordo) e le categorie dei documenti (piccole frecce centrate).

## v203 — 06/12/2026 — Documentazione aziendale: istruzioni operative dei moduli Facility e Strade

Nella v202 rilevazione ore, budget, ore extra, squadre tipo, programmazione, segnaletica e contabilità erano solo riassunti nelle procedure PR-03 e PR-04. Ora ognuno ha la sua **istruzione operativa** (IO): codice, revisione, matrice delle responsabilità, passi dettagliati, registrazioni, indicatori calcolati e note. Le istruzioni sono collegate alla loro procedura e sono nella mappa dei processi.

**Facility (sotto PR-03)**
- **IO-03.1 Contratti, canoni, budget ore e rate:**
  - tipologie dei cantieri (ordinario, periodico, extra, generale);
  - canoni con conto di ricavo;
  - budget ore sul mese teorico di 28 giorni, con le regole dei festivi e dei patroni, budget insieme o separati;
  - personale previsto e budget sommati, budget dei materiali;
  - rate in quota parte con la maggiorazione per i costi non frazionabili, report e resa oraria.
- **IO-03.2 Rilevazione mensile delle ore:**
  - griglia previsto/effettivo, giustificativi, persone aggiunte su una riga di budget;
  - scostamento A − P;
  - stati da inserire → inserito → controllato, con la fotografia del mese;
  - ore per le paghe solo dai cantieri controllati;
  - costo mensile e costo orario reale del personale.
- **IO-03.3 Ore extra, richieste extra, rapportini e copertura dei costi:**
  - ore extra sui cantieri extra collegate ai rapportini delle richieste;
  - riepilogo delle **ore non collegate**, cioè costi non remunerati;
  - rendicontazione con i listini e blocco a fatturazione avviata;
  - ore delle segnalazioni non fatturabili;
  - **confronto previsto/consuntivo**: ricavi da canoni e richieste extra, manodopera al costo orario reale, materiali a budget, consuntivo di Project, margini.

**Strade (sotto PR-04)**
- **IO-04.1 Squadre tipo:** tipi di lavorazione, titolari e sostituti per posto, controlli, uso nella programmazione con la scelta automatica dei sostituti disponibili.
- **IO-04.2 Programmazione delle squadre:**
  - composizione e impegni del calendario;
  - tutti i controlli su persone e mezzi;
  - validazione in uno o due tempi con il SIV, app, materiali al magazzino, stampa, registro e versioni.
- **IO-04.3 Segnaletica e cantierizzazione:**
  - schemi dei committenti, strade con il verso dei km;
  - analisi del tratto dal portale Autostrade e proposta dello schema;
  - calcolo dei punti dei cartelli con gli ostacoli e i parametri;
  - indicazioni di posizionamento e sicurezza, barriere dello spartitraffico, richiesta SIV, foglio della segnaletica nell'app.
- **IO-04.4 Prestazioni, costi e contabilità del cantiere:**
  - prestazione, ore scelte dalla control room, costi orari mensili;
  - costi del cantiere per categoria, con i costi mancanti evidenziati;
  - contabilità per giorno sulle voci del listino (ODL → attuativo → accordo quadro) con contabilizzazione totale o parziale di ogni costo;
  - validazione con SAL, AQ e attuativo coerenti, CON → SAL → fattura con evasione libera, margine.

Nuovi indicatori, per esempio:
- percentuale di ore extra collegate;
- richieste extra senza rendicontazione;
- stato della rilevazione del mese scorso;
- costi del personale caricati;
- posti delle squadre tipo senza sostituto;
- schemi senza distanza del «lavori in corso»;
- giorni di contabilità validati e ricavi contabilizzati.

## v202 — 06/12/2026 — Documentazione aziendale rifatta come sistema qualità ISO 9001 per processi, registro dei trattamenti

La v201 era incompleta e troppo sintetica. Ora la Documentazione aziendale è un **sistema documentale della qualità** (UNI EN ISO 9001:2015) costruito dal programma. Continua a non usare l'intelligenza artificiale e a non richiedere di scrivere a mano ciò che il programma già sa.

**Documenti**
- **MQ Manuale:**
  - scopo e campo di applicazione, riferimenti normativi, termini e definizioni (anche i tipi di documento del programma);
  - contesto e parti interessate, struttura per divisioni e aree;
  - politica, organigrammi, nomine;
  - **matrice ruoli × funzioni** di ogni divisione presa dai permessi;
  - rischi e obiettivi, risorse, competenze (documenti con validità e rinnovo), comunicazione, informazioni documentate (categorie della gestione documentale);
  - **mappa dei processi** con i ruoli responsabili presi dai permessi, indicatori di tutti i processi, audit, riesame, miglioramento, elenco dei documenti.
- **18 procedure**, ognuna con scopo, campo di applicazione, riferimenti, matrice delle responsabilità, modalità operative dettagliate, stati, autorizzazioni (flussi autorizzativi in uso con passi, ruoli, tipo di approvazione, soglie, azioni, passi saltabili), registrazioni con dove si conservano e per quanto, modelli e moduli, indicatori calcolati, note ed eccezioni:
  - PR-01 Offerte e preventivi, con le versioni del **modello del preventivo** e le sue sezioni;
  - PR-02 Contratti, con le versioni del **modello del contratto**, gli articoli e le clausole 1341-1342; AQ, attuativi e ODL;
  - PR-03 Servizi Facility (rilevazione ore, richieste extra, rapportini e fatturazione);
  - PR-04 Lavori stradali (cantiere, programmazione con i controlli, SIV, presa in carico, timbrature, prestazione, control room, contabilità);
  - PR-05 Approvvigionamento (fornitori, listini, **flusso RdA**);
  - PR-06 Magazzino (tipi di documento e causali configurati);
  - PR-07 Mezzi e attrezzature (documenti, anomalie, GPS, gasolio);
  - PR-08 **Selezione e assunzione**: richiesta, candidati, colloqui, proposta, autorizzazione del datore di lavoro con firma, lettera, firma e passaggio in forza; **modelli di proposte e lettere per contratto collettivo e moduli**;
  - PR-09 Personale, **ferie e permessi con il loro flusso** e le scadenze, presenze e paghe;
  - PR-10 Formazione e sorveglianza sanitaria;
  - PR-11 Sicurezza: organigrammi, nomine, «3 minuti»;
  - PR-12 Informazioni documentate e documenti nell'app con conferma di lettura;
  - PR-13 Segnalazioni, reclami, non conformità e azioni correttive;
  - PR-14 Richieste per email;
  - PR-15 Sistema informativo, modifiche e copie di sicurezza;
  - PR-16 Accessi e permessi;
  - PR-17 **Contestazioni e provvedimenti disciplinari** (art. 7 della Legge 300/1970, archiviazione riservata);
  - PR-18 Protezione dei dati (diritti degli interessati, violazioni dei dati).
- **Allegato A**, sistema informativo: hosting, architettura, moduli, database, rilasci e regole di sviluppo da GitHub, processo di rilascio, backup, integrazioni.
- **Allegato B**, registro delle attività di trattamento (art. 30 GDPR):
  - 10 trattamenti, ciascuno con finalità, base giuridica, interessati, categorie di dati, dati particolari, archivi del programma con i campi personali riconosciuti dalla struttura del database, funzioni, destinatari, conservazione;
  - consistenza degli archivi e responsabili del trattamento da nominare.
- **Allegato C**, misure di sicurezza (art. 32): accessi, autorizzazioni e dati sensibili (con i ruoli che li vedono), riservatezza, ripristino, tracciabilità, misure organizzative, gestione delle violazioni.
- **Allegato D**, bozza di informativa per i dipendenti.

**Aggiornamento automatico e revisioni**
- Ogni documento ha codice, **revisione** e **storico delle revisioni**. Quando cambia la configurazione (un permesso, un passo di un flusso, una nomina, un modello, un tipo di documento…) o un testo, all'apertura successiva nasce una nuova revisione con l'elenco delle sezioni cambiate e di chi ha modificato i testi.
- Numeri, conteggi e versioni del programma si aggiornano sempre ma non fanno cambiare revisione.

**Testi da completare**
- Politica, contesto, parti interessate, rischi, obiettivi, audit, riesame, note di ogni procedura, finalità, destinatari e conservazione di ogni trattamento, gestione delle violazioni e dei diritti hanno un **testo proposto**.
- Si verificano con «Modifica» direttamente nella pagina; «Torna al testo proposto» annulla le modifiche.
- In alto la pagina dice quanti testi sono ancora quelli proposti.

**Come si usa**
- Amministrazione → Documentazione aziendale: si sceglie l'azienda e un documento, oppure tutti.
- «Stampa o PDF» stampa ogni documento su pagine proprie, con l'intestazione (azienda, titolo, codice, revisione); «Scarica Word» scarica tutto in un file Word.

## v201 — 06/12/2026 — Amministrazione → Documentazione aziendale per la qualità

Una pagina nuova, per gli amministratori, che descrive l'azienda e il programma per i documenti della qualità. **Non si scrive a mano e non usa l'intelligenza artificiale:** si ricostruisce ogni volta che si apre, dai dati, dalla configurazione e dal codice del programma. Così segue da sola ogni nuova nomina, ruolo, permesso, flusso o funzione e ogni nuova versione.

**1. Organizzazione aziendale**
- Aziende, divisioni e aree, con il numero di utenti.
- Organigramma aziendale e organigrammi della sicurezza per area (ad albero, con le persone e le nomine valide).
- Nomine in vigore: persona, ambito, data e scadenza.
- Ruoli e responsabilità: per ogni divisione e ruolo, le funzioni in modifica, in sola lettura e nell'app, con il numero di utenti.
- Funzioni del programma per area e in quali divisioni sono attive.
- Flussi autorizzativi con i passi, i ruoli, le azioni e le soglie (anche quello delle ferie proposto dal programma, se non è stato personalizzato).
- **Procedure**: richiesta di ferie e permessi, richiesta d'acquisto, richieste all'ufficio personale e assunzione, contestazioni e provvedimenti disciplinari, programmazione delle squadre, inizio e fine del lavoro con sicurezza e prestazione, anomalie dei mezzi, documenti importanti con conferma di lettura, corsi, visite e scadenze, documenti di magazzino, listini, nomine. Ogni procedura ha un testo base completato con la configurazione attuale: flusso in uso, scadenze delle ferie, stati, tipi di documento.
- App «IGSA lavoro»: versione, telefoni attivi, funzioni.

**2. Sistema informativo**
- Hosting, versioni di PHP e del database, sicurezza del collegamento, posta.
- Architettura e linguaggi, librerie, righe di codice, elenco dei moduli con la descrizione presa dal codice.
- Database: tabelle, viste, collegamenti, controlli, dimensione.
- **Da GitHub**: elenco dei rilasci con data e contenuto, versioni dell'app, processo di rilascio, regole di sviluppo e stile IGSA. Questi dati si aggiornano da soli a ogni pubblicazione su GitHub.
- Backup (numero e data dell'ultima copia, cifratura) e integrazioni (Project, Record, Open-Meteo, OpenStreetMap, AGE, caselle email).

**3. Privacy e sicurezza**
- Accesso e password: lunghezza, impronta bcrypt, secondo fattore, blocco dei tentativi, durata della sessione, PIN e cifratura dell'app.
- Permessi e dati sensibili: tipi di documento sensibili, campi sensibili dell'anagrafica, ruoli che li vedono.
- Dati personali trattati: elenco ricavato dalla struttura del database.
- Misure tecniche, organizzazione della privacy (titolare, DPO se nominato, persone autorizzate, fornitori da nominare responsabili).
- Bozza di informativa per i dipendenti, da far verificare a chi cura la privacy.

**Come si usa**
- Amministrazione → Documentazione aziendale. Si sceglie l'azienda e, se si vuole, un solo capitolo.
- «Stampa o PDF» (per il PDF si sceglie «Salva come PDF» nella stampa) e «Scarica Word».

## v200 — 06/12/2026 — Amministrazione → Database: query SQL, struttura e relazioni, tabelle personalizzate

Solo per l'amministratore generale. Ogni query e ogni modifica è nel registro.

**Query SQL (sola lettura)**
- Si scrive la query con l'elenco delle tabelle e dei campi a fianco (un clic li inserisce). Ctrl+Invio la esegue.
- Risultati in tabella, esportabili in Excel. Le query si possono salvare con un nome e riaprire.
- **Sicurezza**
  - Solo SELECT, WITH, EXPLAIN, SHOW e DESCRIBE, una istruzione per volta.
  - La query gira su una connessione a parte in una transazione di sola lettura: modificare dati è impossibile.
  - Tempo massimo 20 secondi, al massimo 5.000 righe.
  - Non si leggono impostazioni e segreti (password, token, chiavi), né gli schemi di sistema del database.
  - Non sono ammessi file, blocchi e attese.

**Struttura e relazioni**
- Tutte le tabelle e le viste, con ricerca e filtro (del programma, personalizzate, viste).
- Per ogni tabella:
  - campi con tipo, obbligatorietà, valore predefinito, chiavi, etichetta;
  - collegamenti in uscita e in entrata, con cosa succede alla cancellazione;
  - indici e controlli sui valori.
- **Diagramma delle relazioni**: la tabella al centro, a destra quelle a cui punta, a sinistra quelle che puntano a lei (anche al secondo livello). Il colore dice se la cancellazione blocca, va a cascata o svuota il campo. Un clic su una tabella la apre.

**Tabelle personalizzate**
- Si creano solo tabelle nuove con il prefisso **cx_**: il programma non le usa. Le tabelle del programma si vedono ma non si modificano da qui.
- Ogni tabella ha da sola `id`, data e autore di creazione e di modifica, e, se si vuole, l'azienda.
- **Campi**:
  - tipi: testo (con lunghezza), testo lungo, numero intero, numero con decimali, data, data e ora, sì/no, elenco di valori, collegamento a un'altra tabella;
  - proprietà: etichetta, obbligatorio, unico, valore predefinito, minimo e massimo (sono controlli del database);
  - collegamento: con la scelta di cosa fare se si cancella la riga collegata (blocca, svuota, cancella).
- Si aggiungono, modificano e tolgono campi e indici, e si elimina la tabella scrivendone il nome.
- **Anteprima SQL**: prima di eseguire si vedono le istruzioni.
- I dati di un campo o di una tabella tolti si archiviano cifrati.
- Se la creazione si ferma a metà (per esempio per un collegamento sbagliato), la tabella non resta senza i suoi vincoli.

**Corretto anche**: nei messaggi di errore dei tipi di documento (««nome»: …») il nome non compariva.

## v199 — 06/12/2026 — Ruoli e permessi: funzioni nell'ordine delle aree

- In «Permessi per ruolo» le funzioni di ogni area sono nell'ordine logico, con le azioni subito sotto la loro funzione. Per esempio «Organigramma» è ora la terza riga dell'area «Personale» e non più l'ultima.

## v198 — 06/12/2026 — Organigramma aziendale e della sicurezza, nomine; app 1.9.0

**Personale → Organigramma e nomine** (in entrambe le divisioni; un organigramma per azienda)
- **Organigramma aziendale**, disegnato ad albero.
  - Caselle «ufficio» o «ruolo».
  - In ogni casella le persone: dipendenti dall'anagrafica unica, anche senza utente, oppure persone esterne. Si indicano il responsabile (★) e la mansione.
  - «+ sotto» aggiunge una casella; si trascina una casella sopra un'altra per spostarla sotto di essa; ◀ ▶ cambiano l'ordine.
  - Eliminando una casella, le sue sottocaselle salgono di un livello.
  - «Stampa» stampa l'organigramma.
- **Organigrammi della sicurezza**, uno per area. Si parte vuoti o da una copia dell'organigramma di un'altra area.
- **Nomine come caselle**: una casella si può legare a un tipo di nomina (per esempio «Addetto antincendio»). Lì compaiono da sole, in corsivo, le persone con quella nomina valida per l'area o per tutta l'azienda.
- **Nomine**
  - Elenco con tipo, persona, «vale per» (tutta l'azienda o una o più aree), data, scadenza, cessazione, note e **documento della nomina** allegato.
  - Stato: valida, in scadenza (entro 60 giorni), scaduta, cessata. Filtri per stato, tipo e area.
  - Per i tipi con una durata la scadenza si propone da sola (per esempio medico competente 36 mesi).
  - **Avviso**, nella campanella e per email, a chi gestisce l'organigramma e agli amministratori generali: a 60 e 30 giorni dalla scadenza, il giorno stesso e una settimana dopo.
- **Tipi di nomina** già pronti e modificabili: datore di lavoro, dirigente, preposto, RSPP, ASPP, medico competente, RLS, primo soccorso, antincendio, coordinatore emergenze, revisore legale, sindaco, ODV, DPO, responsabile tecnico.
- **Persone esterne** (RSPP o medico esterni, revisori, consulenti), con qualifica e contatti.
- Permesso nuovo «Organigramma» in Ruoli e permessi: di base tutti lo vedono, lo modifica chi gestisce il personale.

**App IGSA lavoro 1.9.0**
- Pulsante **Organigramma** con le schede «Aziendale», una scheda per ogni area del dipendente (solo le sue aree) e «Nomine» (quelle per tutta l'azienda e per le sue aree).
- Si consulta anche senza rete, dopo il primo scaricamento.
- Funzione dell'app «Organigramma» in Ruoli e permessi: di base sì per tutti i ruoli dell'app.

## v197 — 06/12/2026 — Listini fornitori a parte; listini clienti e fornitori in un'unica struttura

**Come sono organizzati ora i listini nel database**
- **Una sola testata** (`listini`) per tutti i listini.
  - Tipo: cliente o fornitore.
  - Cliente (o committente), fornitore, cantiere facoltativo per i clienti.
  - Divisione per i listini dei clienti; i listini dei fornitori valgono per tutte le divisioni.
  - Codice facoltativo, nome, ribasso (elenchi prezzi dei committenti), **valido dal / al**, attivo.
- **Una sola tabella di righe** (`listino_righe`): articolo, unità di misura, prezzo, note. Ogni riga è riferita all'articolo.
- **Sull'articolo resta solo la codifica del fornitore**: codice e descrizione con cui il fornitore chiama l'articolo, preferito, note. Senza prezzi.
- I due listini clienti di prima sono ora nella stessa struttura, senza perdere dati.
  - Facility: 2 listini, con righe, cliente o cantiere e validità.
  - Strade: l'elenco prezzi del committente con il ribasso, 131 righe, ancora collegato al suo attuativo.
- Una copia dei dati spostati è archiviata e cifrata.

**Nuova funzione: Acquisti → Listini fornitori** (in entrambe le divisioni)
- Elenco dei listini con fornitore, validità, numero di articoli e stato (in vigore, futuro, scaduto, non attivo), con filtri.
- Scheda del listino:
  - fornitore, codice, nome, valido dal (obbligatorio) e al, note;
  - righe con articolo, codice del fornitore, unità di misura, prezzo e note.
- Per aggiungere articoli:
  - uno per volta;
  - tutti quelli che hanno la codifica del fornitore;
  - **da Excel**, con le colonne «codice» (il nostro) oppure «codice fornitore», e «prezzo». Dice quali codici non ha trovato.
- **«Nuova versione»**: copia il listino con gli stessi prezzi, per un nuovo periodo.
- Blocco: lo stesso articolo non può avere due prezzi validi nello stesso periodo per lo stesso fornitore.
- Permesso nuovo «Listini fornitori» in Ruoli e permessi. Di base ce l'ha chi gestisce le anagrafiche degli acquisti e vede i prezzi dei fornitori.

**Dove si usano i prezzi**
- **Scheda dell'articolo**: tabella «Prezzi dei fornitori» in sola lettura, con il prezzo del listino in vigore oggi (con il collegamento al listino) e l'ultimo prezzo d'acquisto da Project.
- **Confronto offerte delle RdA**: propone il prezzo del listino del fornitore in vigore.
- **Corsi**: le voci di costo vengono dal listino del fornitore. Il pulsante «Listino del fornitore» apre la nuova pagina.
- **Ultimi prezzi d'acquisto da Project** (6.093, di 329 fornitori): sono a parte, in sola consultazione, come concordato. L'importazione da Project li aggiorna lì.

## v196 — 06/12/2026 — Anomalie dei mezzi: utente che ha creato l'anomalia

- Nell'elenco «Anomalie dei mezzi» c'è la colonna **«Creata dall'utente»**: nome e utente di chi ha inserito l'anomalia, dal gestionale o dall'app. Si può anche cercare.
- «Segnalata da» resta com'era: il dipendente collegato.
- Per le anomalie inserite prima della v195:
  - per quelle manuali c'è chi risultava come segnalante (per esempio «app:Fenati Filippo»);
  - per quelle automatiche del GPS c'è «sistema».

## v195 — 06/12/2026 — Chi ha creato ogni record e quando

- **57 tabelle** hanno ora `creato` (data e ora) e `creato_da` (utente).
  - Tutte le anagrafiche: clienti, fornitori, articoli, cantieri, dipendenti, mezzi, attrezzature, aree, aziende, divisioni.
  - Contratti e lavori: accordi quadro, attuativi, ODL, canoni, budget, costi, assunzioni.
  - Allegati, file importati e tabelle di base: tipi, categorie, autostrade, CCNL, magazzini, listini e altre.
  - Record inseriti uno per uno: anomalie, schede di sicurezza, eventi, richieste di selezione, telefoni dell'app.
- Altre 16 tabelle lo avevano già (testate dei documenti, documenti, gasolio e altre): ora sono compilate allo stesso modo.
- Come si compilano:
  - **data e ora**: le mette il database da solo, in ogni caso;
  - **chi**: l'utente collegato. Dall'app è l'utente dell'operaio, dalle operazioni automatiche «sistema». Lo aggiunge il programma in un punto solo, per tutte le scritture.
- Sui record che c'erano già i due campi restano **vuoti**: la data e l'autore non si conoscono e non li ho inventati. Due record li ho datati dallo storico delle modifiche, che aveva la traccia della creazione.
- Esclusi, come concordato:
  - righe dei documenti e righe riscritte a ogni salvataggio (chi e quando sono sulla testata);
  - righe importate in massa (c'è l'importazione);
  - tabelle di collegamento, di configurazione e registri.
- Nota tecnica: volevo che anche l'autore lo mettesse il database. Nelle prove però il database ha usato l'utente di un'altra connessione e una volta si è fermato. Per questo l'autore lo aggiunge il programma.
- Corretta anche una vista dei cantieri stradali che era definita in due punti del programma: ora la definizione è una sola.

## v194 — 05/12/2026 — Ruoli e permessi: una pagina per area e barre di scorrimento a vista

- La tabella «Permessi per ruolo» è divisa in **pagine per area**: Anagrafiche, Contratti e commerciale, Operativo, Rilevazione ore, Personale, Mezzi, Acquisti e magazzino, Contabilità, Documenti, App. C'è anche «Tutte». Ogni pulsante dice quante funzioni contiene.
- Le modifiche restano anche passando da una pagina all'altra: si salvano tutte insieme con «Salva permessi», che ora è sia in alto sia in basso.
- La tabella sta in un riquadro alto quanto lo schermo:
  - le barre di scorrimento, verticale e orizzontale, sono sempre a vista;
  - i nomi dei ruoli in alto e la colonna delle funzioni a sinistra restano fermi mentre si scorre.

## v193 — 05/12/2026 — Funzioni delle divisioni

**Come sono fatte oggi le due divisioni**
- Il database è uno solo: cantieri, dipendenti, fornitori, articoli e documenti stanno nelle stesse tabelle, con la divisione come campo. Le divisioni hanno però menu e permessi diversi.
- Già comuni: anagrafica dei dipendenti, fornitori, articoli, richieste d'acquisto, documenti, tabelle da Project.
- Solo in Strade, ma di uso generale: ferie e permessi, calendario e corsi, selezione e assunzioni, mezzi e documenti dei mezzi, gasolio, magazzini e documenti di magazzino, anomalie dei mezzi, app IGSA lavoro.
- Solo in Facility, ma di uso generale: preventivi, segnalazioni, piano dei conti, festivi.
- Legate al modo di lavorare (la stessa cosa fatta in due modi):
  - contratti: in Facility con canoni e budget ore, in Strade accordi quadro, attuativi e ODL;
  - rilevazione ore: in Facility una griglia mensile per cantiere sul budget del contratto, in Strade da timbrature, prestazioni e GPS.

**Nuova pagina: Amministrazione → Funzioni delle divisioni**
- L'elenco di tutte le funzioni, raggruppate per area, dice per ognuna:
  - dove nasce: Facility, Strade o entrambe;
  - la funzione simile nell'altro tipo di divisione;
  - lo stato in ogni divisione: IGSA Facility, IGSA Strade e IGSA FM Facility.
- Nelle divisioni del suo tipo una funzione si **spegne e si riaccende** con una spunta. Spenta, sparisce per tutti, amministratore compreso:
  - dal menu;
  - dalle pagine e dal server;
  - da Ruoli e permessi, dove una nota elenca le funzioni spente;
  - dall'app.
- I permessi dei ruoli restano salvati e tornano quando la funzione si riaccende. Ogni modifica è nel registro.
- Le funzioni dell'altro tipo di divisione sono segnate «**da adattare**»: lavorano sui dati e sul modo di lavorare della loro divisione. Le adatto una per volta quando mi dici quale e in quale divisione.

## v192 — 05/12/2026 — Copie del database cifrate, app 1.8.0 con PIN di 6 cifre e dati cifrati

**Copie del database cifrate**
- Le copie del database sul server (le ultime 30) e le copie fatte prima degli azzeramenti ora sono **cifrate**. Le 30 copie che c'erano sono già state cifrate.
- Sul server c'è solo la parte pubblica della chiave: chi entrasse nel server o negli allegati non può leggerle.
- Per leggere una copia serve la **chiave privata**, che ti mando a parte: conservala fuori dal server (per esempio nel gestore delle password o su una chiavetta). Senza quella chiave le copie non si possono più aprire.
- Per aprire una copia basta il comando standard `openssl cms -decrypt -binary -inform DER -in copia.sql.gz.p7m -inkey backup_chiave_privata.pem -out copia.sql.gz`.

**App IGSA lavoro 1.8.0**
- Il PIN è di **6 cifre**. Chi ha la 1.7 scrive una volta il vecchio PIN di 4 cifre e poi ne sceglie uno nuovo di 6.
- I dati salvati sul telefono sono **cifrati con il PIN**: chiave di accesso, programmazione, invii in attesa, foto, documenti. Senza il PIN non si leggono, anche togliendoli dal telefono. Restano in chiaro solo la lingua e le traduzioni.
- Restano come prima: 5 PIN sbagliati azzerano l'app; dopo 10 minuti in background chiede di nuovo il PIN.
- Se un telefono non usa l'app per **30 giorni** si scollega da solo e si rientra con utente e password. Il motivo resta scritto sul telefono nell'elenco dei telefoni.
- Lo sblocco con l'impronta non c'è ancora: serve un componente nativo nell'app e una modifica alla compilazione dell'APK. Lo propongo quando vuoi.

**Altro**
- Una sola migrazione del database alla volta: nel rilascio della v191 era partita due volte in parallelo, senza danni.

## v191 — 05/12/2026 — Vincoli nel database uguali a quelli del programma, sicurezza

**Database: stesse regole nel programma e nel database**
- Collegamenti (chiavi esterne): 59 nuovi, ora 465 in tutto.
  - Anagrafiche, aziende e divisioni non si possono cancellare se sono usate: il blocco è nel database, non solo nel programma.
  - 23 collegamenti che cancellavano a cascata o svuotavano il campo, dove invece il programma blocca, ora bloccano anche nel database.
  - Restano a cascata solo le righe che appartengono al loro documento (righe, allegati della testata, notifiche).
- Controlli sui valori (CHECK): 25 regole con un messaggio in italiano. Esempi: date di fine non prima dell'inizio, importi e quantità non negativi, coordinate valide, ore di permesso da 0,25 a 12, ribasso tra 0 e 100. Inoltre 93 campi sì/no accettano solo sì o no.
- Viceversa: quando il database blocca un'operazione, il programma mostra un messaggio chiaro (per esempio «Non si può eliminare: è usato in righe di listino»). L'elenco «è usato in…» prima di una cancellazione legge anche i collegamenti del database.
- Il nominativo normalizzato del dipendente ora lo calcola il database da cognome e nome: non può più essere diverso.
- Collation della connessione fissata: spariscono gli errori «Illegal mix of collations» che l'app degli operai dava al mattino (app_stato, app_sync, app_storico).
- Pulizia:
  - 1.684 riferimenti dei file importati a categorie di documenti che non esistono più sono stati svuotati;
  - il vecchio registro della conversione in maiuscolo (2.662 righe) è archiviato in un file e la tabella è tolta.
- Non aggiunti, perché ci sono dati che non li rispettano (da sistemare a mano, poi li aggiungo):
  - 48 ODL e 1 attuativo con la scadenza prima dell'inizio;
  - 56 documenti con la scadenza prima della data del documento.
- Non toccato, per la regola su Facility: 9 movimenti di analitica di Facility puntano a clienti cancellati, quindi quel collegamento non ha il vincolo.
- Falso allarme sui caratteri «�» che avevo segnalato: i dati sono corretti, era solo il modo in cui li mostrava il mio strumento di controllo.

**Sicurezza**
- Il vecchio link personale di timbratura (2 link attivi) è disattivato: si timbra solo dall'app IGSA lavoro. In «La mia giornata» c'è l'indicazione al posto della timbratura.
- Chiave di aggiornamento remoto:
  - a ogni uso, al massimo una volta l'ora, gli amministratori generali ricevono un'email;
  - dopo 14 giorni senza uso scade da sola;
  - il pulsante «Disattiva» c'era già.
- Le librerie (Excel, PDF, mappe) sono sul nostro server e non più su un sito esterno.
- La pagina dice al browser da quali siti può caricare cose (Content-Security-Policy) e il server obbliga a usare HTTPS (HSTS).

## v190 — 05/12/2026 — Tolta l'intelligenza artificiale dalla posta in arrivo

- Il programma è ora tutto senza intelligenza artificiale: funziona solo con regole e calcoli.
- È stata tolta l'unica funzione con AI, quella facoltativa della posta in arrivo di Facility, che sceglieva cliente e cantiere dalla mail e riassumeva la richiesta.
  - Il riconoscimento resta con le regole: mittente, dominio, nomi dei cantieri.
  - Dalla configurazione della casella sono spariti chiave API, modello e «Usa l'AI».
- Sul server l'AI non era mai stata attivata e la chiave era vuota. Le voci rimaste nelle impostazioni si cancellano alla prima lettura della configurazione della casella, con una riga nel registro (posta_ai_tolta).
- Le funzioni con AI si aggiungeranno più avanti, una per volta, con le API di Claude. Lo schema previsto:
  - un solo modulo per tutte le chiamate;
  - una sola configurazione, con chiave cifrata, interruttore per funzione e tetto di spesa;
  - registro dei costi;
  - sempre solo proposte, con la funzione classica quando l'AI è spenta.

## v189 — 05/12/2026 — Tipologie degli articoli, storico contabilità ASPI, tipo di lavorazione e stato dei cantieri, «Proponi da storico»

**I tre Excel**
- I file 2024, 2025 e 2026 sono **identici**: stesse 72.934 righe, stesso totale di 59.721.842,94 €. Il filtro per anno di creazione non è stato applicato all'esportazione.
- Ci sono 9.884 rapportini di tutte le imprese (IGSA, GSA, Intergeos, Giustiniana, Edil San Felice, Bigalli, AVR).
- Li ho importati una volta sola: alla prossima esportazione, anche per anno, basta importare il nuovo file.

**1. Tipologia degli articoli e «genera movimenti di magazzino»**
- La vecchia «categoria» (materiale, attrezzatura, servizio, altro) e la spunta DPI erano già due modi di tipizzare l'articolo. Ora sono un solo campo tabellato, **Tipologia** (tabella `articoli_tipi`):
  - Articoli contabilità;
  - Merce e materiali;
  - Attrezzature;
  - DPI;
  - Servizi e prestazioni;
  - Altro.
- I 30 DPI che erano «attrezzatura» sono diventati DPI; l'elenco è nel registro.
- Nuova spunta **Genera movimenti di magazzino** (carichi, scarichi, giacenze e, in seguito, libro di magazzino). Di base la decide la tipologia: gli articoli contabilità non generano movimenti. Si può cambiare sul singolo articolo.
- Nuova **descrizione estesa** per i testi lunghi (le voci dell'elenco prezzi). La descrizione resta di 200 caratteri per elenchi e documenti.
- Gli articoli contabilità non compaiono tra gli articoli di magazzino:
  - materiali della prestazione;
  - magazzino;
  - furgone;
  - app.
- La classe di Project continua a dare la tipologia agli articoli che arrivano da Project.

**2–3. Voci ASPI come articoli**
- Le 131 voci del listino ASPI sono ora articoli di tipologia «Articoli contabilità».
- Listino, contabilità e righe dei documenti puntano all'articolo: c'è un'anagrafica sola, senza doppioni.
- Dagli Excel sono entrati **855 articoli contabilità nuovi**, cioè le voci che non erano nel listino. Non ho creato listini.
- Ora gli articoli contabilità sono 986.

**4. Tipo di lavorazione del cantiere**
- Il campo esisteva già, collegato alle squadre tipo, ma era vuoto. Ho creato 23 tipi ricavati dalle descrizioni degli ordini di lavoro:
  - Ripristino barriere;
  - Sostituzione new jersey;
  - Sfalcio totale;
  - Sfalcio banchina;
  - Tosature aree di servizio;
  - Pulizia rete;
  - Pulizia meccanizzata;
  - Pulizia piazzole e aree di servizio;
  - Spurgo pozzetti, canalette e fossi;
  - Segnaletica;
  - Disgaggio;
  - Potature;
  - Ripristino pavimentazione;
  - Opere civili;
  - Bonifica rifiuti;
  - Ripristino recinzione;
  - e altri.
- Il tipo si assegna solo quando la descrizione indica un tipo solo: 5.253 ODL su 7.673 classificati, 945 ambigui lasciati vuoti.
- **3.637 cantieri** hanno ora il tipo: solo quelli collegati in modo certo o quasi certo e con un tipo univoco. Il tipo già scritto su un cantiere non si tocca.

**5. Storico contabilità del committente**
- Nuova pagina **Anagrafiche › Storico contabilità del committente**. Le tabelle sono:
  - importazioni;
  - ODL del committente;
  - rapportini;
  - righe.
- La chiave è committente + codice del rapportino (R-…). Una nuova importazione riscrive solo i rapportini cambiati (stato o righe) e lascia gli altri. Il pulsante **Importa Excel…** legge il report così com'è.
- Collegamento dei rapportini ai cantieri:
  - 5.137 **certi**: il codice del committente del cantiere è il numero del rapportino e l'ODL coincide;
  - 73 **quasi certi**: coincide solo il rapportino;
  - 15 non collegati perché nel gestionale ci sono due cantieri con lo stesso rapportino;
  - 4.659 senza cantiere, quasi tutti di altre imprese.
- 3.557 ODL sono collegati a quelli del gestionale.
- Ogni rapportino si apre con le sue righe e si può collegare a mano a un cantiere.

**Stato del cantiere e programmazione**
- Lo stato del cantiere tiene conto del committente, solo dai collegamenti certi: chiuso, rendicontato, lavorazione conclusa o cancellato vuol dire «Concluso». Nella scheda del cantiere si vedono lo stato del committente e il rapportino.
- Nella programmazione i 5.064 cantieri chiusi dal committente non compaiono più. La casella «anche i chiusi dal committente» li fa vedere.
- Nei documenti la ricerca dei cantieri li trova tutti.

**«Proponi da storico»**
- Il pulsante c'è nella prestazione (nuovo riquadro «Contabilità del giorno») e nella contabilità del giorno, al posto di «Proponi con AI».
- Mostra gli articoli più usati nello storico per il tipo di lavorazione del cantiere, con:
  - la percentuale di contabilità in cui compaiono;
  - la quantità tipica (mediana);
  - il prezzo del listino o dello storico.
- Sono già scelti quelli presenti in almeno 4 contabilità su 10. Si scelgono gli articoli e si correggono le quantità.
- C'è l'opzione «solo stessa autostrada». Se il cantiere non ha il tipo, si ricava dalla descrizione quando è chiara.

**Criteri proposti per migliorare la proposta (da decidere)**
- Chilometrica: preferire le contabilità con il km vicino a quello del cantiere (le descrizioni degli ODL hanno spesso «KM 165+950»).
- Contratto ASPI ↔ accordo quadro o attuativo: con una tabella di corrispondenza, preferire le contabilità dello stesso contratto (prezzi e voci coerenti).
- Sottotipi: per le barriere, distinguere tripla onda, BROH, new jersey e attenuatori dalle parole della descrizione; per lo sfalcio, aree interne, scarpate e ADS.
- Peso degli anni: contare di più le contabilità recenti, quando ci saranno i file per anno.

**Altro**
- Integrità invariata (105).

## v188 — 05/12/2026 — Ferie e permessi: richiesta, autorizzazione, giustificativi, scadenze (app 1.7.0)

**Richiesta**
- Nuova pagina **Personale › Ferie e permessi** (Strade e autostrade). Ognuno chiede le proprie ferie anche senza permessi particolari, se il suo utente è collegato a un dipendente.
- Si usa un calendario del mese: si sceglie **🏖️ Ferie (giornata)** o **⏱ Permesso (ore)**, poi si cliccano i giorni. In alternativa si aggiunge un periodo dal/al, con o senza sabato e domenica. Poi si preme **Richiedi**.
- La richiesta è un **documento FER** (numero/anno) con giorni, note, stato, passi dell'autorizzazione e storico.
- Per cambiarla si apre il documento e si preme **✏️ Rettifica richiesta**: lo stesso documento cambia (nel numero compare «rett. 1», «rett. 2»…) e il flusso riparte dal primo passo.
- La richiesta si può anche annullare. Lo stesso giorno non può stare in due richieste attive dello stesso dipendente.

**Autorizzazione**
- Chi autorizza si imposta in **Amministrazione › Flussi autorizzativi › Ferie e permessi**, con i passi e i ruoli. La proposta è: 1) ruolo **Direzione**, 2) ruolo **Personale**. Finché non si salva un flusso vale la proposta.
- Alla richiesta e alla rettifica arriva una notifica (campanella ed email) a chi autorizza il primo passo e all'ufficio personale.
- Dopo la direzione la richiesta passa al personale. All'autorizzazione finale arriva la notifica **«Ferie autorizzate»** al dipendente.
- Chi rifiuta deve scrivere il motivo, che arriva al dipendente.
- Nel documento chi autorizza vede i giorni richiesti in una tabella del mese insieme alle ferie, richieste o autorizzate, dei **colleghi con lo stesso ruolo**. Un avviso segnala i giorni in comune.
- La scheda «Tutte le richieste» mostra chi è in ferie nel mese. La vedono il personale e chi ha il nuovo permesso «Ferie e permessi» in consultazione.

**Rilevazione presenze**
- I giorni autorizzati compaiono come **giustificativi** nella rilevazione presenze: **FE** per le ferie e **RO 2** per un permesso di 2 ore, in azzurro.
- Sono anche nell'Excel per le paghe, con le colonne finali «Giorni FE» e «Ore RO».

**Scadenze (parametrizzabili)**
- In Ferie e permessi › ⚙ Scadenze si indicano:
  - i ruoli obbligati (Operaio e Caposquadra);
  - le scadenze: ferie di agosto entro il 15/07 e di dicembre entro il 15/11.
- Dopo la scadenza, chi non ha chiesto le ferie di quel mese **non può timbrare l'inizio del lavoro**, né dall'app né dal link, finché non le chiede. Il blocco vale fino alla fine di quel mese.
- **Le scadenze sono spente**: si accendono con la spunta «Scadenze attive». Accese oggi, avrebbero bloccato subito tutti gli operai che non hanno ancora chiesto le ferie di dicembre.

**App 1.7.0**
- Nuovo pulsante **🏖️ Ferie e permessi**. Dentro ci sono i pulsanti grandi:
  - Chiedi ferie;
  - Chiedi un permesso;
  - Le mie richieste;
  - Da autorizzare, per chi è nel flusso.
- Il calendario ha caselle grandi: si toccano i giorni, per il permesso si scelgono le ore (1–8), poi «Richiedi». Si possono rettificare e annullare le proprie richieste, e chi autorizza può autorizzare o rifiutare dall'app.
- In home compaiono:
  - l'avviso di scadenza e il blocco dell'inizio lavoro;
  - il pulsante **🔔 notifiche nuove** (es. «Ferie autorizzate»), che apre direttamente la richiesta.
- Nuova funzione dell'app per ruolo «Ferie e permessi» (Ruoli e permessi, righe 📱), già attiva per Operaio e Caposquadra.
- Traduzioni nelle 12 lingue.

**Backup del database**
- Il backup del database non conteneva le **viste** (le 25 tabelle «v_…» ricavate dalle altre): in caso di ripristino andavano ricreate a mano.
- Ora le viste sono comprese, in ordine e senza l'utente che le ha create. Il primo backup completo è db_20261205_161003_schema119.

## v184 — 05/12/2026 — Foto grandi e visore nell'app (app 1.4.1)

- Nell'app le foto (prima dei lavori, dopo i lavori, altre) non sono più miniature da 88 pixel: sono **due per riga** e occupano tutta la larghezza.
- **Toccando una foto si apre a schermo intero** su fondo nero. Si ingrandisce con **due dita** o con un **doppio tocco**, e da ingrandita si sposta col dito. Si passa alla foto successiva scorrendo di lato o con le frecce ‹ ›, e si chiude con ✕.
- Le foto restano salvate a 1600 pixel, quindi ingrandendole si leggono anche i dettagli.

## v187 — 05/12/2026 — Mezzi e attrezzature nell'app, con i manuali d'uso e manutenzione (app 1.6.0)

- Nell'app ci sono due nuovi pulsanti, **🚚 Mezzi** e **🧰 Attrezzature**. Si entra, si cerca (codice, targa o matricola, descrizione, modello) e si apre la scheda.
- Nella scheda, in evidenza, ci sono i **📘 Manuali d'uso e manutenzione**: manuali e dichiarazioni CE del modello. Sotto ci sono i **📄 Documenti** del mezzo che gli operai possono vedere, con la scadenza.
- **Quali documenti del mezzo vedono gli operai** si decide sul tipo di documento, con la nuova spunta «📱 visibile agli operai nell'app» (Mezzi e attrezzature › Tipi di documento, o «Proprietà ›» da Tipi e categorie dei documenti). Partono con: libretto, assicurazione, revisione, tachigrafo, autorizzazioni, verifiche di gru e sollevamento, registro di controllo, dichiarazione CE, manuali. Leasing, multe, fatture di manutenzione e simili restano solo nel gestionale.
- I manuali aperti restano salvati sul telefono e si rileggono anche senza rete. L'elenco dei mezzi si aggiorna ogni 12 ore.
- Nuova funzione dell'app per ruolo, «Mezzi e attrezzature» (Ruoli e permessi, righe 📱), già attiva per Operaio e Caposquadra.

## v186 — 05/12/2026 — Un solo elenco per i tipi di documento; «nell'app» sulla categoria; modelli dei mezzi

**Com'era (tre posti diversi per la stessa cosa)**
- Le categorie dell'archivio erano in `doc_categorie` e si gestivano in «Categorie dei documenti», su due livelli: il terzo livello non si vedeva, per questo mancavano i tipi dei mezzi.
- I tipi del personale (`str_doc_tipi`, 69) e dei mezzi (`mezzi_doc_tipi`, 21) avevano un loro nome e gruppo e, in più, una copia come categoria sotto «Personale e mezzi». I nomi stavano quindi in due posti.
- I modelli delle attrezzature (es. «Troncatrice STIHL TS 700») erano finti tipi di documento: cartelle sotto «Manuali e CE di attrezzature e macchine».

**Come è ora**
- Un solo albero per divisione, **categoria › sottocategoria › tipo**, nella pagina **Tipi e categorie dei documenti** (menu Tabelle, o dal pulsante nella pagina Documenti). Ci sono quattro parti:
  - gestione documentale e anagrafiche (Contratti e ordini, Sicurezza, Cantiere, Fornitori, **Comunicazioni al personale**, Altro);
  - **Personale**, con i gruppi Formazione, Abilitazioni, Guida, Contratto… e i tipi;
  - **Mezzi e attrezzature**, con i gruppi Circolazione, Proprietà, Sicurezza, Tecnici… e i tipi;
  - foto dei lavori.
- Lì si cambiano nomi, ordine (↑ ↓), attivazione e **📱 nell'app**. Per i tipi del personale e dei mezzi, «Proprietà ›» apre la loro scheda (campi, validità, rinnovo, scadenza del mezzo…). «+ Nuovo tipo» li crea.
- A database il nome, il gruppo, l'ordine e l'attivazione di un tipo esistono una volta sola, nella categoria. Le proprietà specifiche stanno in due tabelle di estensione: `doc_tipi_personale` e `doc_tipi_mezzi`.
- **Modelli dei mezzi**: c'è l'anagrafica `mezzi_modelli` (171 modelli). Manuali e dichiarazioni CE (1.684 file) sono documenti del modello, di tipo «Manuali d'uso e manutenzione» o «Dichiarazione CE»: si caricano dalla scheda del mezzo, nel riquadro del modello, e valgono per tutti i mezzi di quel modello.
- I documenti gestionali (fatture, ordini, DDT) restano a parte, nel motore dei documenti.

**App: si decide sulla categoria**
- Non si condivide più il singolo documento. Si segna **📱 nell'app** sulla categoria (vale anche per quelle sotto): tutti i documenti di quella categoria vanno nei «Documenti importanti», con **conferma di lettura sempre obbligatoria**.
- Le sezioni dell'app ora sono categorie dell'archivio («Comunicazioni al personale» › Manuali, Ordini di servizio, Circolari, Altre comunicazioni). Si possono aggiungere altre categorie senza doppioni.
- I documenti del **fascicolo di un dipendente** con un tipo «nell'app» (es. «Ordine di servizio (limitazioni)») li vede **solo quel dipendente**.
- Nel gestionale i documenti nell'app hanno 📱. Con «👁 n» si vede chi li ha letti; serve il permesso «App degli operai: vedere chi ha letto i documenti importanti».

**Dove trovi le cose**
- Anagrafica dei mezzi: **Strade e autostrade › Anagrafiche › Mezzi e attrezzature**.
- La gestione documentale (**Documenti**) contiene tutti i documenti allegati, anche quelli del personale, dei mezzi e ora dei modelli, secondo i permessi di chi guarda.

## v185.1 — 05/12/2026 — Utente filippo.fenati di nuovo nel gestionale

- Con la v185 l'utente **filippo.fenati** era bloccato dal gestionale, perché aveva solo il ruolo Caposquadra, che ora è «solo app». Su richiesta di Filippo l'utente è diventato **amministratore generale**: entra di nuovo nel gestionale con tutti i permessi. La modifica è scritta nel registro.
- Corretta la diagnosi remota dell'app (`aggiorna.php`, azione `app_diagnosi`): leggeva ancora la colonna «caposquadra» tolta nella v185.

## v185 — 05/12/2026 — App per ruolo con utente e password, documenti importanti, tipo dei documenti delle anagrafiche (app 1.5.0)

**1) Tipo di documento negli allegati delle anagrafiche**
- Nei riquadri dei documenti di **cantieri, accordi quadro, attuativi, ODL, mezzi, fornitori e RdA** ora c'è la scelta **Tipo**, sia al caricamento sia sulla riga di ogni documento già caricato. I tipi sono le categorie della **gestione documentale** (es. Contratti e ordini › Attuativo, Fornitori › DURC): un'unica classificazione, che si ritrova anche nell'archivio dei documenti.
- I documenti del personale e dei mezzi avevano già il loro tipo; programmazione e prestazione hanno le foto dei lavori (v182).

**2) App per ruolo, con utente e password**
- Nell'app si entra con **utente e password** (non più con il codice di attivazione). La prima password è **provvisoria**: al primo accesso l'operaio ne sceglie una sua, poi sul telefono basta il **PIN**.
- **Ruoli**: Operaio e Caposquadra esistevano già; ora sono **«solo app»**: chi ha solo questi ruoli **non entra nel gestionale** (riceve l'avviso). In Amministrazione › Ruoli e permessi c'è la colonna «📱 Solo app» per ogni ruolo.
- **Cosa vede ogni ruolo nell'app** si decide in Ruoli e permessi, nelle nuove righe 📱: timbratura, la mia programmazione, funzioni da caposquadra (prestazione), schede di sicurezza, problema a un mezzo, documenti importanti. Operaio: timbratura, programmazione, problema a un mezzo, documenti importanti. Caposquadra: in più prestazione e schede di sicurezza.
- **Nuova pagina Amministrazione › Utenti dell'app**: elenco dei dipendenti in forza con utente, ruolo e telefono collegato. Con «Crea utente» si sceglie il ruolo; il programma crea l'utente (es. rossi.mario) e una password provvisoria, da copiare o inviare su WhatsApp. Si possono anche cambiare il ruolo, fare una nuova password, disattivare l'utente o scollegare il telefono.
- **Scheda del dipendente**: tolti la spunta «caposquadra», il link personale per timbrare e il riquadro del codice dell'app. Resta una riga con utente, ruolo e telefono dell'app. Il caposquadra ora si ricava dal ruolo dell'utente.
- I telefoni attivati con il vecchio codice devono rientrare con utente e password.

**3) Documenti importanti**
- Ogni documento si può **condividere con l'app** scegliendo la sezione (Manuali, Ordini di servizio, Circolari, Altre comunicazioni): dalla tendina 📱 nei riquadri dei documenti, al caricamento o sulla riga, e dalla **gestione documentale** (campo «App degli operai» nella finestra del documento). Lo può fare chi ha il permesso «Condividere documenti con l'app» (per ora il titolare; si dà ad altri ruoli in Ruoli e permessi).
- Le sezioni si cambiano in **Categorie dei documenti** («Sezioni dei Documenti importanti dell'app»).
- Nell'app c'è il pulsante **📚 Documenti importanti**, con le sezioni come pulsanti grandi. Se ci sono documenti nuovi, in cima alla pagina iniziale compare un pulsante rosso. **Ogni altra funzione è bloccata**, compresa la timbratura: chi prova riceve l'avviso e torna ai documenti.
- Per sbloccare l'app bisogna aprire il documento e premere «✅ Ho letto e compreso». La conferma resta registrata con data e ora.
- Nel gestionale, accanto al documento condiviso c'è **👁 n**: apre l'elenco di chi l'ha letto (con data) e di chi non ancora.

**4) Documenti di accordo quadro, attuativo e ODL nella programmazione**
- Prima l'app mostrava solo gli allegati della programmazione. Ora fra i documenti della squadra ci sono anche quelli del **cantiere** programmato, del suo **accordo quadro**, **attuativo** e **ODL**, caricati nelle loro schede o collegati dalla gestione documentale. Ognuno mostra l'origine (es. «ODL · ordine.pdf»).
- Valgono per la presa in carico: il preposto deve aprirli tutti. Le foto restano escluse.

## v183 — 05/12/2026 — Impaginazione dell'intestazione della squadra nella programmazione

- L'intestazione della squadra non si schiaccia più quando, dopo la validazione, compaiono stato, SIV e pulsanti: codice del cantiere, ODL e numero PRG restano su una riga e la descrizione sotto, a tutta larghezza.
- Stato, avvisi, richiesta al magazzino, SIV e pulsanti stanno in un gruppo allineato a destra che, se lo spazio non basta, va a capo sotto il titolo.

## v182 — 05/12/2026 — Tipo di allegato nella programmazione e nella prestazione

- Nella programmazione, nel riquadro «Documenti per la squadra», accanto a «Scegli file» c'è ora la scelta **Tipo**: *Documento per la squadra (da leggere)*, *Foto prima dei lavori*, *Foto dopo i lavori*, *Altre foto dei lavori*.
- Per gli allegati già caricati, sulla riga di ogni file c'è la stessa tendina: si può **cambiare il tipo** in qualsiasi momento.
- Le foto non sono tra i documenti che il caposquadra deve leggere per la presa in carico. Le *foto prima dei lavori* compaiono nell'app nella pagina della programmazione.
- Stessa scelta nei documenti della **prestazione**. Il pulsante rapido delle foto della prestazione ora le carica già come *Foto dopo i lavori*.
- Nessuna modifica al database: il tipo è il campo «tipo di allegato» già esistente, con i tipi di foto creati nella v181.

## v181 — 05/12/2026 — Programmazione come documento; prestazione completa dall'app (app 1.4.0)

**Programmazione = documento**
- Ogni squadra programmata è ora un **documento PRG** con anno e numero (es. «PRG 2026/10», visibile nella programmazione del gestionale e nell'app), nella tabella comune dei documenti come le prestazioni. Le 5 programmazioni già presenti hanno ricevuto il numero.
- Alla **validazione** e alla **presa in carico** il programma **congela una copia** (persone, mezzi, orari, segnaletica, documenti, materiali).
- Se l'ufficio cambia la programmazione dopo la presa in carico (come prima torna da validare e poi da prendere in carico), l'app mostra al caposquadra un **avviso rosso** con cosa è cambiato (es. «persone, giorno e orario») e chiede di rileggere e prendere di nuovo in carico.

**Prestazione dall'app** (dalla programmazione, pulsanti grandi), una pagina con sette pulsanti:
- **👷 Persone**: ore con − / +, ➕ aggiungi una persona dall'anagrafica.
- **🚚 Mezzi** e **🛠️ Attrezzature** (due scelte separate, come le due anagrafiche): ore, ➕ aggiungi dall'anagrafica e subito «**Chi lo usa?**» (una persona della prestazione, nessuno o ➕ un'altra persona, che entra anche nella prestazione); «stesse ore di chi lo usa».
- **📦 Materiali**: quelli **caricati dal magazzino sul furgone**; si indica quanto è stato usato e il resto va da solo nella **lista di rientro al magazzino** (con lo scarico del furgone al cantiere). Se il magazzino non ha registrato il carico, propone i **materiali previsti nella programmazione** (si registra solo il consumo). ➕ aggiungi un materiale dall'anagrafica di magazzino.
- **📝 Lavori eseguiti**, **📷 Foto dopo i lavori** (tipo già scelto), poi **🖼️ Altre foto**.
- **Stato**: «💾 Salva provvisoria» (resta solo sul telefono, si modifica quando si vuole) e «✅ Rendi definitiva e invia» (va al gestionale con le foto e non si modifica più dall'app; anche senza rete parte appena c'è campo).
- Le anagrafiche (persone, mezzi, attrezzature, articoli) restano sul telefono e si cercano anche senza rete.

**Foto**: due nuovi tipi di allegato, **Foto prima dei lavori** (pulsante «📷 Foto prima dei lavori» nella programmazione dell'app) e **Foto dopo i lavori** (nella prestazione), più «Altre foto dei lavori». Nel gestionale si vedono con il loro tipo negli allegati della programmazione e della prestazione. Le foto non contano come documenti da leggere per la presa in carico.

**Da sapere**: la prestazione provvisoria è solo sul telefono (se il telefono si perde, si perde la bozza). Le traduzioni dei nuovi testi sono pronte in tutte le 12 lingue.

## 05/12/2026 — Domanda: la programmazione è un documento? Cosa si salva nel database?

- **Oggi la programmazione non è un documento** del motore documenti (`md_teste`, con tipo, anno e numero): ogni squadra di un giorno è una riga di `str_prog_squadre` (testata: data, numero squadra, cantiere, turno, orario, inizio/fine, autostrada, carreggiata, corsia, km e coordinate dei punti, descrizione, note, SIV, stato bozza → provvisoria → validata → presa in carico, chi e quando ha validato e preso in carico), con le tabelle figlie `str_prog_membri` (persone e ruoli), `str_prog_risorse` (mezzi e attrezzature con chi li guida), `str_prog_segn` (schemi segnaletici scelti), `str_prog_note` (indicazioni di posizionamento e sicurezza), `str_prog_materiali`, gli allegati in `allegati` (tipo `str_prog`) e il registro `str_prog_log` (aperture dei documenti, presa in carico, rifiuti, SIV), tutte legate alla testata con chiavi esterne.
- **Il documento prestazione invece sì**: testata in `md_teste` (tipo PRE, anno e numero), dati propri in `str_prestazioni`, righe in `str_prest_righe`, ore del personale nel registro unico `ore_registro`.
- **Stampa e foglio della segnaletica non si salvano**: si generano ogni volta dai dati. Quindi, se la programmazione cambia dopo la presa in carico, non resta la copia di ciò che il caposquadra aveva visto (restano solo le aperture nel registro).
- Proposta (da decidere): portare la programmazione nel motore documenti (tipo PRG, numero dell'anno) e congelare una copia alla validazione e alla presa in carico, con avviso al caposquadra se la programmazione cambia dopo.

## v180.2 — 05/12/2026 — App 1.3.1: la segnaletica si apre dentro l'app

Nell'app installata il foglio della segnaletica veniva passato al browser del telefono (come si fa per i PDF). Ora si apre sempre dentro l'app, anche senza rete; i PDF allegati continuano ad aprirsi con il lettore PDF del telefono. Verifica dell'archivio: la release `app-1.3.0` con il suo APK è stata creata dal nuovo workflow; con questa modifica nasce anche `app-1.3.1`.

## 05/12/2026 — Archivio delle versioni dell'app

Domanda: «fai tutte le versioni dell'app e le archivi su git compresi i commenti?» Risposta:
- **Codice**: ogni versione è su GitHub con la sua etichetta (v176 … v180), sia l'app (`app/`, `mobile/`) sia il gestionale.
- **Resoconti**: ogni messaggio di fine lavoro è in `docs/RESOCONTI.md` (il più recente in alto); da oggi c'è anche `docs/APP_VERSIONI.md` con l'elenco delle versioni dell'app.
- **APK**: la release `app-prova` conteneva solo l'ultimo. Per conservarli tutti serve una modifica al file `.github/workflows/apk.yml`, che può fare solo Filippo (l'accesso di Claude non ha l'autorizzazione per quei file): testo nel resoconto di Claude del 05/12/2026.

## v180.1 — 05/12/2026 — Foglio della segnaletica: cartelli sotto lo schema

Nel foglio della segnaletica dell'app i cartelli prima del cantiere («favorire il rientro» e mezzo integrativo) sono ora **sotto** lo schema, così lo schema occupa tutta la larghezza del telefono. Restano nell'ordine del verso di marcia, indicato dalla freccia. Le etichette dei km vicine ai bordi dello schema restano dentro l'immagine. Non serve aggiornare l'app: il foglio si rigenera dal server.

## v180 — 05/12/2026 — App: il foglio della segnaletica completo

Nei documenti della programmazione, al posto dei singoli schemi, c'è ora **«Segnaletica: schemi, posizionamento dei cartelli e indicazioni»**, come la stampa del gestionale:
- ogni schema segnaletico con i km dei punti segnati sopra (lavori in corso, ultima freccia della testata, punto di lavoro, fine cantiere) e, nel verso di marcia, il cartello «favorire il rientro» e il mezzo integrativo;
- la tabella del posizionamento dei cartelli con km e coordinate (toccandole si apre la mappa);
- le barriere del margine sinistro per i supporti dei cartelli;
- le indicazioni di posizionamento e di sicurezza (quelle critiche in rosso) e le note della programmazione.

Si legge dentro l'app anche senza rete. Aprirlo vale come apertura di tutti gli schemi per la presa in carico, e nel registro delle prese in carico risulta «Apertura del foglio della segnaletica (app)».

## v179.1 — 05/12/2026 — Correzione: l'app nuova non si attivava

L'app 1.2.0 diceva «serve la rete» anche con internet: manda al server anche la lingua scelta, ma il server non era ancora configurato per accettare quell'informazione dalle app installate, e il telefono bloccava la chiamata. Corretto sul server: non serve reinstallare, basta premere di nuovo «Attiva».

## v179 — 05/12/2026 — App nella lingua del dipendente

- **Scelta della lingua**: dopo l'attivazione l'app chiede la lingua: **italiano** oppure quella della **nazionalità** del dipendente (es. arabo per un dipendente marocchino). All'ingresso, sopra il PIN, ci sono sempre i due pulsanti per cambiarla; si cambia anche da «Telefono e aiuto».
- **Cosa si traduce**: tutte le schermate, i pulsanti e i messaggi dell'app; le **domande dei 3 minuti e delle checklist di sicurezza** (con sotto il testo italiano originale, che resta quello valido); le date. Arabo e urdu si leggono da destra a sinistra. Restano in italiano i nomi, i cantieri, le descrizioni scritte dall'ufficio e alcuni messaggi particolari del server.
- **Lingue pronte**: arabo, rumeno, bengalese, inglese, albanese, francese, urdu, ucraino, bulgaro, spagnolo, hindi, polacco: coprono tutte le nazionalità dei dipendenti in forza.
- **Database**: nuova tabella delle lingue e abbinamento cittadinanza → lingua (in tabella separata). Le cittadinanze esistenti sono già abbinate in automatico, anche quelle scritte con errori (es. «MARORCCHINA»). Per cambiare l'abbinamento: Personale → Tabelle → Cittadinanza, colonna «Lingua».
- **Da fare**: le traduzioni le ho fatte io; prima dell'uso in cantiere conviene farle controllare da un collega madrelingua, soprattutto le domande di sicurezza.
- **APK**: da questa versione si aggiorna sopra la precedente senza disinstallare (ultima disinstallazione necessaria: quella di oggi).

## v178 — 05/12/2026 — App: la mia programmazione e la prestazione

**Perché non funzionava**: sul server, dopo i primi minuti, ogni invio dell'app andava in errore per un confronto di testi nel database. L'app leggeva l'errore come «senza rete». Corretto: le timbrature rimaste sul telefono partono da sole alla prossima apertura dell'app.

**La programmazione non si vedeva** perché l'app non riusciva a scaricare i dati (stesso errore) e mostrava solo oggi. Nota: la tua programmazione validata è del **5 dicembre** (non del 4).

**Novità nell'app** (al posto di «La mia squadra»): pulsante **📅 La mia programmazione**
- In alto il giorno con ◀ ▶ e, toccando la data, il calendario. Sotto, le programmazioni del giorno (giallo = da prendere in carico, verde = presa in carico).
- Dentro la programmazione: cantiere, orario, tratto, SIV, descrizione e pulsanti grandi:
  - **📄 Documenti**: allegati e schemi segnaletici; aprendoli si segnano ✔ e l'apertura va nel registro (come nel gestionale). Quelli di oggi e domani sono già nel telefono e si aprono senza rete.
  - **👷 Squadra e mezzi**: persone con i ruoli e il telefono da chiamare, mezzi con chi li guida.
  - **✅ Prendo in carico** (solo il preposto, dopo aver aperto tutti i documenti).
  - **📝 Genera la prestazione** (preposto o caposquadra) in 4 passi: ore delle persone con − / + (proposte dalle timbrature o dall'orario della squadra), ore dei mezzi («stesse ore di chi guida»), lavori eseguiti, riepilogo e crea. Funziona anche senza rete. Una sola prestazione per cantiere e giorno; per modificarla si usa il gestionale.

**Per avere l'app aggiornata**: dal browser basta riaprirla. L'APK si ricompila da solo su GitHub: in qualche minuto scarica il nuovo file da https://github.com/filippofenati/igsait/releases/tag/app-prova, disinstalla la versione vecchia, installa la nuova e riattivala con un nuovo codice.

## v177 — 04/12/2026 — Le pagine si aggiornano da sole

Il riquadro «App IGSA sul telefono» non si vedeva perché il browser teneva la copia vecchia del programma. Ora, quando pubblico una nuova versione, le pagine aperte si ricaricano da sole (se c'è una modifica non salvata compare solo un avviso). Per questa volta serve ancora un aggiornamento manuale: Ctrl+F5 sul computer (sul Mac Cmd+Maiusc+R). Il riquadro è nella scheda del dipendente (Personale → Anagrafica), nella sezione «Timbrature e programma», sotto il link personale di timbratura.

Aggiunta anche la compilazione automatica dell'app Android di prova su GitHub: l'APK aggiornato è sempre in https://github.com/filippofenati/igsait/releases/tag/app-prova.

## v176 — 04/12/2026 — App degli operai (fase 1) e ore notturne

**L'app c'è già e funziona dal telefono** all'indirizzo https://igsait.com/app/ (si può aggiungere alla schermata Home). È anche pronta per diventare l'app degli store (Android già preparato; iPhone da completare su un Mac).

**Come si attiva un telefono**
- Nella scheda del dipendente (Personale), sotto il link di timbratura, c'è il riquadro **«App IGSA sul telefono»**: «Crea il codice di attivazione» dà un codice di 8 caratteri (valido 48 ore, una sola volta) da mandare con WhatsApp.
- Il dipendente apre l'app, scrive il codice e sceglie un PIN di 4 cifre. Se attiva un altro telefono, il precedente si disattiva da solo; dalla scheda si vede il telefono attivo e lo si può disattivare.

**Cosa fa l'app (operai e capisquadra)**
- Pagina iniziale con un grande pulsante **Inizio lavoro / Fine lavoro** e quattro pulsanti: la mia squadra e i documenti, problema a un mezzo, le mie timbrature, telefono e aiuto.
- **Timbratura guidata**: scelta del cantiere (quelli della squadra di oggi), poi per il caposquadra i «3 minuti per la sicurezza» e la checklist **una domanda per schermata** con pulsanti Sì/No grandi, firma, conferma. A fine lavoro il caposquadra compila (o salta) la checklist di fine. Le regole sono quelle già impostate.
- **Senza rete funziona**: la timbratura vale con l'ora in cui si preme il pulsante, resta nel telefono e si invia da sola appena c'è campo (in alto si vede «senza rete · 1 da inviare»). Se il gestionale la rifiuta (es. inizio doppio) l'app lo dice in rosso.
- **Documenti della squadra** (di oggi e di domani) scaricati nel telefono: si aprono anche senza rete.
- **Problema a un mezzo** in 4 passi: targa, cosa non va, si può usare sì/no, foto.
- **Le mie timbrature**: ultimi 45 giorni con ore, pausa, ore notturne e le ore confermate dall'ufficio.
- **Posizione**: solo alla timbratura di inizio e fine; ogni 2 ore solo mentre la timbratura è aperta e **solo se si attiva** il parametro (di base è spento, vedi sotto).

**Ore notturne (vale per tutti)**
- In Control room → Parametri: fascia notturna (22:00–05:00) e **da dove si toglie la pausa**: dalle ore diurne, dalle notturne o in proporzione.
- Esempio 21:00–05:00 (pausa dalle diurne): 8 ore lorde, pausa 1, **0 diurne e 7 notturne**. Con «dalle notturne»: 1 diurna e 6 notturne.
- I turni che passano la mezzanotte ora si calcolano bene (appartengono al giorno in cui iniziano). Le ore notturne si vedono in Control room e vengono salvate con le ore scelte, e quindi finiscono nelle presenze.

**Da fare da parte vostra**
1. Provare l'app dal browser con un caposquadra e un operaio.
2. Prima di attivare la posizione ogni 2 ore: informativa ai lavoratori, accordo sindacale o autorizzazione dell'Ispettorato (art. 4 Statuto dei lavoratori), DPIA.
3. Per gli store: account Google Play Console e Apple Developer intestati a IGSA srl; per iPhone serve un Mac con Xcode. Istruzioni in `mobile/LEGGIMI.md`.

**Prossime fasi**: presa in carico della programmazione dopo la lettura dei documenti, documenti di AQ/attuativo/ODL, documenti generali con conferma di lettura, prestazione guidata del caposquadra, notifiche, profilo tecnici.

## v175 — 04/12/2026 — Squadre tipo

Nuova funzione **Operativo → Squadre tipo**, costruita come la programmazione ma senza ODL e segnaletica.
- **Tipi di lavorazione**: al posto dei cantieri, nella prima colonna; si aggiungono e rinominano lì. Il campo «Tipo di lavorazione» è anche nella scheda del cantiere.
- **Prefiltro per area**: in alto si sceglie l'area; gli elenchi di persone e mezzi mostrano quelli dell'area (e quelli senza area) e si vedono le squadre tipo dell'area. Chi ha un'area vede solo la sua.
- **Costruire la squadra tipo**: si trascina un tipo di lavorazione (nuova squadra tipo), poi le persone (titolari) e i mezzi sopra la persona che li guida; ruoli di sicurezza (P, PS, AI) come nella programmazione; descrizione, turno e orario tipo; «Duplica» per partire da una squadra esistente.
- **Sostituti**: per ogni posto la colonna «Sostituti», in ordine di preferenza (trascinando la persona, o con «+ sostituto» e un clic sulla persona; ▲ per cambiare l'ordine).
- **Controlli**: gli stessi della programmazione su persone e mezzi (contratto, documenti e formazione scaduti, attestati dei ruoli, scadenze e anomalie dei mezzi, patenti e abilitazioni di chi guida), anche sui sostituti; in più si segnalano i posti senza sostituto e le persone o i mezzi presenti in più squadre tipo dello stesso tipo e area. Non essendoci giorno e cantiere, valgono alla data di oggi e senza i permessi a manovre del contratto (che si controllano nella programmazione).
- **Nella programmazione**: per la squadra di un cantiere con il tipo di lavorazione compare «👥 Usa la squadra tipo» (se ce n'è più di una si sceglie; prima quelle dell'area). Il programma mette per ogni posto il titolare oppure, se quel giorno non è disponibile (già in un'altra squadra, impegnato nel calendario, documenti o permesso a manovre del cantiere mancanti), il primo sostituto disponibile, con i ruoli del posto e i mezzi (il sostituto prende quelli del titolare); alla fine mostra chi ha sostituito chi e cosa resta da sistemare.

## v174 — 04/12/2026 — Costi e contabilità: periodo e documenti delle voci di costo

- **Periodo**: oltre al singolo giorno si può scegliere un periodo, sempre dentro lo stesso mese e anno. In «Per giorno» ci sono Dal e Al (se la fine cade in un altro mese viene portata all'ultimo giorno del mese, con un avviso); nel cantiere c'è il riquadro «Periodo» sotto l'elenco dei giorni. Il periodo serve per consultare costi, contabilità e analisi: la contabilità si compila e si valida sempre giorno per giorno.
- **Voci di costo**: con ▸ accanto a una voce si vedono i documenti prestazione che l'hanno generata (data, numero, quantità, importo; anche le ore scelte dalla control room). «Apri / chiudi tutte» le espande tutte insieme.
- **Aprire i documenti**: cliccando un documento (nella voce di costo, nella colonna Documenti o tra gli ordini e documenti del cantiere) si apre in un'altra finestra del browser; la pagina dei costi resta dov'era.

## v173 — 04/12/2026 — Menu: voci doppie e togliere una voce

- Le voci doppie non erano normali: «Mezzi GPS (Record)» e «Gasolio» erano sia in Personale → Presenze sia in Operativo. Ora sono solo in Operativo, quindi anche l'editor dei menu non le mostra più doppie.
- Nell'editor dei menu (Amministrazione → Menu e nomi delle funzioni) ogni funzione ha una ✕ per toglierla dal menu: va tra le «Nascoste» e si rimette trascinandola in un menu. Poi si salva. Togliere una voce dal menu non cambia i permessi.

## v172 — 04/12/2026 — Programma lavori: carreggiata Nord/Sud/Est/Ovest e finestra Segnaletica

- **Latitudine e longitudine del punto di lavoro**: tolte dalla squadra nel programma lavori; restano nella finestra Segnaletica (posizionamento), dove si calcolano.
- **Finestra Segnaletica**: il problema dei filtri vuoti e dell'interrogazione del portale Autostrade che non partiva c'era quando si cliccava «Segnaletica» subito dopo aver scritto km, autostrada o carreggiata: la finestra si apriva con i dati di prima mentre il salvataggio era ancora in corso. Ora il programma salva, aspetta, poi apre la finestra e avvia l'analisi del tratto con i dati nuovi.
- **Carreggiata**: al posto di «verso km crescenti/decrescenti» si sceglie Nord/Sud o Est/Ovest. Per ogni strada c'è la direzione dei km crescenti (es. A14 → Sud, A4 → Est, A22 → Sud, A13 → Nord): già impostata per le autostrade principali, per le altre si ricava dai cippi; si controlla e si corregge in Tabelle → Strade e autostrade (colonna «Km crescenti verso»). Dove manca, resta la dicitura di prima. Anche la richiesta SIV e le stampe usano «carreggiata Nord/Sud…».

## v171 — 03/12/2026 — Registro gasolio, controllo dei consumi, accise e Dogane

Nuova pagina **Gasolio** (menu Operativo e Control room) con: Registro, Consumi, Controlli, Cisterne, Adempimenti, Mezzi e badge, Importa. Schema 109, solo tabelle nuove.
- **Registro**: importato in produzione il registro 2026 del software delle pompe: 21.338 movimenti (20.618 erogazioni, 423 travasi nelle cisterne mobili, 297 carichi), 236 badge, 22 cisterne (7 fisse, 13 mobili, Q8, una matricola 22880 da verificare), giacenze al 31/12/2025. Reimportare lo stesso file non duplica nulla; domani i dati arriveranno direttamente dal software.
- 935 erogazioni (4,5%) non hanno un mezzo riconosciuto (taniche, idropulitrice, Asphaltherm, torri faro, noleggi…): si abbinano da «Mezzi e badge».
- **Controlli** sulle erogazioni 2026: 1.445 senza km/ore, 258 km all'indietro, 460 consumi oltre il doppio del solito, 193 rifornimenti ravvicinati, 1 quantità fuori scala (02/09/2026, cisterna mob. 22980: 429.817 litri a un Ducato, probabilmente i km scritti nei litri). I controlli con il GPS (posizione alla cisterna, km reali) partono da quando ci sono i dati di Record e dopo aver inserito le coordinate delle cisterne.
- **Cisterne**: dalla giacenza contabile emergono incongruenze del registro: Ravenna −7.861 l (mancano carichi: per esempio l'ordine OF2322 da 5.000 l non è registrato e l'OF943 risulta 4.000 l su Alfonsine invece di 5.000 su Ravenna), Brennero −7.610 l (carichi registrati 17.247 l, erogati 24.857), Fiesso +13.345 l (oltre la capacità: mancano erogazioni o carichi doppi).
- **Adempimenti**: rimborso accise trimestrale (prospetto mensile per targa come «Cartel1» ed elenco mezzi come «Allegato 1»), consuntivo annuale alle Dogane per Ravenna e Fiesso (stessi fogli del file attuale: carico, scarico settimanale, riallineamento, riepilogo a…i con tolleranze), comunicazione annuale dell'erogato alla Provincia di Trento (Brennero); Excel per l'invio e registrazione di data e protocollo.
- **Da completare** (scheda Mezzi e badge / Cisterne): mezzi del rimborso accise con titolo e periodo di possesso, serbatoi, coordinate delle cisterne, giacenze misurate; tolleranze delle Dogane da confermare (impostate come nel file: 0,83‰ in deficienza, 5‰ in eccedenza).

## 03/12/2026 — importazioni definitive: mezzi, attrezzature e dipendenti (anche Facility)

Su OK di Filippo («importa anche facility»), dopo il backup db_20261203_182318_schema108:
- i 40 dipendenti attivi della sede «Pulizie» sono creati nella divisione **Facility** (prima esclusi); i dati mancanti (indirizzo, telefono, nascita…) si completano per le persone di tutte le divisioni;
- **mezzi**: 470 mezzi e 25 attrezzature aggiornati, 84 mezzi e 23 attrezzature nuovi, 50 categorie/titoli di possesso; 55 non importati (fittizi, dismessi, scorta);
- **dipendenti**: 653 aggiornati, 40 nuovi (Facility), 2 scartati (stessa persona con un altro codice Project);
- prove ripetute dopo le definitive: tutto uguale; controllo di integrità invariato (105 avvisi, già noti, dai dati di Project).
- Restano da verificare in Project gli avvisi dei dipendenti (date di nascita, codici fiscali, cessati in Project ma in forza nel programma).

## v170 — 03/12/2026 — Project: mezzi, attrezzature e dipendenti (prova)

Pubblicata (schema 108), solo tabelle nuove. In produzione fatta **solo la prova**, nulla scritto nelle anagrafiche.
- **Mezzi e attrezzature** (657 in Project): 470 mezzi e 25 attrezzature già presenti da aggiornare (codice, costo, categoria, fine utilizzo, titolo di possesso, centro di costo dell'officina; descrizione, targa e stato restano quelli del programma). Nuovi: 84 mezzi e 23 attrezzature (molti a noleggio, es. PLE, e mezzi «Proprietà/Noleggio GSA»), più 50 tra categorie e titoli di possesso. Non importati: 51 generici/fittizi, 2 dismessi, 1 «non utilizzare», la scorta d'officina.
- **Dipendenti** (1.151 in Project): 653 già presenti da aggiornare (codice, dati mancanti come indirizzo/telefono, sede, costi orari diurno e notturno, date di Project); nomi e stato non si toccano. Nessuno nuovo da creare: chi è attivo in Project è già nel programma.
  - Non importati: 40 della sede «Pulizie» (Facility); 2 persone già presenti con un altro codice Project (rapporti diversi).
  - Avvisi da verificare: 22 date di nascita diverse, 5 codici fiscali diversi, 7 risultano cessati in Project ma in forza nel programma.
- Schede mezzo/attrezzatura e dipendente: riquadro «Dati da Project» (costi orari visibili solo con il permesso sugli importi).
- Definitive dopo l'OK di Filippo.

## 03/12/2026 — importazioni definitive: tabelle di base, clienti e fornitori, articoli

Eseguite su richiesta di Filippo («procedi tu»), dopo un backup del database (db_20261203_175805_schema107) e una prova prima di ogni definitiva:
- **Tabelle di base**: 2.062 righe nuove (piano dei conti, voci di spesa, pagamenti, aliquote IVA, banche).
- **Clienti e fornitori**: 32 clienti aggiornati, 85 clienti e 1.676 fornitori nuovi, nessuno scarto.
- **Articoli** usati nel 2026: 6.177 articoli e 100 classi nuovi, nessuno scarto.
- Le prove ripetute subito dopo trovano tutto uguale: i dati sono allineati a Project.
- **Controllo di integrità**: oltre al CF già noto (dipendente #234) compaiono avvisi che vengono dai dati di Project, da sistemare là (al prossimo giro arrivano da soli):
  - clienti con la stessa partita IVA/codice fiscale: le strutture territoriali ANAS (voluto);
  - 11 fornitori con la stessa partita IVA (es. Hera e società del gruppo, doppioni come «C.i.l.s.e.a.», «G.m.a. Gorla Gomme / GMA Gomme», «Eni Gas e Luce / Eni Plenitude»);
  - 55 partite IVA non valide: 51 sono fornitori esteri (formato diverso dall'italiano), 4 italiane da correggere; 6 codici fiscali, 11 email/PEC e 6 IBAN non validi.


## v169 — 03/12/2026 — dati amministrativi in due tabelle, articoli da Project

Pubblicata (schema 107), solo tabelle nuove o vuote: nessuna anagrafica esistente modificata.
- **Clienti e fornitori**: i dati aggiuntivi sono in due tabelle distinte, una per i clienti (codice Project, nazione, persona fisica, PA, pagamento, IVA, conto, banca, IBAN) e una per i fornitori (in più regime fiscale, ritenuta, REA; l'IBAN resta nel fornitore). La tabella unica della v168 era vuota in produzione ed è stata tolta. La prova resta la stessa: 32 clienti da aggiornare, 85 clienti e 1.676 fornitori nuovi, nessuno scarto.
- **Articoli**: solo quelli usati nel 2026 (scarichi e carichi di magazzino, officina, materiali degli ODL, dotazioni al personale, ultimo acquisto): **6.177** su 20.637. Prova sulla copia di produzione: 6.177 articoli nuovi + 100 classi/sottoclassi/tipologie, nessuno scarto; seconda definitiva: tutto uguale.
  - categoria dalla classe di Project: 5.338 materiali, 491 attrezzature, 169 servizi, 199 altro (senza classe);
  - unità di misura: n 5.592, pz 178, kg 85…; 5.978 con classe, 6.123 con voce di spesa;
  - 6.093 con l'ultimo fornitore, il prezzo e la data (richiedono prima l'importazione dei fornitori);
  - nuovi articoli nella divisione Strade.
- Scheda articolo: riquadro «Dati da Project» (classe, sottoclasse, tipologia, voce di spesa, marca).
- Elenchi di fornitori e articoli più veloci (divisioni lette in una volta sola).
- **Ordine delle definitive** (da «Collegamento Project → Importazioni»): 1) Tabelle di base, 2) Clienti e fornitori, 3) Articoli. In produzione non è ancora stata lanciata la prima.

## v168 — 03/12/2026 — Project: tabelle di base, clienti e fornitori

Pubblicata (schema 106). Solo tabelle nuove: nessuna anagrafica esistente è stata modificata.
- **Tabelle di base** (nuove): piano dei conti (1.126), voci di spesa (785), condizioni di pagamento (75), aliquote IVA (64), banche dell'azienda (12). Prova eseguita in produzione: 2.062 nuove, nessuno scarto. La definitiva va lanciata dalla pagina «Collegamento Project → Importazioni → Tabelle di base» (non l'ho eseguita io: la scrittura in produzione la avvii tu).
- **Clienti e fornitori**: una sola tabella collegata (`anagrafiche_amm`) con i dati amministrativi di Project (codice, nazione, regime fiscale, ritenuta, pagamento, IVA, conto, banca, IBAN, REA); le anagrafiche restano come sono. Prova sulla copia di produzione:
  - clienti: 117 in Project → 32 già presenti da aggiornare (30 per codice, 1 per partita IVA, 1 per ragione sociale), 85 nuovi (Strade);
  - fornitori: 1.676 nuovi (il gestionale oggi non ne ha), in tutte le divisioni; 465 con IBAN;
  - nessuno scarto; seconda definitiva sulla copia: 1.793 uguali (dati allineati).
  - Per i 32 esistenti Project vince solo dove ha un valore (es. CAP, PEC, codice SDI, indirizzo con lo stile IGSA); le note e i contatti non si toccano.
- Le schede committente e fornitore mostrano il riquadro «Dati amministrativi (da Project)» in sola lettura.
- Stile: indirizzi e località senza tutto maiuscolo (Via Monzambano 10, Reggio nell'Emilia).
- **Da decidere**: OK alla definitiva dei clienti/fornitori (dopo quella delle tabelle di base); articoli: tutti i 20.637 o solo gli 11.390 usati dal 2024.

## 03/12/2026 — installazione dell'agente Project (correzioni)

L'agente non era installato sul PC (manca C:\IGSA\AgenteProject\python). Correzioni al pacchetto (agente 1.3.1):
- l'agente legge correttamente il file di impostazioni anche quando l'installazione lo riscrive con il percorso di rete (prima avrebbe dato errore);
- l'installazione sblocca i file scaricati, mostra gli errori in chiaro (es. Python non scaricabile da python.org) e aspetta Invio prima di chiudere la finestra.
Riscaricare il pacchetto dalla pagina «Collegamento Project».

## 03/12/2026 — importazioni definitive da Project: cantieri e centri di costo

- **AQ, attuativi, ODL e cantieri:** definitiva eseguita da Filippo alle 17:24 (132 nuovi, 18.797 aggiornati, 12 scartati); una seconda definitiva alle 17:25 non ha trovato più nulla da cambiare (19.911 uguali): conferma che i dati sono allineati. Ora: 143 accordi quadro, 7.256 ODL, 12.316 cantieri con il codice Project, 202 cantieri non attivi perché chiusi in Project.
- **Centri di costo:** la definitiva dalla pagina non era arrivata al programma (nessuna corsa registrata); eseguita su richiesta di Filippo: 2.901 centri di costo creati.
- Restano i 12 scarti da sistemare in Project (accordi quadro senza cliente, livelli «000», ODL mancante).

## v166 — 03/12/2026 — ritardi sul pulsante dell'azienda e avvisi «modifiche non salvate» troppo frequenti

Segnalazione di Filippo: a volte il pulsante dell'azienda è lento; l'avviso «modifiche non salvate» compare troppo spesso e senza motivo.
- **Avviso:** compariva anche dopo aver salvato (molte schede salvano con pulsanti diversi da «Salva» del modulo) e anche per moduli non più visibili. Ora si azzera dopo ogni salvataggio riuscito, vale solo per il modulo che si vede, ignora i campi di ricerca e le modifiche fatte dal programma. Compare solo se si esce davvero con modifiche non salvate.
- **Ritardo:** ogni tanto (circa una volta l'ora) il programma fa dei lavori in coda (promemoria, GPS, stati dei dipendenti, controlli Project) dopo una risposta; nel frattempo la sessione restava bloccata e le altre richieste, come il cambio di azienda, aspettavano. Ora la sessione si libera subito e i lavori in coda non rallentano nulla. Il cambio di azienda ricarica comunque la pagina (qualche secondo è normale).

## v165 — 03/12/2026 — importazioni da Project: prova di AQ, attuativi, ODL, cantieri e centri di costo

Indicazioni di Filippo: centri di costo con lettere a parte, vince Project sui dati diversi; procedere con le importazioni.
- **Nuova sezione** «Importazioni nelle anagrafiche» in Amministrazione → Collegamento Project: per ogni archivio «Prova» (rapporto senza scrivere nulla) ed «Esegui definitiva» (solo dopo una prova); rapporto riga per riga con nuovi, aggiornati (campo prima → dopo) e scartati con il motivo; tutto archiviato.
- **Prova sui dati reali (03/12):**
  - accordi quadro: 4 nuovi, 125 da aggiornare, 3 scartati; attuativi: 185 da aggiornare, 2 scartati; ODL: 11 nuovi, 6.288 da aggiornare, 2 scartati; cantieri: 117 nuovi, 12.199 da aggiornare, 5 scartati; 982 già uguali;
  - cosa si aggiorna: codice Project su tutti i cantieri; CIG, importi e date di AQ, attuativi e ODL (prima vuoti); 1.864 descrizioni; 185 ODL e 202 cantieri chiusi in Project → «concluso» / non attivi; coordinate di 18 cantieri che non le avevano;
  - il committente degli esistenti non cambia (strutture territoriali ANAS, punti vendita restano come nel programma);
  - scarti: 3 accordi quadro senza cliente in Project (Ponte Scolo Calcarata A13, Lotto 2 Sogesid, «Altre commesse») e i loro livelli sotto; 3 cantieri sotto un livello «000» (DA ASSEGNARE, ODS 4 Figline) e 1 senza ODL;
  - centri di costo: 2.901 nuovi (ZPM parco mezzi, AT1, GEN generali, MAG magazzino, IMM immobili…).
- La definitiva si esegue dopo l'OK di Filippo.

## v164 — 03/12/2026 — primo giro dell'agente: 0 archivi letti

Segnalazione di Filippo: dopo l'installazione e «Allinea adesso» il giro risulta «ok» ma con 0 tabelle.
- **Causa:** l'agente (sul PC GSABANB003) si collega, ma nella cartella indicata (J:\Ditte\IGSA) non vede nessun archivio: l'unità J: è mappata per l'utente, ma non si vede da PowerShell aperto come amministratore né dalle operazioni pianificate. L'agente non lo segnalava come errore.
- **Correzioni (agente 1.3.2):**
  - l'agente trasforma da solo J: nel percorso di rete (\\server\…) salvato da Windows per l'utente;
  - cartella non raggiungibile o senza archivi = giro «con errori» e anomalia nella pagina, con la causa;
  - l'installazione ricava il percorso di rete anche da amministratore (o lo chiede);
  - la pagina mostra la cartella di Project usata dall'agente.
- Da fare: riscaricare il pacchetto e rilanciare l'installazione.

## v163 — 03/12/2026 — giro di Project chiesto ma senza esito

Segnalazione di Filippo: un giro di importazione da Project fatto partire non dà esito.
- **Causa:** la richiesta «Allinea adesso» è registrata (03/12 alle 15:51, da andrea.pinza), ma nessun agente si è mai collegato al programma: nessun giro, nessun contatto. L'agente non è installato o, se installato, non riesce a collegarsi a igsait.com.
- **Correzione:** la pagina ora lo dice chiaramente («nessun agente si è mai collegato») invece di «parte entro 15 minuti», mostra l'ultimo contatto di ogni agente e dopo 30 minuti segnala l'anomalia con la causa probabile.

## v162 — 03/12/2026 — documenti dei mezzi dentro «Mezzi e attrezzature»

Osservazione di Filippo: «Documenti dei mezzi» e «Mezzi e attrezzature» erano due funzioni ridondanti; meglio portare i documenti nei mezzi e attrezzature.
- **Una sola funzione:** Anagrafiche → «Mezzi e attrezzature». La voce «Documenti dei mezzi» non c'è più.
- **Scheda del mezzo o dell'attrezzatura:** sopra l'anagrafica (come prima), sotto «📄 Documenti, scadenze e manuali»: scadenze, modello con i manuali e le CE, eventi del calendario, documenti per gruppo e tipo con attuale, storico, rinnovo e file. Come la scheda del dipendente.
- **Nell'elenco:** il pulsante «📄 Riepilogo documenti» mostra la griglia con le scadenze per tipo (libretto, bollo, revisione…) e i filtri; clic sulla riga per la scheda. «⚙ Tipi di documento» per configurarli.
- I link «Scheda» del calendario aprono la scheda in Mezzi e attrezzature. Nessun dato spostato o cambiato.

## v161 — 03/12/2026 — registro archiviato delle acquisizioni da Project

Richiesta di Filippo: archiviare nel programma i log dell'acquisizione dei dati da Project, per verificare che le operazioni siano andate bene o se ci sono state anomalie, anche per i giri chiesti a mano.
- **Registro delle acquisizioni** (Amministrazione → Collegamento Project), archiviato senza cancellazioni:
  - per ogni giro: inizio e fine, origine (agli orari, richiesto dalla pagina con il nome di chi l'ha chiesto, lanciato a mano, agente di riserva), computer, indirizzo, tabelle, righe lette, nuove, cambiate, eliminate, esito;
  - cliccando il giro: il dettaglio di ogni tabella cambiata (righe lette in Project, nuove, cambiate, eliminate, righe nella copia, secondi, esito) e il registro completo dell'agente;
  - filtri per periodo, tabella e «solo giri con errori o anomalie»; esportazione in Excel.
- **Anomalie riconosciute da sole:**
  - errori su una tabella o file di Project illeggibile;
  - righe nella copia diverse da quelle lette;
  - molte righe eliminate in un solo giro (più del 20%);
  - tabella sparita dalla cartella di Project;
  - collegamento rifiutato (codice sbagliato o indirizzo non abilitato);
  - giro non partito all'orario, giro interrotto, «Allinea adesso» non eseguito entro un'ora, agente che non si collega da 2 ore.
- **Avvisi:** le anomalie compaiono in cima alla pagina («Anomalie da vedere», da segnare come viste); gli errori arrivano anche nelle notifiche 🔔 degli amministratori.

Provato in locale: giro normale, file illeggibile, metà delle righe eliminate, codice sbagliato, giro interrotto, giro mancato all'orario, dettaglio, registro dell'agente. Pubblicato (schema 103).

## v160 — 03/12/2026 — agente su due PC, livelli dei cantieri

Indicazioni di Filippo: agente su due PC (il suo e quello della control room, sempre acceso); cantieri di Project a 4 livelli → AQ, attuativi, ODL e cantieri.
- **Due agenti:** nella pagina «Collegamento Project» si sceglie l'agente principale (il PC della control room). L'altro fa da riserva: parte solo se il principale non ha fatto il giro entro 30 minuti. Mai due giri insieme.
- **Livelli:** 1° livello = accordo quadro, 2° = attuativo, 3° = ODL, 4° = cantiere, legati dal codice Project di 12 cifre (3 per livello). Nei dati attuali la corrispondenza c'è già quasi tutta: 138 AQ su 139, 201 attuativi su 202, tutti gli ODL (7.245) e i cantieri (12.202). Le importazioni da Project manterranno questa regola.

## v159 — 03/12/2026 — collegamento Project: sicurezza, orari dei giri, piano per le anagrafiche

Domande di Filippo: sicurezza della rete, prestazioni (giri 2 volte al giorno o a richiesta), IGSA FM più avanti, integrazione nelle anagrafiche esistenti, mezzi e dipendenti.
- **Sicurezza:** l'agente legge soltanto (apre i file in lettura), si collega solo in uscita verso igsait.com in HTTPS, non apre porte, non riceve comandi dall'esterno e non installa servizi. Rafforzato:
  - installazione consigliata con un utente Windows dedicato che ha solo la lettura sulla cartella di Project;
  - cartella dell'agente modificabile solo dagli amministratori;
  - nella pagina si possono indicare gli indirizzi da cui l'agente può collegarsi (quello dell'ufficio), visibile in ogni giro;
  - codice dedicato, cifrato nel programma, cambiabile con «Nuovo codice». Con il codice si possono solo mandare dati alla copia di Project, non leggere altri dati del programma.
- **Prestazioni:** i giri ora sono 2 al giorno (06:30 e 13:30, modificabili) più «Allinea adesso» dalla pagina. Ogni 15 minuti l'agente fa solo una domanda minima («è ora?») ed esce: nessun carico per il programma.
- **Anagrafiche:** la copia di Project è solo d'appoggio; i dati vanno nelle anagrafiche esistenti (piano nel resoconto della risposta, da approvare).
- **Mezzi e dipendenti:** già nella copia, con le tabelle collegate.

## v158 — 03/12/2026 — collegamento continuo con Project

Richiesta di Filippo: prima di tutto l'integrazione Project → programma, con un meccanismo strutturato (non una tantum), per avere nel programma tutti i dati che serviranno a Odoo.
- **Come funziona:** un agente installato su un PC o server dell'ufficio legge gli archivi di Project ogni 15 minuti, in sola lettura, e manda al programma solo le differenze (righe nuove, cambiate, eliminate). Nel programma c'è una copia fedele di Project, tabella per tabella, sempre aggiornata: da questa partiranno le importazioni nelle anagrafiche e poi verso Odoo.
- **Amministrazione → «Collegamento Project»:** scarica l'agente, stato dell'ultimo giro, elenco delle tabelle (allineata sì/no, chiave, righe in Project e nella copia, errori), dati di ogni tabella con ricerca, storico dei giri.
- **Tabelle allineate di base:** tutte le tabelle piccole e le anagrafiche (clienti e fornitori, destinazioni, piano dei conti, VDS, cantieri, articoli, mezzi, dipendenti, costi, pagamenti, IVA, banche). Movimenti e documenti grandi si accendono dalla pagina quando servono.
- **Installazione (una volta):** scarica l'agente dalla pagina, estrai la cartella sul PC o server che resta sempre acceso in ufficio e vede J:\Ditte\IGSA, tasto destro su prj_installa.ps1 → Esegui con PowerShell. Scarica Python portatile, fa la prima copia e crea l'operazione pianificata.
- **Sicurezza:** l'agente legge soltanto; usa un codice dedicato, salvato cifrato nel programma e mai su GitHub; «Nuovo codice» lo cambia.

Provato in locale con 44 archivi di Project: prima copia (43.173 righe in 6 secondi), secondo giro senza differenze, riga cambiata ed eliminata riconosciute, riallineamento dopo la perdita dello stato. Pubblicato (schema 101).

## v157 — 03/12/2026 — programmazione: persone e mezzi impegnati nel calendario

Richiesta di Filippo: la programmazione deve leggere il calendario degli eventi delle persone e dei mezzi e segnalare chi, in quel giorno, è impegnato (corso, visita, revisione…).
- **Elenchi da trascinare** (Persone, Mezzi): accanto a chi è impegnato quel giorno compare il segno 📅 con l'evento e l'orario (es. «📅 Corso preposti (08:30-12:30, Sede Ravenna)», «📅 Revisione (09:00)»); passando sopra si vedono tutti gli eventi.
- **Nelle squadre:** sotto la persona o il mezzo l'avviso «📅 impegnato: …», contato tra gli avvisi della squadra. Se la squadra dura più giorni (fine dei lavori), si controllano tutti i giorni.
- **Quando si mette in squadra** una persona o un mezzo impegnati, il programma lo segnala subito.
- Contano gli eventi programmati e svolti, non quelli annullati né le persone o i mezzi segnati assenti. Per le visite mediche e gli altri eventi con dati sensibili, chi non ha il permesso vede solo «evento riservato».
- È un avviso: la programmazione resta possibile (es. corso solo al mattino).

Provato in locale con un corso e una revisione nello stesso giorno di una squadra. Pubblicato; ricaricare la pagina.

## v156 — 03/12/2026 — stile IGSA formalizzato e applicato

Richiesta di Filippo: procedere con tutte le proposte e formalizzare su GitHub lo stile IGSA.
- **Stile IGSA** scritto in docs/STILE_IGSA.md come regola fissa: testi, numeri e date, colori e caratteri, elenchi e tabelle, schede e moduli, telefono, verifica prima di ogni rilascio. Le regole di sviluppo (docs/REGOLE_SVILUPPO.md) lo richiamano.
- **Testi già salvati convertiti** (prima erano tutti maiuscoli): cognomi e nomi dei dipendenti («Rossi Gian Marco»), ragioni sociali di committenti, clienti e fornitori («Autostrade per l'Italia S.P.A.», «Comune di Roma»), descrizioni di mezzi e attrezzature («Decespugliatore EFCO OM BCF550»). Sigle, codici e parole con numeri restano come erano. Sulla copia dei dati di produzione: circa 490 dipendenti, 20-25 committenti e clienti, 83 mezzi, 1.185 attrezzature. Ogni valore di prima è salvato e si può ripristinare.
- **Nomi nuovi:** cognome e nome dei dipendenti e dei candidati si salvano con l'iniziale maiuscola per parola (non più tutto maiuscolo).
- **Campi obbligatori** con l'asterisco rosso.
- **Modifiche non salvate:** se si cambia funzione o si chiude la pagina con un modulo modificato, il programma chiede conferma.
- **Caricamento:** una barra sottile in alto quando il programma sta caricando.
- **Tabelle:** intestazioni fisse in alto quando si scorre.
- Date gg/mm/aaaa, importi 1.234,56 €, conferma di ogni eliminazione e funzioni di cantiere dal telefono sono nello stile come regola per tutti gli sviluppi.

Provato in locale: conversione dei nomi e delle ragioni sociali, asterischi, avviso di modifiche non salvate (e nessun avviso dopo il salvataggio), salvataggio del nome con la nuova regola. Pubblicato (schema 100); ricaricare la pagina.

## v155 — 03/12/2026 — regole fisse di stile

Richiesta di Filippo: tre indicazioni di impostazione da applicare a tutti gli sviluppi, scritte anche su GitHub in docs/REGOLE_SVILUPPO.md.
1. **Niente tutto maiuscolo nei testi:** quando si scrive un testo tutto maiuscolo, il programma lo converte con la maiuscola solo all'inizio (e dopo il punto) e lo segnala. Restano come scritti codici, targhe, codice fiscale, partita IVA, email, le parole con numeri (A14) e le sigle corte (SRL, SPA). I dati già salvati non sono stati toccati. Cognome e nome dei dipendenti per ora restano in maiuscolo come oggi (in attesa di decisione).
2. **Righe e colonne alternate** leggermente evidenziate in tutte le tabelle ed elenchi, senza coprire i colori di stato (scadenze ecc.).
3. **Pulsanti in cima e in fondo:** nei moduli lunghi i pulsanti finali (Salva, Annulla, Torna all'elenco) sono ripetuti anche in cima; Elimina resta solo in fondo.

Provato in locale (conversione, codici non toccati, salvataggio dal pulsante in cima, tabelle). Pubblicato; ricaricare la pagina.

## v154 — 03/12/2026 — documenti dei mezzi come l'anagrafica dei dipendenti, manuali per modello, eventi dei mezzi nel calendario

Richiesta di Filippo: importare i documenti dei mezzi come per il personale (solo i mezzi in uso), manuali nel documentale con un campo sul mezzo per trovare il manuale giusto, anagrafica del mezzo con la stessa struttura di quella del dipendente, eventi dei mezzi nello stesso calendario del personale.

**Tipi documentali: ogni tipo è un documento distinto.** Libretto, bollo, revisione, tachigrafo, assicurazione, conto proprio, leasing, verifiche gru, CE, manuali, foto, manutenzioni, sinistri, multe… sono 21 tipi separati: il libretto si trova come «Libretto», la revisione come «Revisione», ecc. «Circolazione», «Sicurezza», «Tecnici»… sono solo i gruppi che li ordinano nella scheda e nei filtri (come per il personale). I tipi si aggiungono o cambiano da «⚙ Tipi di documento».

**Anagrafiche → «Documenti dei mezzi»** (stessa organizzazione dell'anagrafica dei dipendenti):
- riepilogo mezzi (o attrezzature) × tipi, con le scadenze colorate (scaduto, entro 60 giorni, valido, da fare) e i filtri (ricerca, gruppo, scadenze, modello, anche non in forza);
- scheda del mezzo: dati, scadenze, modello e manuali, eventi del calendario, documenti per gruppo → tipo → documento attuale e storico, rinnovo, storico delle date, file;
- bollo, revisione, tachigrafo, assicurazione e leasing aggiornano la scadenza nella scheda del mezzo (solo se più avanti);
- dall'editor del mezzo (Mezzi e attrezzature) il pulsante «📄 Documenti, scadenze e manuali»;
- i documenti dei mezzi compaiono anche nella gestione documentale, sotto «Personale e mezzi › Mezzi e attrezzature › tipo».

**Modello / tipo di attrezzatura (campo sul mezzo e sull'attrezzatura):** indica la cartella dei manuali del modello nella gestione documentale («Manuali e CE di attrezzature e macchine › modello»). Nella scheda si sceglie (o si crea) e compaiono subito i manuali e le CE da aprire. I 171 modelli della cartella A07_04 sono già creati; il collegamento mezzo → modello va fatto una volta dalla scheda.

**Calendario unico del personale e dei mezzi:** nuovo evento «di personale» o «dei mezzi» (revisione, verifica, manutenzione), con il documento del mezzo da fare/aggiornare, i mezzi coinvolti, i suggeriti (scaduti o in scadenza) e l'esito, che aggiorna i documenti dei mezzi. Due permessi separati: «Personale: calendario…» e «Calendario: eventi dei mezzi»; chi li ha entrambi vede i due tipi con il filtro in alto. All'inizio i mezzi li vedono titolare e magazzino (modifica) e capo cantiere (lettura); si cambia in Ruoli e permessi. Nuovo permesso anche per la pagina «Mezzi: documenti dei mezzi…».

**Importazione dalla cartella dei mezzi (Z:)** — nel programma è già pronto il piano:
- 3.345 documenti con 6.223 file (9,95 GB) dei 392 mezzi in forza o da dismettere, con 1.886 date precedenti nello storico; esclusi i mezzi non in forza e le cartelle dei dismessi;
- 1.686 manuali e CE (6,49 GB) in 171 modelli nella gestione documentale.
I file arrivano dal PC con `carica_documenti_mezzi.ps1` (stesso codice temporaneo dello script del personale, che non viene toccato): mettere lo script e `elenco_mezzi_file.csv` nella stessa cartella e lanciarlo; si può fermare e rilanciare.

**Personale:** caricati 18.955 file su 18.974; ne mancano 19 (vedi `caricamento_log.txt` dello script del personale).

Provato in locale: importazione e caricamento, riepilogo e filtri, scheda, modello con i manuali, rinnovo con lo storico, nuovo documento con file, nuovo tipo, evento dei mezzi con i suggeriti, esito con l'aggiornamento del documento, filtro del calendario, stampa, eventi del personale invariati. Pubblicato (schema 99); ricaricare la pagina.

## v153 — 03/12/2026 — Facility: tolta «Dipendenti sui cantieri (previsti)»

Richiesta di Filippo: togliere la funzione «Dipendenti sui cantieri», perché le assunzioni sui cantieri si gestiscono dalla funzione dei contratti.
- Tolta la voce dal menu Anagrafiche della Facility; restano «Dipendenti» (anagrafica completa) e, per le assunzioni sui cantieri, Operativo → Contratti.
- Nessun dato toccato. Pubblicato; ricaricare la pagina.

## v152 — 03/12/2026 — anagrafica del personale della Facility uguale a quella dello stradale

Richiesta di Filippo: la struttura dell'anagrafica del personale della Facility deve essere uguale a quella dello stradale.
- **Facility → Anagrafiche → «Dipendenti»** apre ora la stessa anagrafica dello stradale:
  - dati personali, contatti, mansione, taglie, aree;
  - documenti con i tipi documentali, versioni e storico;
  - formazione e abilitazioni;
  - stato dalle date del contratto;
  - campi e documenti sensibili.

  Sono gli stessi dipendenti di prima (nessun dato spostato: l'anagrafica è unica).
- **Facility → Impostazioni → «Personale: tipi di documento, CCNL e tabelle»:** è la stessa configurazione dello stradale. I tipi documentali, le tabelle e i CCNL sono dell'azienda, quindi comuni alle due divisioni.
- **«Dipendenti sui cantieri (previsti)»:** la pagina precedente della Facility resta con questo nome, perché mostra le assunzioni sui cantieri usate dalla rilevazione ore.
- **Permessi:** nei ruoli della Facility ci sono anche «Personale: anagrafica dei dipendenti…» e «Personale: vedere i dati sensibili». All'inizio l'anagrafica ha lo stesso livello delle Anagrafiche di ogni ruolo e i dati sensibili li vede il ruolo «Personale»; si cambiano in Ruoli e permessi.
- **Provato in locale nella Facility:**
  - elenco dei 23 dipendenti;
  - scheda;
  - salvataggio dei dati;
  - documento di cessazione con lo stato che passa a «cessato»;
  - configurazione dei tipi documentali.

  Lo stradale funziona come prima.
- Pubblicato; ricaricare la pagina.

## v151 — 03/12/2026 — menu e nomi delle funzioni: più semplice, con il trascinamento

Richiesta di Filippo: tenere la videata per divisione e azienda, poter aggiungere o togliere i menu principali, spostare le funzioni sotto i menu trascinandole e rinominarle.
- **Una azienda e divisione alla volta:** si sceglie in alto (IGSA · Facility, IGSA · Strade e autostrade, IGSA FM · Facility).
- **Barra in alto:** mostra il menu com'è, con i menu principali e le voci dirette; si trascinano per cambiarne l'ordine.
- **Colonne sotto:** una per ogni menu principale, con le sue funzioni, più «Voci dirette nella barra» e «Nascoste»:
  - le funzioni si **trascinano** da una colonna all'altra e nell'ordine voluto;
  - il **nome** si scrive direttamente nella funzione (vuoto = nome di base).
- **Menu principali:** «+ Nuovo menu» ne aggiunge uno, il nome si cambia in testa alla colonna, ✕ lo toglie e le sue funzioni passano tra le nascoste.
- «Salva» e «Menu di base» come prima. I permessi non cambiano.
- **Provato in locale:**
  - creato un menu «Preferiti» messo per primo nella barra, con «Contabilità cantieri» (rinominata) e «Programmazione squadre»;
  - nascosta «Costi orari»;
  - tolto il menu «Costi»;
  - controllata la barra del programma dopo il salvataggio;
  - «Menu di base» riporta tutto com'era.
- Pubblicato; ricaricare la pagina.

## v150 — 03/12/2026 — anagrafiche e documenti dei dipendenti dalla cartella del personale (schema 98)

Richiesta di Filippo: completare anagrafiche e documenti dei dipendenti dalla cartella \\10.70.1.3\030_000_Personale\010_Personale\001_Anagrafiche (collegata come P:), riconoscendo i tipi documentali, con le versioni precedenti secondo le regole del tipo e aggiungendo i tipi mancanti. Decisioni: creare i dipendenti mancanti da Project, solo il personale in forza, procedere con la proposta.
- **Analisi:**
  - la cartella contiene 25.342 file (7,8 GB) in 986 cartelle;
  - proposta in Excel (proposta_documenti_personale.xlsx) con abbinamenti, tipi, documenti e file da verificare.
- **Dipendenti:** **creati 204 dipendenti in forza** che mancavano nel programma, dall'anagrafica di Project:
  - dati anagrafici: codice, cognome e nome (separati con il codice fiscale), codice fiscale, sesso, data di nascita, telefono;
  - documenti del contratto dalle date di assunzione, scadenza e cessazione, da cui si calcola lo stato.
- **Tipi documentali nuovi (25):**
  - documento d'identità, IBAN, tesserino, privacy, dichiarazioni;
  - consegna DPI, verbale di formazione, nomine, ricevute di regolamenti e disciplinare ASPI, attestati da classificare;
  - informativa trasparenza, lettera di passaggio, documenti del contratto (archivio), tirocinio;
  - disciplinari, infortuni, pignoramenti, buste paga, documenti fiscali, sindacato, acconti (sensibili);
  - trasferte, autorizzazione ai mezzi, comunicazioni, altri documenti (sensibile).
- **Documenti preparati:** 12.064 documenti per 18.974 file (5,9 GB) del personale in forza:
  - 11.170 documenti nuovi;
  - 894 documenti già esistenti, a cui si aggiungono i file;
  - 36 date precedenti nello storico dei documenti che si aggiornano.

  I file del contratto vanno nei documenti del contratto dello stesso anno o nell'archivio, così lo stato resta quello calcolato dalle date.
- **Caricamento dei file:**
  - dal PC di Filippo con lo script carica_documenti.ps1, che usa l'elenco elenco_file.csv e un codice temporaneo valido 10 giorni;
  - i file grandi passano a pezzi da 8 MB;
  - lo script si può interrompere e rilanciare;
  - finché un file non è caricato, il suo documento è vuoto.
- **Esclusi:** cartelle «_NON IN FORZA» e «_DOCUMENTI D'IDENTITA'» (copie), Thumbs e pagine web salvate.

## v149 — 02/12/2026 — menu e nomi delle funzioni per azienda e divisione (schema 97)

Richiesta di Filippo: decidere cosa mettere nel menu principale e come chiamare le funzioni nei singoli menu, per divisione e azienda, dal pannello amministrativo.
- **Amministrazione → «Menu e nomi delle funzioni»**, visibile solo all'amministratore generale.
- **La tabella:**
  - **righe:** prima i menu principali (Anagrafiche, Operativo, Costi…), poi tutte le funzioni raggruppate per il menu in cui sono oggi. La prima colonna è il nome della funzione, uguale in tutte le aziende e divisioni;
  - **colonne:** una per ogni azienda e divisione (IGSA Facility, IGSA Strade e autostrade, IGSA FM Facility).
- **In ogni casella si sceglie:**
  - il **nome** con cui compare (vuoto = nome di base);
  - se è una voce del **menu principale** o di un **sottomenu**, e di quale;
  - l'**ordine**;
  - se **nasconderla**.

  Anche i menu principali si possono rinominare, riordinare e nascondere.
- «Salva» salva tutte le colonne; «Menu di base» sotto il nome di una colonna riporta quella azienda e divisione al menu standard.
- **Permessi:** non cambiano; una voce si vede solo se il ruolo la può usare. Le modifiche valgono ricaricando la pagina.
- **Provato in locale** su IGSA Strade e autostrade:
  - menu «Costi» rinominato «Contabilità»;
  - «Costi e contabilità dei cantieri» portata nel menu principale con il nome «Contabilità cantieri»;
  - «Costi orari» nascosta;
  - «Programmazione squadre» spostata nel sottomenu «Contabilità».

  Poi «Menu di base» ha riportato il menu identico a prima; le altre divisioni non sono cambiate.
- Pubblicato; ricaricare la pagina.

## v148 — 02/12/2026 — data e ora di fine nel programma lavori (schema 96)

Richiesta di Filippo: nel programma lavori inserire anche data e ora di fine.
- Nella scheda della squadra, accanto a «Inizio del cantiere», c'è **«Fine dei lavori»** con data e ora.
- Se si scrive solo l'ora, la data è quella dell'inizio. Se l'ora di fine è prima di quella di inizio (turno notturno, es. 21:00 → 06:00) la fine va da sola al giorno dopo.
- Se la fine è prima dell'inizio, il programma lo segnala e non salva.
- La fine compare nella «mia giornata» del caposquadra, nella stampa del programma («Inizio ore 21:00 · Fine 02/12 ore 06:00») e nel testo della richiesta SIV.
- Quando si copia una squadra su un altro giorno, si copia anche l'orario di fine.
- Provato in locale:
  - fine diurna;
  - turno notturno con passaggio al giorno dopo;
  - errore per fine prima dell'inizio;
  - stampa.
- Pubblicato; ricaricare la pagina.

## 02/12/2026 — avvio migrazione da Project Edilizia e collegamento con Odoo (analisi, nessuna modifica al programma)

Obiettivo di Filippo: il programma gestisce operatività e anagrafiche e prepara i documenti di ricavo e costo; Odoo registra e fa gli adempimenti contabili e fiscali. Fasi: Project → programma, poi verso Odoo, poi scambio continuo; importazioni a «corse» ripetibili (prove e definitiva).
- Letti in sola lettura i dati di Project da J:\Ditte\IGSA (Visual FoxPro, 432 tabelle). Analizzate le anagrafiche:
  - clienti e fornitori (117 + 1.674);
  - destinazioni;
  - dipendenti (con le date di assunzione e licenziamento);
  - mezzi;
  - articoli (20.621);
  - piano dei conti, IVA, pagamenti, causali e registri;
  - voci di costo, ODL, cespiti.
- Confronto con il programma:
  - i clienti si ritrovano tutti per P.IVA o codice fiscale;
  - 454 dipendenti su 480 si collegano;
  - 470 mezzi su 511 hanno il codice Project;
  - i fornitori nel programma sono ancora 0.
- Gli archivi grandi (cantieri, documenti, prima nota, scadenzario, rapportini) non passano attraverso la VPN: serve una copia compressa.
- Il piano, le corrispondenze verso il programma e verso Odoo e le decisioni da prendere sono in [MIGRAZIONE_PROJECT.md](MIGRAZIONE_PROJECT.md).

## v147 — 02/12/2026 — stato dalle date di assunzione e cessazione per tutte le divisioni e aziende

Richiesta di Filippo: la regola sullo stato deve valere per tutte le divisioni e tutte le aziende.
- **Il calcolo dello stato vale ora per tutti i dipendenti di tutte le aziende** (IGSA, IGSA FM) e di tutte le divisioni. È la stessa regola della v146:
  - assunzione futura → assunzione programmata;
  - contratto iniziato → in forza;
  - contratto finito → cessato dal giorno dopo la cessazione o la scadenza.
- **Facility:** nella scheda del dipendente (Anagrafiche → Dipendenti) ci sono **«Data di assunzione»** e **«Data di cessazione»**.
  - Quando c'è almeno una data, lo stato lo decidono le date e la casella «Dipendente attivo» sparisce.
  - Senza date, la casella resta e lo stato si indica a mano, come prima.
  - Nell'elenco compare «assunzione programmata dal …» o «cessato il …».
- **Stessa base dati:** le date della Facility sono salvate negli stessi documenti del contratto della scheda del personale Strade (Assunzione; Cessazione). Funzioni e schermate restano diverse tra le divisioni.
- L'aggiornamento automatico giornaliero passa tutte le aziende.
- **Effetto oggi:** nessun cambiamento sui dipendenti Facility (23 tra IGSA e IGSA FM), perché non hanno ancora date di assunzione o cessazione: lo prendono man mano che le inserite.
- Provato in locale con un dipendente Facility:
  - assunzione futura → «assunzione programmata»;
  - assunzione passata e cessazione passata → «cessato»;
  - tolta la cessazione → «in forza»;
  - tolte le date → torna la casella a mano.
- Pubblicato; ricaricare la pagina.

## v146 — 02/12/2026 — stato del dipendente dalle date di assunzione e cessazione (schema 95)

Richiesta di Filippo: gli stati in forza, cessato, potenziale, assunzione programmata si decidono dalle date di assunzione e cessazione.
- **Nuovo stato «Assunzione programmata».**
- **Come si decide lo stato** dai documenti del contratto nella scheda del dipendente (Assunzione; Proroga / trasformazione / cessazione):
  - **assunzione programmata**: la data di assunzione è futura;
  - **in forza**: il contratto è iniziato e non è finito;
  - **cessato**: il contratto è finito, cioè c'è una cessazione con data passata oppure il tempo determinato o stagionale è scaduto senza proroga. Il giorno della cessazione o della scadenza il dipendente è ancora in forza; dal giorno dopo è cessato;
  - un cessato con una nuova assunzione futura torna «assunzione programmata»;
  - **potenziale**: il candidato della selezione, finché non ha un documento di assunzione.
- **Quando si aggiorna:**
  - salvando o eliminando un documento del contratto (il messaggio dice il nuovo stato);
  - salvando il dipendente;
  - alla firma della lettera di assunzione;
  - **una volta al giorno in automatico**, perché le date passano.
- Nella scheda del dipendente, se ci sono i documenti del contratto, lo stato è bloccato con la scritta «dalle date del contratto»: per cambiarlo si modificano quei documenti. Chi non ha documenti del contratto mantiene lo stato scritto a mano.
- Elenco del personale: nel filtro c'è anche «Assunzione programmata».
- Programmazione: chi ha l'assunzione programmata dà errore solo nei giorni prima dell'assunzione.
- Vale solo per il personale Strade: i dipendenti della Facility non sono toccati.
- **In produzione:** 6 dipendenti con l'assunzione dal 10/12/2026 (BONVENTRE, ISLAMI, MEMEDI A., MEMEDI S., REDJEP) o dall'01/01/2027 (SGUERRI) sono passati da «in forza» ad «assunzione programmata». Nessun cessato: non ci sono cessazioni registrate e nessun contratto a termine è scaduto.
- Provato in locale (casi di calcolo, cessazione passata e futura, eliminazione del documento, programmazione) e sulla copia del database di produzione. Pubblicato; ricaricare la pagina.

## v145 — 02/12/2026 — contabilità del cantiere, documento Contabilità, SAL e fattura con evasione libera (schema 94)

Richiesta di Filippo sulla funzione «Costi e contabilità» del cantiere. Cosa è stato fatto, punto per punto.

**1) Scegliere un giorno e vedere tutti i cantieri con costi**
- A sinistra ci sono due modi: **Per cantiere** (come prima) e **Per giorno**.
- «Per giorno»: scegli la data e compaiono tutti i cantieri con costi quel giorno, con ore, costi, ricavi e lo stato della contabilità (✔ validata, da validare, nessuna).
- Un clic apre il cantiere direttamente su quel giorno.

**2) Righe di costo «evase» dalla contabilità**
- Nel giorno, ogni riga di costo ha due colonne nuove:
  - **«Contab. altre»**: quanto è già stato considerato in altre contabilità (passando il mouse si vedono le date);
  - **«In questa contabilità»**: la quantità che questa contabilità remunera.
- In «In questa contabilità» si scrive la quantità parziale, oppure si preme **«tutta»** per il residuo. C'è anche **«Contabilizza tutto il residuo»** per tutte le righe insieme.
- Non si può superare il residuo: il programma lo blocca con un messaggio.
- Le righe di costo sono quelle già esistenti:
  - manodopera, mezzi e attrezzature: una riga per risorsa e giorno;
  - materiali e noleggi: una riga per riga del documento prestazione.
- **«Mostra le righe di costo già contabilizzate»**: togliendo la spunta il capo cantiere nasconde le righe già remunerate del tutto in altre contabilità.
- **«Aggiungi i costi non contabilizzati dei giorni precedenti»**: mostra anche le righe dei giorni prima (ultimi 120 giorni) che hanno ancora un residuo, così una contabilità può remunerare costi di altri giorni.
- Nell'analisi del giorno compaiono anche i «costi considerati in questa contabilità» e il margine su quei costi.

**3) Validazione → documento «Contabilità» del ciclo attivo**
- Pulsante **«✔ Valida e genera Contabilità…»**: il programma chiede **N° SAL**, **codice dell'accordo quadro** e **codice dell'attuativo** (vale sia il codice interno sia quello del committente).
- Per comodità si può scegliere da un elenco uno dei documenti Contabilità aperti del committente, che compila i tre campi.
- **Se AQ o attuativo non sono quelli del cantiere**, compare un avviso con i codici giusti e la contabilità **non viene validata**.
- Se sono giusti, le righe della contabilità entrano nel documento **Contabilità** che ha in testata quel SAL, quell'AQ e quell'attuativo:
  - se c'è già un documento così ancora da evadere, le righe si aggiungono lì;
  - se quel documento è già tutto evaso da un SAL, il programma ne crea uno nuovo con gli stessi dati e lo dice.
- In testata ci sono N° SAL, AQ e attuativo; il **numero SAL si può modificare** anche a documento confermato.
- Le righe portano il cantiere e la data della contabilità.
- Ogni riga di contabilità è collegata nel database alla riga del documento.
- Una contabilità validata non si modifica. Si può **riaprire** finché non è in un SAL: le sue righe escono dal documento, che si elimina se resta vuoto.

**4) Contabilità → SAL → fattura**
- Dal documento Contabilità il pulsante **«→ Stato avanzamento lavori (SAL)»** evade le righe: l'evasione è normale, totale o parziale, con il collegamento riga per riga.
- Il SAL riporta in testata SAL, AQ e attuativo.
- Dal SAL si genera la fattura in due modi:
  - normale: «→ Fattura a cliente»;
  - **«→ Fattura con evasione libera»** (vedi il punto 6).

**5) Spostare righe tra documenti Contabilità**
- Nel documento Contabilità si spuntano le righe e si sceglie dove spostarle:
  - un altro documento Contabilità con lo stesso AQ e attuativo;
  - un nuovo documento con il **numero SAL** indicato.
- Si spostano solo le righe non ancora evase in un SAL.

**6) Fattura dal SAL con evasione libera**
- Si lavora per **gruppi**: ogni gruppo prende una o più righe del SAL, ciascuna con la quantità da evadere, e le trasforma in una o più righe di fattura con articolo, descrizione, quantità e prezzo diversi.
- Così si fanno tutti i casi:
  - una riga di SAL → più righe di fattura;
  - più righe di SAL → una riga di fattura;
  - anche molte → molte.
- **Il programma controlla che in ogni gruppo il totale delle righe di fattura sia uguale a quello delle righe del SAL**, e quindi anche i totali dei due documenti. Finché non coincidono la fattura non si crea.
- Comandi rapidi:
  - «Una riga per riga (1:1)»;
  - «Tutto in una riga»;
  - «Pareggia il totale», che mette nell'ultima riga il prezzo che fa tornare il conto.
- Nel database resta il collegamento di ogni riga di fattura alle righe del SAL che evade, con la quota di quantità e di importo. Così si vede quali righe del SAL sono fatturate e quali no.
- Sul SAL e sulla fattura ogni riga mostra a quali righe è collegata.
- Una fattura fatta così non si riapre in bozza: per cambiarla si annulla (il SAL torna da evadere) e si rifà.

**Corretto**
- I documenti arrotondavano il prezzo unitario a 2 decimali: un prezzo netto di listino con ribasso, per esempio 21,805, diventava 21,81 e i totali non tornavano.
- Ora prezzi a 4 decimali e quantità a 3.

**Provato in locale**, tutto il giro:
- vista per giorno;
- contabilità parziale e totale delle righe di costo, con il blocco oltre il residuo;
- validazione con AQ sbagliato (bloccata) e giusto;
- seconda contabilità accodata allo stesso documento;
- spostamento di righe in un nuovo SAL e ritorno;
- modifica del numero SAL;
- SAL dalla Contabilità;
- fattura con evasione libera, una riga divisa in due con il controllo dei totali;
- nuova contabilità sul SAL già fatturato, che crea un nuovo documento;
- riapertura della contabilità, bloccata se già in un SAL;
- stampa con SAL, AQ e attuativo.

Migrazione provata sulla copia del database di produzione, poi pubblicata (schema 94); il controllo di integrità è come prima. Ricaricare la pagina.

## v144 — 02/12/2026 — mappa dei mezzi GPS: sfondo corretto

Segnalazione di Filippo (con schermata): la mappa di «Mezzi GPS (Record)» mostrava «Access blocked» al posto delle strade.
- **Causa:** per sicurezza il programma non comunica ai siti esterni da quale pagina arriva la richiesta, mentre OpenStreetMap lo pretende per dare le immagini della mappa e altrimenti le blocca.
- **Corretto:** per le sole immagini della mappa il programma ora comunica il sito di provenienza (igsait.com), come chiede OpenStreetMap. Se le immagini non arrivano comunque, passa da solo a un altro sfondo con gli stessi dati (CARTO).
- Pubblicato; ricaricare la pagina.

## v143 — 02/12/2026 — voce di menu «Mezzi GPS (Record)»

Segnalazione di Filippo: «non vedo i comandi mezzi GPS Record».
- I comandi erano solo dentro «Control room: verifica ore», un posto difficile da trovare. Ora **«Mezzi GPS (Record)» è una voce di menu**: in **Operativo** (subito dopo «Anomalie dei mezzi») e in **Presenze** (subito dopo la Control room). La vede chi ha accesso alla Control room.
- La pagina ha mappa, abbinamenti di mezzi e autisti, «Aggiorna le posizioni», «Elabora viaggi e presenze» e le impostazioni; il pulsante nella Control room porta alla stessa pagina.
- Provato in locale: le due voci di menu, l'apertura della pagina con i 335 localizzatori, il passaggio dalla Control room. Pubblicato.

## v142 — 02/12/2026 — GPS Record nel programma: mezzi, autisti, viaggi, presenza sul cantiere, km nelle prestazioni, anomalie (schema 93)

Filippo ha scelto tutti gli usi proposti. In più ha chiesto: collegare gli autisti di Record ai dipendenti e ai mezzi; riportare sulla prestazione, per ogni mezzo, i km percorsi per quella prestazione (per il costo del gasolio: km × costo al km, quando ci sarà il registro del gasolio); integrare i dati di Record con le anomalie dei mezzi.
- **Control room → «🛰️ Mezzi GPS (Record)»:**
  - **Mappa:** i mezzi nella posizione attuale. Verde = motore acceso, grigio = spento, rosso = localizzatore guasto o alimentazione mancante; nei dettagli ci sono indirizzo, ora, velocità e autista.
  - **Mezzi:** abbinamento localizzatore → mezzo del programma (automatico per targa, telaio o matricola; si corregge a mano), km e ore motore totali, ultima posizione.
  - **Autisti:** abbinamento autista riconosciuto da Record (radiocomando o tessera) → dipendente (automatico per nome; si corregge a mano).
  - I pulsanti «Aggiorna le posizioni» ed «Elabora viaggi e presenze» lanciano a mano quello che il programma fa già da solo **ogni 15 minuti**.
  - Nella stessa schermata si impostano la distanza entro cui il mezzo è «sul cantiere» (300 m) e la chiave.
- **Viaggi:** per ogni mezzo ogni accensione (chiave inserita → tolta) con orario, ore, **km dal contachilometri** e autista (abbinato al dipendente). Vanno nella tabella GPS già usata dalla Control room per confrontare le ore.
- **Programmazione:** sotto ogni mezzo della squadra ci sono:
  - l'orario in cui è stato sul cantiere (arrivo–partenza e tempo);
  - km e orario di accensione del giorno, con gli autisti;
  - per oggi, la posizione attuale con la distanza dal cantiere.

  Avvisi: «GPS: guidato da …, non da chi è programmato» e «GPS: il mezzo non risulta arrivato sul cantiere».
- **Prestazione:** per ogni mezzo c'è la colonna **Km**, anche sulla riga persona + mezzo. Se resta vuota, al salvataggio si usano i km del GPS del giorno, divisi tra le prestazioni dello stesso giorno in proporzione alle ore; il segno 🛰️ indica i km presi dal GPS. I km si possono sempre correggere. Con il registro del gasolio basterà moltiplicare per il costo al km.
- **Anagrafica:** telaio e marca/modello del mezzo vengono completati da Record solo se sono vuoti.
- **Anomalie dei mezzi:** il programma le apre da solo con il segno «🛰️ GPS», una sola aperta per mezzo e tipo:
  - localizzatore guasto;
  - alimentazione mancante (batteria del mezzo staccata o scarica);
  - batteria di riserva del localizzatore bassa;
  - nessuna posizione da 7 giorni per un mezzo programmato nell'ultimo mese.
- **In produzione ora:** 335 localizzatori, 293 abbinati a un mezzo; 132 autisti, 108 abbinati a un dipendente. Sono elaborati il 01/12 (1.006 viaggi, 27.577 km) e il 02/12 fino ad ora (688 viaggi, 16.116 km), con 22 anomalie aperte (11 guasti, 4 alimentazione, 5 batteria, 2 senza segnale). La presenza sul cantiere comparirà quando le squadre avranno il punto di lavoro o le coordinate del cantiere.
- Provato in locale con i dati reali scaricati da Record (abbinamenti, mappa, elaborazione, viaggi del furgone EL757DF del 01/12, presenza sul cantiere, avviso autista, km nella prestazione dal GPS e corretti a mano, anomalie) e in produzione (giro completo). Corretti durante le prove: anomalie solo attuali (la prima versione ne apriva 119), connessione al database riaperta dopo i download lunghi, localizzatori installati da poco. Pubblicato con backup; schema 93.
- Da sapere: il programma tiene lo storico da ieri in avanti (Record ne conserva 6 mesi; se servono i mesi passati si possono scaricare a parte). Gli abbinamenti mancanti (42 localizzatori, quasi tutti macchine operatrici con matricola, e 24 autisti) si completano nella Control room.

## 02/12/2026 — collegamento a Record Italia (GPS dei mezzi): dati disponibili e proposta

Richiesta di Filippo: collegarsi a Record con la SecretKey e capire quali dati ci sono e come usarli nel programma.
- **Collegamento fatto.** La chiave è salvata solo nelle impostazioni del programma sul server, cifrata; **non è su GitHub**. Visto che è passata in chat conviene farla rigenerare a Record e poi aggiornarla nelle impostazioni. Le API sono `https://api.recorditalia.net` (intestazione `secret`, al massimo 5 chiamate al secondo), con la documentazione pubblica in `/docs/api-docs.json`. Utente API: `igsa_api`; flotta «IGSA SRL» (id 15335).
- **Servizi disponibili:**
  - `GET /owner/flotta` restituisce le flotte;
  - `POST /owner/posizione/flotta/{id}` restituisce tutti i dispositivi con l'ultima posizione;
  - `POST /owner/posizione/servizio/{id}` restituisce un dispositivo;
  - `POST /owner/storico/{id}` restituisce lo storico delle posizioni di un periodo (fino a 6 mesi indietro, date in UTC).
- **Dati di ogni dispositivo** (335 dispositivi: 144 furgoni, 83 macchine operatrici, 55 trattori stradali, 34 auto, 16 motrici):
  - anagrafica: targa, marca e modello, tipologia, telaio, IMEI, data di installazione;
  - contatori: km totali e ore di moto totali;
  - stato del dispositivo: guasto, connessione e alimentazione;
  - ultima posizione: latitudine e longitudine, velocità, indirizzo, ora, chiave inserita o tolta, tensione e batteria, ultimo evento (chiave inserita o tolta, alimentazione mancante, batteria bassa…);
  - **autista riconosciuto** con il radiocomando o il tachigrafo (nome).
- **Storico:** un punto ogni 30 secondi circa con posizione, velocità, km del contachilometri, chiave, autista ed eventi. Esempio: il furgone EL757DF del 01/12 ha 1.903 punti (circa 2 MB) e 409 km; la chiave è stata inserita alle 05:57 e tolta alle 14:34 (ora UTC); gli autisti riconosciuti sono tre.
- **Abbinamento con il programma:** 287 delle 315 targhe corrispondono a mezzi in anagrafica. Le 28 restanti sono per lo più macchine operatrici con matricola al posto della targa. 89 dei 124 autisti riconosciuti hanno lo stesso nome di un dipendente in forza.
- **Proposte d'uso:**
  1. viaggi del giorno (chiave inserita → tolta, km, ore, autista) scaricati in automatico nella tabella GPS già usata dalla Control room, al posto della configurazione generica;
  2. mezzo sul cantiere: confronto tra la posizione dei mezzi della squadra e i punti del cantiere programmato (arrivo, partenza, permanenza) e avviso se il mezzo è altrove;
  3. ore e km dei mezzi nella prestazione proposti dal GPS e confrontati con quelli dichiarati;
  4. autista riconosciuto confrontato con il conducente assegnato nella programmazione;
  5. km e ore totali aggiornati sui mezzi (manutenzioni e scadenze), e marca, modello, telaio e IMEI in anagrafica;
  6. posizione in tempo reale dei mezzi nella Control room e nella programmazione, con avvisi per guasto, alimentazione mancante e batteria bassa.
- Tecnico: in `aggiorna.php` ci sono due nuove azioni, solo con la chiave di aggiornamento. `rec_chiave` salva la chiave cifrata; `rec_esplora` fa chiamate di prova verso `*.recorditalia.net` senza mai restituire la chiave.

## v141 — 02/12/2026 — campo SIV visibile per Autostrade per l'Italia (schema 92)

Segnalazione di Filippo: «non vedo il campo richiedi SIV».
- **Causa:** il SIV compare solo per i committenti che lo richiedono, e su Autostrade per l'Italia la casella «Richiede il SIV» non era ancora spuntata; inoltre le squadre del 01–03/12 erano già state validate col vecchio passo unico.
- **Corretto:** per i committenti che usano il portale Autostrade (Autostrade per l'Italia) il SIV ora è richiesto. Le squadre in bozza mostrano «Valida provvisoria»; quelle in provvisorio «📧 Richiedi SIV», il campo «numero SIV» e «Valida definitiva».
- Le squadre **già validate** senza SIV mostrano lo stato «validata · SIV mancante», il pulsante «📧 Richiedi SIV» e il campo per scrivere il numero, senza doverle ritirare.
- Provato in locale con le stesse impostazioni della produzione (squadra validata senza SIV e squadra in bozza); migrazione su copia dei dati di produzione. Pubblicato con backup; schema 92.

## v140 — 02/12/2026 — email della richiesta SIV indicata dall'utente (schema 91)

Richiesta di Filippo: dare all'utente la possibilità di indicare la mail a cui mandare la richiesta di SIV.
- Nella finestra «Richiesta di apertura SIV» il campo **A** è modificabile: si scrivono uno o più indirizzi (separati da virgola); è proposto quello del committente, se c'è. Gli indirizzi sbagliati vengono segnalati.
- Casella **«Usa questo indirizzo anche le prossime volte per …»** (per chi può modificare le anagrafiche): l'indirizzo diventa quello proposto per quel committente. È già spuntata quando il committente non ne ha ancora uno.
- Nella scheda del committente: casella **«Richiede il SIV»** (validazione provvisoria, richiesta SIV, validazione definitiva) anche senza un'email fissa, e il campo «Email proposta per la richiesta di apertura SIV».
- Provato: committente che richiede il SIV senza email, validazione provvisoria, finestra con «A» vuoto, email sbagliata segnalata, invio a due indirizzi (ricevute), indirizzo salvato sul committente e riproposto all'invio successivo. Pubblicato con backup; schema 91.

## v139 — 02/12/2026 — barriere dello spartitraffico, km sullo schema, SIV e validazione in due tempi, strade dei committenti (schema 90)

Richiesta di Filippo: 1) mostrare al capo cantiere i tipologici di barriera del margine sinistro (spartitraffico) dal «lavori in corso» all'ultima testata, per scegliere i supporti dei cartelli; 2) scrivere km e posizioni sullo stesso schema segnaletico invece di un nuovo disegno; 3) validazione provvisoria, richiesta di apertura SIV ad Autostrade, SIV sulla prestazione, validazione definitiva e solo allora programma sullo smartphone; 4) strade/autostrade legate ai committenti, schemi legati al committente, coordinate dai km da OpenStreetMap per gli altri committenti, posizionamento manuale per chi non è Autostrade per l'Italia.
- **Barriere dello spartitraffico:** nella finestra «Segnaletica» (scheda Posizionamento e sicurezza), nell'anteprima, nel programma stampato e nella «mia giornata» c'è il riquadro «Margine sinistro (spartitraffico) dal «lavori in corso» alla testata»: tipologico (New Jersey in calcestruzzo, guardrail a tripla o doppia onda, muro, varco, barriera integrata…), metri per tipologico, e per ogni tratto km da–a, codice, mono/bifilare, posa (terra o cordolo) e descrizione del catalogo ASPI. Esempio reale A14 crescente lavoro 111+200: dal 109+321 al 110+125 New Jersey in calcestruzzo A.1.4 bifilare su terra.
- **Km sullo schema:** l'anteprima ora mostra lo schema scelto con sopra le etichette dei km nei punti dello schema (cartello «lavori in corso», ultima freccia della testata, punto di lavoro, fine) e, a monte dello schema, il cartello «favorire il rientro» e il mezzo integrativo con i loro km. La posizione dei punti è già indicata per F.1, F.2, F.3, F.13, F.14, F.16, F.18, F.19, F.48 («lavori in corso» e testata); **per gli altri schemi e per punto di lavoro e fine si indica una volta** in Tabelle → Schemi segnaletici (scheda dello schema: scegli il punto e fai clic sull'immagine). Finché manca, l'anteprima lo dice sotto lo schema.
- **SIV e validazione in due tempi** (per i committenti con l'email SIV, in Anagrafiche → Committenti): «Valida provvisoria» → «📧 Richiedi SIV» (email ad Autostrade già compilata con impresa, cantiere, data e ora, turno, strada, carreggiata, corsia, km dei punti, schemi, lavori e preposto; si può correggere prima dell'invio; le risposte arrivano al capo cantiere) → si scrive il numero SIV nella squadra → «Valida definitiva». Solo dopo la definitiva il preposto vede la programmazione sullo smartphone. Il SIV passa al documento prestazione (dove si può correggere) e compare nella stampa. Per gli altri committenti la validazione resta in un solo passo.
- **Strade dei committenti:** «Autostrade» si chiama «Strade e autostrade» e ogni strada ha i suoi committenti (casella nella scheda della strada). Nei campi «Strada/autostrada» di cantiere, programma e prestazione si vedono solo le strade del committente del cantiere (tutte, se al committente non è collegata nessuna strada). Le strade del portale Autostrade sono già collegate ad Autostrade per l'Italia.
- **Committenti con o senza portale:** nella scheda del committente la casella «Usa il portale Autostrade (AGE)» (già attiva per Autostrade per l'Italia). Per gli altri committenti il pulsante diventa «📍 Coordinate dai km (OpenStreetMap)» (stesso funzionamento di prima, cambia solo la fonte) e il posizionamento è manuale: niente analisi automatica del tratto, i punti si scrivono a mano. Gli schemi restano legati al committente come prima.
- Provato: configurazione del committente (anche email sbagliata segnalata), strade con committenti e filtro nel cantiere, validazione provvisoria (non visibile sullo smartphone), definitiva senza SIV bloccata, anteprima e invio dell'email SIV (ricevuta dal server di posta di prova), SIV salvato e definitiva (visibile sullo smartphone), SIV ereditato e corretto nella prestazione, barriere (dati veri dal server di produzione), km sullo schema e stampa, editor delle posizioni sullo schema, committente senza portale (pulsante OpenStreetMap, nessuna analisi, rifiuto anche lato server), migrazione su copia dei dati di produzione. Pubblicato con backup; schema 90.
- **Da fare:** in Anagrafiche → Committenti → Autostrade per l'Italia scrivere l'email per la richiesta SIV (finché è vuota la validazione resta in un passo); collegare le strade agli altri committenti (ANAS ecc.); il programma non legge da solo la risposta di Autostrade: il numero SIV si scrive a mano.

## v138 — 02/12/2026 — punti del cantiere, inizio prima degli ostacoli, cartelli veri nelle stampe (schema 89)

Richiesta di Filippo: su cantiere, prestazione e programmazione i punti di posizione (punto di lavoro, fine +50 m, ultima freccia della testata −200 m, «lavori in corso» dallo schema, «favorire il rientro» −1000 m, mezzo integrativo −200 m), parametri modificabili, corsia interessata sul cantiere, inizio del cantiere prima degli ostacoli entro 400 m, tutto in stampa, cartelli disegnati come sono davvero.
- **Campi di posizione nuovi** su cantiere, documento prestazione e squadra del programma (ereditati dal cantiere alla programmazione e alla prestazione): autostrada, carreggiata, **corsia interessata**, **punto di lavoro** (km e coordinate, scritto dall'utente) e i punti calcolati con km e coordinate, nel verso di marcia: mezzo integrativo, cartello «favorire il rientro», cartello «lavori in corso», ultima freccia della testata (inizio del cantiere), punto di lavoro, fine del cantiere. Il pulsante **«📍 Calcola i punti dal portale Autostrade»** li riempie (tutti modificabili). Sulla squadra c'è la versione compatta (punto di lavoro e riepilogo); il dettaglio si modifica nella finestra «Segnaletica».
- **Calcolo:** fine = lavoro + 50 m; testata = lavoro − 200 m; se c'è un **ostacolo a meno di 400 m prima della testata** (curva stretta, dosso, galleria, corsie di immissione o uscita dello svincolo) la testata va **prima dell'ostacolo** (con un margine) e il controllo si ripete; poi «lavori in corso» = testata − distanza dello schema, «favorire il rientro» = lavori − 1000 m, mezzo integrativo = rientro − 200 m. Il programma avvisa se un cartello cade su un ostacolo e indica la piazzola vicina al mezzo integrativo.
- **Parametri** modificabili in Tabelle → Autostrade: 50 m (fine), 200 m (testata), 1000 m (rientro), 200 m (mezzo integrativo), **400 m (ostacolo)**, 800 m («lavori in corso» se lo schema non lo indica), 150 m (cartelli vicino agli ostacoli), oltre a raggio minimo di curva (600 m), margine prima dell'ostacolo (150 m) e spostamento massimo (3000 m).
- **Distanza del «lavori in corso» sullo schema:** nuovo campo nella scheda dello schema. Letta sugli schemi ASPI: F.2, F.3, F.14, F.18 = 804 m; F.15, F.35, F.49 = 1164 m; F.16, F.19 = 1320 m. **Per gli altri schemi va scritta** (finché manca si usa il parametro di 800 m e il programma lo dice).
- **Corsia interessata:** dal cantiere (o dalla squadra) prefiltra la proposta dello schema, insieme a corsie, emergenza, svincolo e galleria dal portale.
- **Stampa e anteprima:** tabella dei punti con km e coordinate (link alla mappa) e i simboli corretti: **il cartello «favorire il rientro» e il cartello «lavori in corso» sono le immagini del disciplinare ASPI**, la freccia della testata è il segnale di passaggio obbligatorio (a sinistra, o a destra se è chiusa la corsia di sorpasso); punto di lavoro, fine e mezzo integrativo hanno segni neutri che non sembrano cartelli. Tolti i simboli che potevano sembrare cartelli (⚠️, triangolo vuoto): le indicazioni hanno le etichette «posizionamento» e «sicurezza». Anche nella «mia giornata».
- Esempi reali dal portale: A1 crescente, lavoro al 218+300 dentro la galleria Gardelletta → testata anticipata al 217+661 (prima della galleria), «lavori in corso» 216+857 (avviso: cade nella galleria Campolungo), «favorire il rientro» 215+857 e mezzo integrativo 215+657 (avviso: nella galleria Vado). A14 crescente, lavoro al 111+200 → dosso prima della testata, testata anticipata al 110+125.
- Provato: campi e calcolo su cantiere (salvataggio, km sbagliato segnalato), eredità sulla nuova squadra e sulla prestazione, scheda prestazione, squadra (corsia e punto di lavoro), finestra Segnaletica (analisi, criteri con la corsia, distanza dallo schema scelto, modifica e salvataggio dei punti), anteprima con i cartelli, stampa dell'anteprima e del programma, «mia giornata», distanza nello schema, migrazione su copia dei dati di produzione, calcolo reale dal server di produzione. Pubblicato con backup; schema 89.
- Nota: sul T06 (tangenziale di Bologna) gli ostacoli sono tanti e vicini, quindi l'inizio del cantiere può spostarsi anche di 2 km: se serve si alza il raggio minimo di curva o si riduce la distanza ostacolo-testata.

## v137 — 02/12/2026 — un solo pulsante «Segnaletica» con schema proposto, posizionamento e anteprima (schema 88)

Richiesta di Filippo: togliere «Verifica», un solo pulsante «Segnaletica» con lo schema già proposto dai dati AGE, le indicazioni di posizionamento e sicurezza e un'anteprima con lo schema e i km.
- **Tolti** i pulsanti «📍 Verifica» (la verifica su OpenStreetMap è superata dai dati del portale Autostrade) e «📝 Posizionamento». Sulla squadra resta **«🚧 Segnaletica»** (con il numero di schemi, 📍 se c'è il posizionamento, ⚠ se ci sono indicazioni critiche). Km e coordinate si scrivono sempre sulla squadra.
- **Scheda 1 — Schema segnaletico:** all'apertura il programma analizza da solo il tratto sul portale Autostrade (circa 40 secondi; di nuovo se cambiano km o carreggiata) e propone gli schemi più adatti con il motivo. Dal portale prende numero di corsie, corsia di emergenza (presente, ridotta o assente), larghezza della carreggiata, svincolo vicino e galleria; dalla descrizione dei lavori prende la corsia interessata (es. «chiusura corsia 2») e se il cantiere è fisso o mobile. I criteri si possono correggere e la proposta si aggiorna; sotto resta la scelta libera tra tutti gli schemi con i filtri.
- **Scheda 2 — Posizionamento e sicurezza:** come nella v136, più la colonna «Da usare» per scegliere quali indicazioni vanno nell'anteprima, nel programma stampato e nella «mia giornata». In automatico sono scelte le critiche e quelle di sicurezza; le scelte fatte a mano restano anche se si rifà l'analisi. Nuove indicazioni dal portale: **fine delle corsie di accelerazione** (es. T06: «13+842 fine della corsia di accelerazione»), inizio delle corsie di decelerazione, tratti senza corsia di emergenza, cambi del numero di corsie.
- **Scheda 3 — Anteprima:** km del primo cartello e della prima freccia della testata, una striscia della carreggiata nel verso di marcia con le indicazioni scelte numerate al loro km, l'elenco e l'immagine degli schemi scelti; pulsante «🖨️ Stampa».
- Esempi reali: T06 decrescente 13+200 → 2 corsie con emergenza, svincolo vicino; A14 crescente 111+000 → 3 corsie, carreggiata 14 m, inizio della corsia di decelerazione al 110+966.
- Corretto: il portale rispondeva vuoto quando la sessione dell'applicazione scadeva; ora il programma la riprepara da solo.
- Provato: un solo pulsante, analisi automatica all'apertura, criteri e proposte (anche cambiando la corsia interessata), scelta e salvataggio dello schema, colonna «Da usare», nuova indicazione a mano, anteprima con striscia e schema, stampa dell'anteprima, nuova analisi che conserva le scelte, programma stampato, «mia giornata», migrazione su copia dei dati di produzione, dati reali del portale dal server. Pubblicato con backup; schema 88.
- Numerazione delle corsie nella descrizione dei lavori: corsia 1 = marcia, ultima = sorpasso, quelle in mezzo = centrale. **Confermata da Filippo** il 02/12/2026: resta così.

## v136 — 02/12/2026 — indicazioni di posizionamento della segnaletica e informazioni di sicurezza (schema 87)

- **Nuovo pulsante «📝 Posizionamento»** su ogni squadra del programma lavori (e nuova scheda nella finestra Segnaletica/Verifica): km del primo cartello, km della prima freccia della testata e un elenco di indicazioni con km, tipo (📌 posizionamento o ⚠️ sicurezza) e «critica», come negli schemi T06 Nord (es. «14+900 favorire il rientro zebratura uscita 7», «15+100 mezzo integrativo in piazzola tecnica»). Il capo cantiere le scrive, corregge, aggiunge o toglie.
- **«🛣️ Proponi dal portale Autostrade»:** dalla progressiva di inizio e dalla carreggiata della squadra il programma calcola il primo cartello (presegnalamento impostato, oggi 1000 m) e interroga il portale intorno al primo cartello, alla testata e lungo il tratto. Elenca con il km: curve, dossi, avvallamenti, pendenze forti, svincoli, piazzole della carreggiata (utili per il mezzo integrativo), ponti e viadotti, gallerie, aree di servizio, pannelli a messaggio variabile, cantieri SIV ancora aperti. Se un elemento critico è a meno di 150 m dal primo cartello o dalla testata propone lo spostamento con il km: anticipare il primo cartello, oppure spostare la testata prima o dopo l'elemento. Le indicazioni scritte a mano restano; si rigenerano solo quelle automatiche.
- Esempio reale (T06, carreggiata decrescente, inizio 13+200): primo cartello 13+900; curva a 92 m dal primo cartello → anticiparlo al 14+129; curva a 69 m dalla testata → testata al 13+407 o al 13+123; svincolo 6 Castelmaggiore al 13+681; piazzola al 13+880; ponte Canali Battiferro e Navile al 13+007; 4 cantieri SIV in zona (viadotto, pali luce, ispezione opera d'arte).
- **Dove si vedono:** nel programma lavori stampato (riquadro sotto la squadra, le critiche in rosso) e nella «mia giornata» della squadra sullo smartphone.
- I km degli elementi senza progressiva nel portale sono stimati proiettandoli sul tratto: vanno sempre controllati sul posto. Il portale non distingue sempre la carreggiata per curve e dossi.
- Provato: scheda, aggiunta/rimozione/salvataggio, km errato segnalato, proposta (dati del portale reali sul server di produzione su T06 e A14, e scrittura simulata in locale), ripetizione della proposta senza doppioni, stampa, «mia giornata», migrazione su copia dei dati di produzione. Pubblicato con backup; schema 87.
- Da ricordare: cambiare la password del portale Autostrade (è passata in chat) e aggiornarla nelle impostazioni.

## v135 — 02/12/2026 — collegamento al portale Autostrade e coordinate di inizio e fine del tratto (schema 86)

Filippo ha deciso di procedere e ha fornito le credenziali (salvate solo nelle impostazioni del programma sul server, password cifrata; **non sono su GitHub**; consigliato cambiarle dato che sono passate in chat, poi aggiornarle nelle impostazioni).
- **Il collegamento funziona.** Il portale (accesso IBM, poi l'applicazione «Google Earth Enterprise per Autostrade») ha servizi dati interrogabili dal programma: rami e progressive di tutti i tronchi ASPI, **coordinate da km per carreggiata**, oggetti vicino a un punto (svincoli, barriere, curve, dossi, piazzole, segnali, ponti…), livelli completi (curve, clotoidi, dossi, salite/discese, gallerie, esazione, piazzole, limiti di velocità, corsie…) e **cantieri SIV** per area con stato e giorni. Esempio verificato: T06 Complanare di Bologna km 13+050, carreggiata crescente 44.53037, 11.34190.
- **Coordinate dai km:** il pulsante «📍 Coordinate dai km» (cantiere, programma lavori, documento prestazione) calcola inizio e fine dal portale Autostrade per la carreggiata scelta; se il portale non risponde usa i punti noti di prima.
- **Inizio e fine del tratto:** cantiere, squadra del programma e documento prestazione hanno ora latitudine e longitudine sia di inizio sia di fine; programma e prestazione le ereditano dal cantiere (la prestazione dalla squadra del giorno).
- **Timbratura:** confrontata con il tratto (distanza dalla linea tra inizio e fine) della squadra programmata quel giorno, altrimenti del cantiere; per i dipendenti con luogo fisso di timbratura resta il confronto con il luogo fisso.
- Provato: salvataggio e lettura delle coordinate (anche formato errato segnalato), campi e pulsante nelle schermate cantiere, programma, prestazioni; servizi del portale dal server di produzione. Pubblicato con backup; schema 86.
- **Prossimi passi (B):** sullo schema scelto per la squadra le indicazioni di posizionamento (km del primo cartello e della prima freccia della testata, note con km come negli schemi T06 Nord), proposte in automatico dagli elementi del portale (curve, dossi, svincoli, piazzole, corsie di accelerazione…) con il suggerimento di spostare i cartelli; nel programma lavori i cantieri SIV e le criticità del tratto per la sicurezza dei lavoratori.

## 02/12/2026 — collegamento al portale Autostrade (Google Earth Enterprise) e coordinate dei cantieri: analisi e proposta

**Domanda di Filippo:** collegare il programma a https://www2.autostrade.it/AGE/ (con utente e password) per: 1) latitudine e longitudine dai km; 2) suggerire la segnaletica; 3) arricchire lo schema segnaletico con le informazioni di dettaglio (km del primo cartello e della prima freccia della testata, e vedi gli schemi T06 Nord allegati: «favorire il rientro 14+900 zebratura uscita 7», «mezzo integrativo 15+100 piazzola tecnica», «13+400 fine della corsia di accelerazione», «fermarsi in piazzola tecnica e camminare dietro il guard rail»…), verificando curve, dossi, svincoli e proponendo di spostare i cartelli; nel programma lavori anche ogni informazione utile alla sicurezza (cantieri SIV presenti, criticità).

**Risposta:**
- Il portale è un'area riservata con accesso (utente e password); dalla pagina pubblica non si vede nessuna interfaccia per i programmi. Collegarsi è tecnicamente possibile solo se dopo l'accesso i dati (progressive, svincoli, aree, esazione, SIV) arrivano come dati leggibili (livelli KML/vettoriali o servizi): se sono solo immagini della mappa non si possono interrogare. Va verificato entrando.
- Prima di collegare il programma serve il consenso di Autostrade all'uso automatico dell'area riservata da parte di un programma (le credenziali sono personali o aziendali per l'uso a video); meglio chiedere ad ASPI un accesso dedicato o un servizio dati per gli appaltatori.
- Le credenziali **non vanno scritte in chat**: si inseriscono nelle impostazioni del programma (come le altre chiavi), il programma le usa solo dal server.
- Situazione attuale (dalla v114): coordinate sul dipendente con luogo fisso di timbratura (confronto con la timbratura: già così); sul cantiere un solo punto (inizio) con autostrada, carreggiata, da km/a km; sulla squadra del programma e sul documento prestazione autostrada, carreggiata e km; verifica della testata da OpenStreetMap (curve, svincoli, gallerie, corsie di accelerazione/decelerazione, esazione, aree) con proposta di allungare inizio e fine; timbratura confrontata con il luogo fisso del dipendente o con il punto del cantiere.

**Proposta di lavoro:**
- A (subito, senza il portale): sul cantiere latitudine e longitudine sia del km di inizio sia del km di fine (calcolate dai km con i dati disponibili, modificabili); ereditate dal programma lavori e dal documento prestazione (modificabili per il giorno); timbratura confrontata con il tratto del cantiere (distanza dal tratto tra i due punti) o con il luogo fisso del dipendente.
- B (subito): sullo schema scelto per la squadra le «indicazioni di posizionamento»: km del primo cartello e della prima freccia della testata e un elenco di note con km (rientro, mezzo integrativo, piazzole, zebrature, uscite, fine corsia di accelerazione, cosa fare…), proposte in automatico dalla verifica del tratto e modificabili dal capo cantiere; stampate nel programma e visibili nella «mia giornata»; nel programma anche le informazioni di sicurezza del tratto.
- C (quando ci sono credenziali e consenso): collegamento al portale per km → coordinate, elementi del tratto e cantieri SIV, al posto/in aggiunta di OpenStreetMap.

## v134 — 02/12/2026 — unione dei clienti doppi Basko e Nume

Come indicato da Filippo, tenuti i clienti della divisione Strade:
- **Basko**: #4 «Basko S.p.a.» unito in **#37 «BASKO SPA Unipersonale»**.
- **Nume**: #5 «Nume S.r.l.» unito in **#38 «NUME SRL Unipersonale»**.

I clienti che restano tengono i loro dati (i campi vuoti si completano con quelli dell'altro: qui non è servito, quelli Facility erano senza dati in più) e ora sono abbinati sia a Facility sia a Strade. Sono passati al cliente che resta: abbinamento alla divisione Facility, listini (1 per cliente), cantieri Facility che li hanno come cliente di fatturazione (7 Basko, 2 Nume), contratti che li hanno come cliente di fatturazione (1 + 1). L'unione è annotata nello storico del cliente. Backup del database fatto subito prima.
- ANAS: le strutture territoriali restano separate e il controllo di integrità non le segnala più come doppioni.
- Il controllo di integrità ora segnala **solo 1 cosa**: il codice fiscale non valido del dipendente #234 (da correggere nella sua scheda).
- Nota: la prima esecuzione aveva lasciato i 2 contratti con il vecchio cliente di fatturazione (colonna senza vincolo nel database); corretto subito e ora la funzione di unione sposta anche quelle colonne.

## 02/12/2026 — clienti doppi segnalati dal controllo di integrità (domanda di Filippo)

Non sono 3 clienti ma 3 gruppi con la stessa partita IVA (azienda IGSA):
- **Basko**: #4 «Basko S.p.a.» (Facility, inserito a mano) e #37 «BASKO SPA Unipersonale» (Strade, dall'importazione del gestionale), stessa P.IVA e C.F. 03552200101 → è la stessa società registrata due volte.
- **Nume**: #5 «Nume S.r.l.» (Facility) e #38 «NUME SRL Unipersonale» (Strade), P.IVA 03383830100 → stessa società due volte.
- **ANAS**: #11 «ANAS S.P.A.» e le Strutture Territoriali Marche (#22), Lombardia (#26), Piemonte-Valle d'Aosta (#30), Umbria (#31), Toscana (#32), tutte P.IVA 02133681003 / C.F. 80208450587 (Strade) → sono committenti distinti nel gestionale con la stessa P.IVA: corretto tenerli separati (l'importazione non li unisce apposta).

Proposta: unire Basko #4 + #37 e Nume #5 + #38 in un solo cliente ciascuno, abbinato a entrambe le divisioni (i documenti, cantieri e collegamenti passano al cliente che resta); ANAS resta com'è e il controllo non lo segnalerà più come errore. Confermato da Filippo: «procedi, tieni quello che trovi nella divisione stradale» → fatto nella v134.

## v133 — 02/12/2026 — fase 4C: registro unico delle ore (schema 85) — fase 4 completa

- Nuova tabella **`ore_registro`**: tutte le ore lavorate e i giustificativi di tutte le divisioni (azienda, divisione, dipendente, cantiere, giorno, ore, giustificativo, valore scritto, origine e riferimento alla riga della griglia o al documento).
- **Facility:** le celle della rilevazione sono confluite nel registro (469 in produzione); la griglia mostra e salva esattamente come prima (stesso valore scritto: «8», «RO1», «ML»…). Controllato che celle prima e dopo siano identiche.
- **Strade:** le ore del personale dei documenti prestazione sono nel registro; il documento, i costi e le presenze mostrano le stesse quantità di prima (controllato che siano identiche).
- Come da tua indicazione, i funzionamenti restano diversi per divisione: in Facility la griglia di rilevazione, in Strade i documenti prestazione; cambia solo dove sono salvate le ore.
- Provato: celle (ore, giustificativo di giornata riportato e tolto su tutti i cantieri, cancellazione), righe del mese, collegamento ore ai rapportini e scollegamento, salvataggio del cantiere con i previsti, cambio nome del dipendente, importazione previsti, paghe; documenti prestazione nuovo/modifica/eliminazione con scarico e rientro del furgone, costi del personale e tariffe; tutte le schermate di rilevazione, paghe, costi, presenze, prestazioni, la mia giornata, programma, controllo.
- Pubblicato con backup; schema 85; integrità invariata.
- **La riorganizzazione del database (fasi 1–4) è completa.**

## v132 — 02/12/2026 — fase 4B: rilevazione Facility con i dipendenti per id (schema 84)

**Indicazione di Filippo (registrata anche in RIORGANIZZAZIONE_DB.md):** si uniforma la base dati, non le funzioni e le visibilità; i funzionamenti diversi tra divisioni e tra aziende devono restare. Tutte le fasi fatte finora rispettano questo principio: hanno cambiato solo dove sono salvati i dati, con le stesse schermate, flussi, permessi e regole per divisione e azienda.
- Nella rilevazione Facility il dipendente non è più scritto per nome in 4 tabelle (giustificativi di giornata, celle scritte a mano, previsti, righe aggiunte nel mese): è collegato all'anagrafica per id e il nome si legge da lì. Cambiando il nome di un dipendente, rilevazione e giustificativi seguono da soli.
- In produzione: 38 giustificativi, 469 celle, 23 previsti, 9 righe del mese portati senza perdite (tutti abbinati).
- Provato: ore in una cella, giustificativo di giornata (ML) riportato e poi tolto da tutti i cantieri del dipendente, cancellazione di una cella, riga aggiunta nel mese con ore e sua eliminazione, mese della rilevazione, salvataggio del cantiere con i previsti, cambio del nome del dipendente, importazione dei previsti, paghe, schermate rilevazione, ore dipendenti, paghe, cantieri, dipendenti.
- Pubblicato con backup; schema 84; integrità invariata.
- Prossima: 4C, registro unico delle ore lavorate e delle assenze (Facility e Strade), mantenendo il funzionamento di ciascuna divisione.

## v131 — 02/12/2026 — fase 4A: costi in una sola tabella (schema 83)

Scelta di Filippo per la fase 4: **A, tabella unica delle ore**. Piano: 4A costi ✔, 4B dipendenti per id nella rilevazione, 4C registro unico delle ore.
- I costi del personale e dei mezzi sono ora in **una sola tabella `costi`** (azienda, dipendente/mezzo/attrezzatura, costo mensile o orario, mese) al posto di tre: costi mensili Facility (18 righe in produzione, tutte portate), costi orari Facility (vuota, non più usata) e tariffe orarie Strade.
- Provato: costi mensili del personale (lettura, salvataggio, cancellazione) e schermate costi, analitica e confronto in Facility; tariffe orarie Strade (lettura, salvataggio, cancellazione), costi dei cantieri, schermate tariffe, costi e prestazioni.
- Pubblicato con backup; schema 83; integrità invariata.

## v130 — 02/12/2026 — fase 3D: RdA e documenti prestazione nel motore documenti (schema 82) — fase 3 completa

- **Richieste d'acquisto** (tipo «RDA», con la divisione della richiesta: Facility o Strade) e **documenti prestazione** (tipo «PRE») hanno la testata nel motore documenti; i dati propri restano nelle loro tabelle. Stessi id e numeri: righe, offerte, eventi, messaggi, notifiche, liste di prelievo, scarichi del furgone e liste di rientro restano collegati.
- Ora **tutti i documenti** (segnalazioni, richieste extra, rapportini, contratti, preventivi, RdA, prestazioni e i documenti di magazzino/acquisti/vendite) hanno la testata unica nel motore documenti.
- Provato tutto in entrambe le divisioni:
  - RdA: nuova, modifica, inserisci, rimanda al richiedente, verifica del magazzino parziale (con lista di prelievo creata) e totale, ritiro e chiusura, presa in carico, offerte, invio in autorizzazione sotto soglia (autorizzata subito) e sopra soglia, rimanda agli acquisti, approvazione, rifiuto, annullamento, chat, elenchi;
  - prestazioni: nuova, modifica (con il controllo delle modifiche concorrenti), scarico del furgone e lista di rientro collegati, meteo (in prova il servizio esterno non è raggiungibile: l'errore viene registrato correttamente), elenco, eliminazione; schermate prestazioni, costi, la mia giornata, programma, documenti.
- Pubblicato con backup; schema 82; integrità invariata.
- Prossima: **fase 4**, registro ore unico (rilevazione Facility e presenze Strade) e costi orari in una sola tabella.
- Situazione attuale della fase 4: in Facility le ore sono nella griglia della rilevazione (celle scritte a mano, giustificativi di giornata, righe aggiunte nel mese, previsti dalle assunzioni) con i dipendenti scritti **per nome** in 4 tabelle; in Strade sono nelle righe «personale» dei documenti prestazione e nelle timbrature. I costi sono in 3 tabelle (costi mensili e orari dei dipendenti Facility, costi orari Strade di dipendenti/mezzi/attrezzature).
- Da fare in ogni caso: dipendenti collegati per id (non più per nome) e **una sola tabella dei costi** (azienda, genere dipendente/mezzo/attrezzatura, mese, costo mensile o orario).
- **Domanda aperta a Filippo** sul registro ore:
  - A (consigliata): una sola tabella delle ore lavorate e delle assenze (azienda, divisione, dipendente, cantiere, giorno, ore, giustificativo, origine e documento), che la rilevazione Facility e i documenti prestazione Strade scrivono e leggono. I previsti Facility restano calcolati dalle assunzioni.
  - B: le fonti restano separate, unite solo da una vista comune per paghe, costi e report. Rischio minimo.

## v129 — 02/12/2026 — prove complete delle funzioni riorganizzate

Su richiesta di Filippo ho provato **tutte** le funzioni toccate dalla riorganizzazione (fasi 1–3), in locale, ripristinando i dati dopo le prove che cancellano:
- Contratti: unione di due contratti, collega/scollega preventivo, ordine dei file da stampare, report PDF, destinatari del report, invio del report per email, nuovo da preventivo, Word, stato, eliminazione.
- Preventivi: ordine dei file, informazioni e spostamento in un'altra azienda (con copia del cliente: testata, tipo e divisione dell'altra azienda), revisione, richiesta extra da preventivo.
- Posta in arrivo: smistamento come richiesta extra e come segnalazione.
- Rilevazione ore: collegamento ore a un rapportino nuovo ed esistente, data di chiusura, scollegamento (il rapportino vuoto si elimina con la sua testata).
- Azzeramento di richieste extra e segnalazioni: nessuna testata orfana.
- Importazioni: cantieri Facility (aggiorna e sostituisci: i cantieri Strade non vengono toccati), elenco cantieri Strade (nuovo e aggiornamento), personale con documenti collegati (reimportazione senza doppioni).
- Personale: visita medica con ordine di servizio, rinnovi (eliminazione), eventi formativi (documenti previsti, esito con presenti/assenti, eliminazione), selezione (candidato con CV, invio della proposta, firma della lettera di assunzione con documento e lettera allegata).

Corretti 2 errori trovati con le prove (pubblicati con backup):
- smistare come segnalazione una mail arrivata prima della v121 dava errore: il suggerimento puntava al vecchio numero del cantiere; ora il cantiere si verifica e, se non esiste, la mail viene riconosciuta di nuovo;
- alla firma della lettera e all'invio della proposta il documento del dipendente veniva ricavato dall'«ultimo inserimento» (corretto solo per coincidenza): ora usa il numero restituito dalla scrittura.

## v128 — 02/12/2026 — fase 3C: contratti e preventivi nel motore documenti (schema 81)

- **Contratti** (tipo «CTR») e **preventivi** (tipo «PRV») hanno la testata nel motore documenti; testi, sezioni, valori, modelli e collegamenti restano nelle loro tabelle. Stessi id e stessi numeri (numerazione unica di gruppo per anno come prima); le revisioni dei preventivi mantengono lo stesso numero.
- Funzionano come prima: salvataggio (con il controllo se un altro utente ha modificato nel frattempo), cambio di stato, Word, nuovo contratto da preventivo accettato, richiesta extra da preventivo, revisione, spostamento del preventivo in un'altra azienda, eliminazione, unione dei contratti, storico delle modifiche.
- Provato in locale e sulla copia di produzione (tutte le operazioni sopra e le schermate contratti, preventivi, rate, storico, integrità, archivio). Pubblicato con backup; schema 81; integrità invariata.
- Prossimo passo: 3D RdA e documenti prestazione (Strade), poi la fase 4 (registro ore unico e costi orari).

## v127 — 02/12/2026 — fase 3B: richieste extra e rapportini nel motore documenti (schema 80)

- **Richieste extra** e **rapportini** hanno ora la testata nel motore documenti (tipi «RIC Richiesta extra» e «RAP Rapportino»), con i dati propri nelle loro tabelle; stessi id, quindi ore collegate, rendicontazione, allegati e segnalazioni restano collegati. Le schermate sono le stesse.
- I rapportini, che non avevano un numero, ora hanno anno e numero (dalla data di creazione) e l'azienda del loro cantiere.
- Funzionano anche le richieste create da preventivo accettato, da segnalazione a carico del cliente e dalla posta in arrivo.
- Corretto un errore nascosto dalla v121: il controllo prima di eliminare un'azienda cercava ancora la vecchia tabella dei cantieri Strade.
- Provato in locale e sulla copia di produzione: nuova/modifica/eliminazione di richiesta, rapportino manuale, cambi di stato del rapportino, elenchi, rilevazione ore, archivio, azzeramento (conteggi). Pubblicato con backup; schema 80; integrità invariata.
- Prossimi passi: 3C contratti e preventivi, 3D RdA e documenti prestazione.

## v126 — 02/12/2026 — fase 3A: testate dei documenti nel motore documenti, prime le segnalazioni (schema 79)

Scelta di Filippo per la fase 3: **A, testate unificate** (le schermate restano le stesse).
- La tabella delle testate del motore documenti (`md_teste`) è ora la testata di tutti i documenti: tipo, anno, numero, data, stato, cliente/fornitore, cantiere, azienda, **divisione**, **oggetto**, note, chi ha creato/modificato. Ogni genere di documento ha il suo tipo (es. «SEG Segnalazione»), creato in automatico per azienda; il motore documenti (elenchi, configurazione, riepilogo del cantiere, azzeramento) continua a mostrare solo i suoi documenti di magazzino, acquisti e vendite.
- **Segnalazioni** portate sulla nuova struttura: la testata nel motore, i dati propri (canale, priorità, responsabile, causa, azione…) nella tabella delle segnalazioni, stessi numeri e stessi id; funziona anche la creazione dalla posta in arrivo.
- Provato in locale e sulla copia dei dati di produzione: nuova, modifica (con controllo delle modifiche concorrenti), cambio di stato, richiesta extra collegata, eliminazione; schermate di Facility e del motore documenti Strade. Pubblicato con backup; schema 79; integrità invariata.
- Prossimi passi: 3B richieste extra e rapportini, 3C contratti e preventivi, 3D RdA e documenti prestazione.

## v125 — 02/12/2026 — fase 2C: collegamenti dei file agli oggetti (schema 78) — fase 2 completa

- La tabella dei collegamenti `documenti_link` si chiama ora `allegati_link` (collega un file a uno o più oggetti: cliente, cantiere, dipendente, contratto…), per non confonderla con la nuova tabella `documenti`; il collegamento si elimina insieme al file e l'elenco degli oggetti collegabili non è più fisso.
- Struttura finale della gestione documentale: **file** in `allegati` (azienda, divisione, categoria, oggetto proprietario, descrizione/data/scadenza) + **collegamenti** in `allegati_link`; **documenti con dati propri** in `documenti` + `documenti_personale` / `documenti_clienti`.
- Provato in locale e sulla copia di produzione (archivio in entrambe le divisioni, salvataggio di metadati e collegamenti). Pubblicato con backup; schema 78; integrità invariata.
- Prossima: **fase 3**, tutti i documenti (contratti, preventivi, richieste extra, rapportini, RdA, prestazioni, segnalazioni) nel motore documenti.
- **Domanda aperta a Filippo** sulla fase 3 (come portare contratti, preventivi, richieste extra, rapportini, RdA, prestazioni e segnalazioni nel motore documenti):
  - A (consigliata): stesso metodo delle fasi 1-2. Ogni documento ha la sua testata nel motore documenti (tipo, numero, data, stato, cliente/fornitore, cantiere, azienda e divisione) e i dati propri in tabelle di estensione; le schermate restano quelle di oggi. Rischio basso.
  - B: tutto riscritto sul motore documenti, con un'unica schermata per tutti i tipi; le schermate attuali vengono sostituite. Lavoro lungo e rischio alto.
  - C: prima la fase 4 (registro ore unico e costi orari), poi la fase 3.

## v124 — 02/12/2026 — fase 2B: documento unico con i dati propri (schema 77)

- Nuova tabella unica **`documenti`**: ogni documento ha azienda, divisione, genere (personale, cliente, archivio), categoria, descrizione, data, scadenza, stato, numero e note. I file (`allegati`) appartengono al documento.
- **Dati propri** in tabelle di estensione: `documenti_personale` (i 10.155 documenti del personale, con gli stessi numeri: rinnovi, lettere di assunzione ed eventi restano collegati) e `documenti_clienti` (inizio, fine, rinnovo, ISTAT).
- Il programma funziona come prima (stesse schermate); sotto legge e scrive la nuova struttura: scheda dipendente, visite mediche con ordine di servizio, selezione e lettere, eventi formativi, importazione del personale, documenti dei clienti.
- Provato in locale e sulla copia dei dati di produzione (conteggi uguali, nessun collegamento perso); prove in entrambe le divisioni (nuovo, modifica con rinnovo, eliminazione, elenchi e schermate). Pubblicato con backup; in produzione 10.155 documenti = 10.155 dati del personale; integrità invariata.
- Prossimo passo (2C): i file dell'archivio documentale diventano documenti con i loro file e i collegamenti agli oggetti (cliente, cantiere, dipendente…) passano al documento.

## v123 — 02/12/2026 — fase 2A: archivio unico dei file (schema 76)

Iniziata la fase 2 (gestione documentale unica). Piano, scritto in RIORGANIZZAZIONE_DB.md:
- **2A (fatta)**: `allegati` è l'archivio unico dei file. Ogni file ha ora sempre l'azienda e la divisione (prese dall'oggetto a cui appartiene; vuota per i file comuni a tutte le divisioni, come schede di articoli, fornitori e mezzi) e una sola categoria (il vecchio «tipo di allegato» delle richieste extra e dei rapportini è confluito nella categoria). Vincoli del database verso aziende, divisioni e categorie. L'archivio documentale ora legge solo i file dell'azienda e della divisione su cui si lavora.
- **2B (prossima)**: il «documento unico» (`documenti`: azienda, divisione, categoria, descrizione, data, scadenza, stato…) a cui appartengono uno o più file e che si collega a uno o più oggetti (cliente, cantiere, dipendente, contratto…); i dati propri in tabelle di estensione: documenti del personale (gli oltre 10.000 di `str_dip_doc`) e documenti dei clienti.
- **2C**: programma sulla nuova struttura, prove, pubblicazione.

Provato in locale e sulla copia dei dati di produzione (tutti i file hanno azienda e divisione, nessun file senza oggetto), caricamenti e archivio in entrambe le divisioni. Pubblicato con backup prima; schema 76 verificato, integrità invariata (3 segnalazioni sui dati: clienti con P.IVA/CF doppi, CF del dipendente #234).

## v122 — 02/12/2026 — fase 1E: eliminate le tabelle della vecchia struttura (schema 75)

Eliminate ruoli, permessi, utenti_programmi, tipi_allegato, attivita_extra e le tabelle vecchie di BT e richieste al magazzino (str_bt, str_rmag con le righe): erano vuote o già sostituite (restano nei backup). Tolto anche il codice che le usava (vecchie funzioni dei BT, permessi globali, finestra nascosta dei tipi di allegato). Con questo la **fase 1 (anagrafiche) è completa**.

## v121 — 02/12/2026 — fase 1D: anagrafica unica dei cantieri (schema 74)

- **Cantieri unificati**: una sola tabella `cantieri` per tutte le divisioni, distinta per azienda e divisione, con le tabelle `cantieri_facility` e `cantieri_strade` per i campi propri di ciascuna. I 33 cantieri Facility hanno nuovi id e codice = codice Project oppure «FM-numero». Tutti i collegamenti (rilevazione, budget, canoni, rate, analitica, rapportini, paghe, storico) sono stati rinumerati: nessun dato orfano.
- Provato in entrambe le divisioni (tutte le schermate, salvataggio/nuovo/elimina cantiere, cantieri generali Project, copia in altra azienda): nessun errore.
- Corretto un errore della v120: la copia di un dipendente in un'altra azienda dava errore.
- Sicurezza: l'importazione Facility ora può eliminare solo cantieri Facility, mai quelli Strade.
