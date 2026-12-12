# Modulo officine: proposta definitiva

Dec 12, 2026 · @filippo

## Decisioni prese

Questa è la versione che recepisce le note sulla prima proposta (scheda accanto). Nulla si sviluppa finché non chiudiamo le domande in fondo.

| Punto | Decisione |
| --- | --- |
| Divisione | Officina dentro IGSA srl, due sedi con ordini di lavoro separati e anagrafiche comuni |
| Documento | Accettazione e programmazione in un solo ordine di lavoro |
| Prestazioni | Testata comune; meteo e campi stradali spostati subito in una tabella collegata |
| Mezzi di IGSA FM | Sì: proprietario sul mezzo, fattura dalla prestazione con il motore dei documenti e le evasioni |
| Costi generali | Su un centro dell'officina, poi addebitati ai mezzi |
| Ore dei meccanici | In rilevazione ore, come per lo stradale |
| Materiali | Carico di magazzino al ricevimento, poi scarico all'intervento |
| Maurelli | Si prova il collegamento diretto, con le cautele della sezione dedicata |
| Ricambi e modelli compatibili | Sì |
| Piani di manutenzione | Sì, con i km e le ore dal GPS di Record |
| Funzioni in più | Tutte da approfondire: sotto come le realizzo |

## Due sedi separate con anagrafiche comuni

Si usa un meccanismo che c'è già: le **aree** della divisione. Oggi un utente, per ogni divisione, può avere un'area e vedere solo i dati di quell'area; chi non ha area vede tutto.

- La divisione Officina ha due aree: **Ravenna** e **Alfonsine**.
- Ogni ordine di lavoro, intervento, programmazione e magazzino ha l'area obbligatoria.
- Il capo officina e i meccanici di Alfonsine hanno l'area Alfonsine: vedono e lavorano solo gli ordini, il calendario e il magazzino di Alfonsine.
- Chi coordina le due sedi (o la direzione) non ha area: vede tutto, con i riepiloghi uniti.
- **Comuni a entrambe:** mezzi, articoli, fornitori, listini, tempario, piani di manutenzione, liste di controllo, flussi.
- Un ricambio passa da una sede all'altra con il trasferimento tra magazzini, già previsto.

Così non serve una seconda divisione e nessuna anagrafica è doppia.

## Mezzi di IGSA FM: proprietario e fattura

**Sul mezzo due dati diversi, da non confondere:**

- **azienda che lo gestisce** (c'è già): IGSA srl o IGSA FM; è quella che sostiene i costi e ne ha l'analitica;
- **proprietario** (nuovo): un'azienda del gruppo oppure un fornitore (leasing, noleggio). Serve per documenti, garanzia, riconsegne; un vincolo impedisce di indicarne due insieme.

**Chi paga l'officina.** Se il mezzo è gestito da IGSA srl, nessuna fattura: i costi vanno sul centro del mezzo. Se è gestito da IGSA FM, l'officina di IGSA srl gli fattura il lavoro.

**Come nasce la fattura, con le regole che già usiamo:**

1. le righe degli interventi (ore dei meccanici, ricambi, lavori esterni riaddebitati) diventano righe **da evadere** verso il cliente IGSA FM;
2. dal motore dei documenti si genera il documento di addebito, che evade quelle righe (una riga evasa non si addebita due volte; il residuo resta visibile);
3. il documento diventa la fattura e va a Odoo come le altre pro forma;
4. in IGSA FM la fattura passiva arriva dallo SDI e si attribuisce al centro di quel mezzo.

Gli utenti dell'officina vedono i mezzi di IGSA FM in sola lettura, senza accedere ad altri dati di IGSA FM. L'ordine di lavoro mostra in chiaro «da fatturare a IGSA FM».

## Prestazioni: meteo e campi stradali fuori dalla testata

D'accordo a farlo adesso. Le prestazioni in produzione sono quasi tutte importate da Project, quindi i dati si spostano senza toccare il lavoro delle persone.

- **Testata comune:** numero, data, tipo (stradale od officina), descrizione, note, righe di personale, mezzi, materiali, chi e quando ha inserito e modificato.
- **Estensione stradale (nuova tabella):** meteo e gli altri campi propri dello stradale. I dati attuali vengono spostati lì, uno a uno, con un controllo che i conteggi tornino.
- **Estensione officina (nuova tabella):** ordine di lavoro, area, mezzo lavorato, km o ore motore letti, controlli eseguiti.

**Il cantiere, invece, consiglio di lasciarlo nella testata.** Non è un dato «autostradale»: è dove si imputano i costi del lavoro, ed è usato in circa 30 punti del programma (analitica, rilevazione ore, app, importazione da Project). Lo rendo obbligatorio solo per il tipo stradale, con un vincolo nel database: una prestazione stradale senza cantiere o una d'officina con il cantiere vengono rifiutate.

Il lavoro tocca circa 120 punti del codice in 28 file: si fa in un rilascio dedicato, con tutte le prove prima.

## Materiali e ore

**Sì, il ricevimento fa il carico di magazzino**: è l'unico modo per avere giacenze e costo medio giusti.

1. La merce arriva e si carica nel magazzino della sede, come ogni altro ricevimento.
2. Nello stesso momento la quantità si **impegna** sull'ordine di lavoro: resta in magazzino, ma non è disponibile per altri lavori.
3. Il meccanico trova i materiali già nell'intervento; alla registrazione si **scaricano** e il costo va sul mezzo (e, se è di IGSA FM, tra le righe da fatturare).
4. Se il meccanico ne usa meno, il resto torna disponibile; se ne usa di più, lo scarico parte dalla giacenza libera.

**Ore dei meccanici:** le ore degli interventi entrano in rilevazione ore, come per lo stradale, così presenze, paghe e costo del lavoro restano un unico dato.

## Officina esterna: il flusso

&#91;embedded content: officina esterna · 10 passi, 4 ruoli\]

Il tuo flusso funziona, con una correzione: **due autorizzazioni dei titolari sono una di troppo**. La prima («mandiamo fuori?») arriverebbe senza un prezzo da valutare; la decisione utile è quella sul preventivo, quando c'è l'importo confrontato con il tempario. Il capo officina scrive il motivo per cui manda fuori (garanzia, attrezzatura, competenze, carico di lavoro) e i titolari lo leggono al momento di autorizzare.

I passi, sui documenti che già usiamo:

1. **Decide: fuori** — nell'ordine di lavoro, esecuzione esterna con il motivo. Se il mezzo è in garanzia si salta al punto 7: niente preventivo, l'officina è quella autorizzata indicata sul mezzo.
2. **Chiede preventivi** — richiesta di preventivo ai fornitori dal ciclo passivo, collegata all'ordine di lavoro (anche a più officine).
3. **Manda preventivo** — ore e ricambi, caricati dall'ufficio acquisti (o letti dal PDF).
4. **Confronta tempario** — il gestionale mette accanto alle ore del preventivo le ore standard e i prezzi dei ricambi dai listini ricostruiti, e segnala gli scostamenti.
5. **Autorizzano** — flusso autorizzativo per soglia d'importo, come per gli altri ordini.
6. **Conferma l'ordine** — l'ordine al fornitore sostituisce la conferma a voce.
7. **Consegna il mezzo** — data, km o ore, chi lo porta; il mezzo risulta «fuori» e conta come fermo.
8. **Lavora, riconsegna** — l'officina esterna restituisce il mezzo.
9. **Collauda al rientro** — km o ore, esito della verifica, foto.
10. **Abbina la fattura** — la fattura dallo SDI si abbina all'ordine; differenze rispetto al preventivo in evidenza; costo sul mezzo (e riaddebito a IGSA FM se il mezzo è loro).

Da verificare prima di sviluppare: che nel ciclo passivo ci sia già la richiesta di preventivo al fornitore come documento; se non c'è, si aggiunge quel tipo, non un modulo nuovo.

## Tempario

Un tempario pubblico e gratuito per i vostri mezzi non esiste. Le fonti sono tre, e la proposta è partire dalla terza:

1. **Banche dati commerciali** con i tempi di lavorazione per modello, a pagamento e con licenza (per esempio i preventivatori come [InfocarRepair di Quattroruote Pro](https://www.quattroruotepro.it/wp-content/uploads/2024/01/Manuale_InfocarRepair_preventivatore_carrozzeria.pdf), pensati soprattutto per le auto). Per mezzi pesanti e macchine operatrici la copertura va verificata con chi le vende.
2. **Tempari dei costruttori**, usati dalle loro officine autorizzate: di solito non sono disponibili a chi non fa parte della rete.
3. **Tempario interno ricostruito**, come i listini ricostruiti dei prezzi: per ogni lavorazione e modello di mezzo, le ore realmente impiegate dai vostri meccanici e quelle dei preventivi esterni già accettati. Si forma da solo con il lavoro, e si può correggere a mano.

**Come entra nel preventivo:** per ogni lavorazione del preventivo esterno il gestionale mostra accanto le ore standard (media, minimo e massimo delle volte precedenti, e il valore della banca dati se ci sarà) e i prezzi dei ricambi dai listini ricostruiti. Gli scostamenti oltre una soglia sono evidenziati e finiscono davanti ai titolari al momento dell'autorizzazione.

Per questo le lavorazioni vanno codificate (un elenco di lavorazioni standard per tipo di mezzo): senza un codice comune non si possono confrontare due interventi.

## Maurelli

Si prova il collegamento diretto, in tre passi e con regole fisse.

### 1. Verifica, prima di scrivere codice

- Tu entri nel portale Maurelli dal browser di Claude con le tue credenziali (la password la scrivi tu, mai io).
- Io guardo, solo in lettura, come il portale carica articoli e prezzi: i portali di questo tipo di solito leggono i dati da un servizio interno, che è molto più stabile della pagina.
- Si verifica se ci sono ostacoli che fermano tutto: verifica «non sono un robot», codice via SMS, condizioni d'uso che vietano l'accesso automatico. In quel caso ci fermiamo e si chiede a Maurelli il listino in file.
- Consiglio comunque di avvisare il commerciale Maurelli: un accesso ripetuto dal vostro server potrebbe essere bloccato come sospetto.

### 2. Il collegamento

- Utente e password Maurelli nelle impostazioni, **cifrati**, come le altre chiavi; mai mostrati.
- **Solo lettura:** ricerca articoli, prezzo netto vostro, disponibilità. Il gestionale non invia mai ordini a Maurelli.
- Poche chiamate (un limite al minuto) e risultati tenuti per 24 ore, per non appesantire il portale.
- Ogni chiamata registrata. Se il portale cambia e il collegamento si rompe, compare un messaggio chiaro e si continua a mano.

### 3. L'interfaccia nella richiesta d'acquisto e nel preventivo

- Nella riga della richiesta d'acquisto, **«Cerca su Maurelli»**: per descrizione o codice, con prezzo, disponibilità e codice Maurelli.
- Scelto l'articolo, la riga prende fornitore Maurelli, codice e prezzo. Se il codice Maurelli è già abbinato a un articolo del gestionale, l'articolo si riempie da solo; altrimenti la riga è «da abbinare» e l'ufficio acquisti la abbina o crea l'articolo dalla riga Maurelli.
- **Listini ricostruiti:** ogni prezzo letto entra nello storico prezzi con fonte «Maurelli» e data. Così vale anche per Maurelli l'avviso già attivo «un altro fornitore vende a meno», e nel preventivo dell'officina esterna i ricambi si confrontano con il prezzo Maurelli e con l'ultimo prezzo pagato.

### Esito della verifica del 12/12

- Il portale è un **portale vendite standard collegato al gestionale SAP di Maurelli**. Legge i dati da un **servizio interno con indirizzi stabili** (ricerca e disponibilità degli articoli, condizioni del cliente, ordini, fatture, consegne): è la condizione migliore per un collegamento affidabile.
- L'accesso è con utente e password, senza verifiche «non sono un robot» né codici via SMS.
- Il portale offre già **«Download Listino»** e **«Inserisci ordine da file»**.
- La ricerca per descrizione è lenta: nella prova non ha risposto in oltre 10 secondi. La ricerca per codice è quella da usare dal vivo.
- L'utente usato è personale di un dipendente: per il collegamento dal server serve un **utente dedicato** chiesto a Maurelli.

**Proposta che ne deriva:** listino scaricato con regolarità come base (tutto il catalogo con i vostri prezzi, ricerca veloce dentro il gestionale) e chiamata dal vivo solo per disponibilità e prezzo aggiornato dei codici scelti.

### Il listino Maurelli

- Si scarica **per marca** (circa 40 marche: Aaister, DAF, Haldex, Knorr-Bremse, Koegel, Wabco, Mann-Filter, Mercedes, Volvo, Aspock e altre), come file CSV dal servizio interno del portale: lo stesso indirizzo può essere chiamato dal gestionale, senza passare dalla pagina.
- Colonne: codice materiale (prefisso della marca + codice del costruttore, per esempio MANC28065), descrizione, unità di misura (spesso vuota), **prezzo di listino base**, famiglia sconto, categoria sconto, gerarchia prodotto, inizio e fine validità.
- Formato: separatore virgola, decimali con il punto, date gg/mm/aa, caratteri accentati in codifica Windows: il caricamento li converte.
- Molte righe hanno prezzo 0,00 (articolo senza prezzo di listino): restano nel catalogo ma senza prezzo, e per quelle vale solo la richiesta dal vivo.
- Il prezzo è **di listino**, non il vostro netto: il netto si ottiene applicando lo sconto della **famiglia sconto** preso dalle condizioni del cliente, che il portale espone a parte. Il collegamento le legge e calcola il netto; il gestionale mostra listino, sconto e netto.

### Parametrizzato per altri fornitori

- Una sola funzione **«portali dei fornitori»**: per ogni fornitore l'indirizzo, il tipo di portale, le credenziali cifrate, che cosa si legge (listino, prezzo, disponibilità), i limiti di chiamate e come si abbinano i campi (codice, descrizione, prezzo, unità, disponibilità).
- Maurelli è il primo fornitore configurato.
- Un sito diverso si aggiunge con una nuova configurazione. Se il suo portale è di un tipo nuovo serve un piccolo adattatore per quel tipo, non un modulo nuovo; lo stesso tipo di portale vendite usato da altri fornitori si riusa così com'è.
- Un fornitore che manda solo un listino in file entra dalla stessa funzione, con il tipo «listino in file».

## Funzioni in più: come le realizzo

### Tagliandi che si programmano da soli (con Record)

- Il collegamento con il GPS di Record scarica già i viaggi dei mezzi con i km. Dagli stessi dati si ricavano le **ore di utilizzo** (accensione e spegnimento).
- I km e le ore del GPS si sommano all'ultima lettura vera del contachilometri o del contaore (accettazione, intervento): ogni lettura vera riallinea il conteggio, così l'errore del GPS non si accumula.
- Dal consumo medio degli ultimi mesi il gestionale stima la **data** in cui il mezzo raggiungerà la soglia del piano (per esempio tagliando ogni 30.000 km o 500 ore) e la mette nel calendario dell'officina, con un preavviso. perfetto mettere data stimata in calendario mezzi + far vedere su programmazione dei capi cantiere magari con la stessa modalità con cui fai vedere le limitazioni degli operai
- I mezzi senza GPS usano solo le letture e la scadenza a mesi.

### Fermo macchina

- Nessun dato nuovo da inserire: il fermo inizia quando l'anomalia o l'accettazione segnano «mezzo fermo» e finisce alla consegna; il tempo in officina esterna conta come fermo.
- Il motivo viene dalla causa dell'intervento (guasto, incidente, tagliando, revisione, attesa ricambi).
- Il cantiere colpito è quello a cui il mezzo era assegnato nella programmazione delle squadre in quei giorni.
- Il costo del fermo è il costo giornaliero del mezzo (dall'analitica) o il noleggio sostitutivo, se c'è stato.

### Pneumatici

Due livelli possibili; propongo il secondo per i mezzi pesanti e il primo per le auto.

1. **Per posizione:** per ogni mezzo e posizione (asse, lato, gemellato) la misura, la data e i km di montaggio, la profondità del battistrada misurata.
2. **Per singolo pneumatico:** ogni pneumatico ha un'identità (marca, misura, DOT o matricola) e una storia: montato su quale mezzo e posizione, smontato, ruotato, ricostruito, in deposito, smaltito. Così si sa quanti km ha fatto ciascuno e quale marca dura di più.

In entrambi: misure del battistrada dall'app durante i controlli, avviso sotto la soglia minima, cambio stagionale programmato, gomme in deposito come magazzino della sede.

### Lubrificanti e liquidi

- Sono articoli di magazzino in litri: si scaricano negli interventi come gli altri ricambi, quindi il consumo per mezzo si ottiene senza registrazioni in più.
- Per i rifiuti: olio esausto, filtri, batterie e liquidi prodotti dall'officina, per periodo e sede, come supporto al registro di carico e scarico e alla dichiarazione annuale (il registro ufficiale resta dove lo tenete oggi).

### Rese al fornitore e carcasse

- Nell'intervento, il ricambio sostituito si può segnare come **in garanzia** o **da rendere** (carcassa con cauzione: batterie, pinze, compressori).
- Questo crea una riga di reso verso il fornitore, collegata all'acquisto originale: l'ufficio acquisti la spedisce con un documento di reso e attende la nota di credito.
- Un elenco mostra i resi aperti, da quanto tempo e per quale importo.

### Indicatori

- **Costo per km o per ora** di ogni mezzo: costi dell'analitica diviso km od ore del periodo.
- **Interventi ripetuti**: stessa lavorazione sullo stesso mezzo entro un tempo o un numero di km (indica un guasto non risolto o un fornitore da rivedere).
- **Mezzi da sostituire**: costo di manutenzione degli ultimi 12 mesi confrontato con il valore residuo o con il costo di un mezzo nuovo.
- **Officina**: ore lavorate rispetto alle ore standard, tempo medio di fermo, lavori in attesa di ricambi.

### Firme e foto dall'app

- All'accettazione e alla consegna: foto del mezzo, km o ore fotografati dal cruscotto, **firma sul telefono** di chi porta e di chi ritira il mezzo, con data, ora e utente.
- Negli interventi: foto prima e dopo, allegate all'ordine di lavoro e riportate nel libretto del mezzo.
- La firma resta un'immagine legata al documento e non si modifica: vale come prova interna, non come firma digitale con valore legale.

## Campi di inserimento: la frase spiegata

La frase «aggiungerli alle anagrafiche che non li hanno, con data vuota per il passato» vuol dire questo.

- Alcune anagrafiche, per esempio i mezzi, oggi ricordano solo **l'ultima modifica** (chi e quando), non **chi le ha create e quando**.
- Si aggiungono i campi «inserito il» e «inserito da».
- Per i record nuovi si riempiono da soli.
- Per quelli che esistono già non sappiamo chi li ha creati: restano vuoti, invece di scrivere una data o un nome inventati. Dove lo storico delle modifiche o il registro lo dicono, si riprendono da lì. ok

## Domande ancora aperte

1. **Addebiti a IGSA FM:** ore dei meccanici a costo o a una tariffa oraria interna? Ricambi a costo o con un ricarico? Una fattura per ordine di lavoro o una al mese con tutti gli ordini? tutto parametrizzato, una fattura al mese
2. **Officina esterna:** va bene una sola autorizzazione dei titolari, sul preventivo, con una soglia sotto la quale basta il capo officina? una sola autorizzazione ma senza limiti di soglia
3. **Pneumatici:** singolo pneumatico per i mezzi pesanti e per posizione per le auto, o un solo livello per tutti? singolo pneumatico
4. **Prestazioni:** va bene spostare meteo e campi stradali nella tabella collegata ma lasciare il cantiere nella testata, obbligatorio solo per lo stradale? ok
5. **Maurelli:** quando fissiamo la verifica nel portale, con te collegato? anche subito
6. **Lavorazioni standard:** chi prepara il primo elenco delle lavorazioni per tipo di mezzo (serve al tempario)? Posso proporne uno da correggere. proponi uno da correggere

**Risposte del 12/12:**

| Domanda | Decisione |
| --- | --- |
| Addebiti a IGSA FM | Tutto parametrizzato (ore a costo o a tariffa, ricarico sui ricambi); una fattura al mese |
| Officina esterna | Una sola autorizzazione dei titolari, sul preventivo, sempre (nessuna soglia) |
| Pneumatici | Singolo pneumatico per tutti i mezzi |
| Prestazioni | Meteo e campi stradali nella tabella collegata; cantiere nella testata, obbligatorio solo per lo stradale |
| Maurelli | Verifica nel portale subito |
| Lavorazioni standard | Claude propone un primo elenco da correggere |
| Tagliandi (nota aggiunta) | Data stimata nel calendario dei mezzi e nella programmazione dei capi cantiere, mostrata come le limitazioni degli operai |

## Posizione del mezzo in manutenzione (da discutere)

**Dove sono le officine.** Ogni officina, interna (Ravenna, Alfonsine) o esterna, ha una sola posizione: latitudine, longitudine e un raggio di tolleranza (proposta 300 m). Le officine esterne sono sedi del fornitore, perché lo stesso fornitore può avere più sedi. I magazzini dell'officina non ripetono le coordinate: le prendono dall'officina. Le coordinate si scrivono a mano o si incollano da Google Maps, senza chiamate a servizi esterni.

**La fase viene dai documenti, non da un campo da aggiornare.** Fasi in ordine: segnalazione, programmazione, accettazione (interna) oppure consegna all'officina esterna, lavorazione, pronto, ritiro, chiusura. La vista calcola la fase dall'ultimo documento dell'ordine di lavoro, così non può mai essere in disaccordo con i documenti.

**Documento di consegna e di ritiro (anche da app, per l'autista).** Data e ora, autista, officina e sede, km e ore lette da Record al momento della firma (correggibili con foto del quadro), livello carburante, foto guidate (quattro lati, quadro, eventuali danni), dotazioni a bordo (estintore, cassetta, triangolo, chiavi), note, firma di chi riceve o consegna, posizione del telefono e posizione del mezzo da Record al momento della firma. Queste due posizioni si salvano nel documento: sono la prova di quel momento, non un doppione.

**Vista mezzi in manutenzione.** Una riga per mezzo con ordine di lavoro aperto: officina, fase e da quando, ultima posizione Record e sua età, distanza dall'officina dichiarata, esito. Esiti: coerente (entro il raggio), lontano (con i km), in trasferimento (fase consegna o ritiro e mezzo in movimento), non verificabile (mezzo senza localizzatore, come i rimorchi, o posizione più vecchia di un giorno). Filtri per officina e divisione, mappa.

**Controlli automatici proposti.**

- Mezzo dichiarato in officina che si muove oltre una soglia di km (prova su strada ammessa sotto la soglia).
- Mezzo fermo dentro il raggio di un'officina per più di N ore senza ordine di lavoro aperto: proposta di accettazione o di consegna.
- Mezzo entrato nel raggio dell'officina esterna: l'app propone all'autista di compilare la consegna.
- Km percorsi tra consegna e ritiro, giorni di permanenza per officina esterna (indicatore).
- Mezzo con fase «ritirato» che risulta ancora presso l'officina.

I controlli sono avvisi per il capo officina: non cambiano mai la fase da soli.

ok ulteriore aspetto: all'accettazione del mezzo in interna o alla conferma dell'ordine all'officina esterna bisogna dichiarare una data prevista di ritiro. la settimana prima deve essere fatto alert o presente una vista che riepiloga i mezzi che dovrebbero essere pronti a breve da ritirare. prevedere alert per mezzi che hanno superato la data di consegna prevista e per i mezzi che hanno preventivi fermi (con esclation acquisti, capo officina e direzione). sempre a rendere tutto parametrizzabile (vale anche per tutto quanto progettato fino ad ora per le officine (quindi rivedi tutto il resto e dimmi se è tutto parametrizzato o ci sono cose "incastonate" nel codice). ultimo aspetto questi documenti e tutti i precedenti con le loro versioni li hai messi su hithub? se non l'hai fatto fallo

## Data prevista di ritiro, avvisi e solleciti (da discutere)

**Data prevista di ritiro.** Obbligatoria all'accettazione in officina interna e alla conferma dell'ordine all'officina esterna. Si può spostare solo scrivendo il motivo: ogni spostamento resta nello storico (data precedente, nuova data, chi, perché). La data valida è l'ultima dello storico, quindi non c'è un secondo campo da tenere allineato. L'indicatore «volte in cui è stata spostata» dice quali officine sbagliano le previsioni.

**Vista «mezzi in uscita».** I mezzi con data prevista entro N giorni (proposta 7), per sede e officina, con la fase e l'esito della posizione. La stessa data compare nella programmazione dei capi cantiere come «mezzo disponibile dal», con la stessa modalità dei tagliandi.

**Avvisi sulla data.**

- N giorni prima: avviso al capo officina (e, per l'esterna, all'ufficio acquisti che organizza il ritiro).
- Data superata senza ritiro: avviso al capo officina il giorno dopo, poi alla direzione dopo altri N giorni.

**Preventivi fermi, con sollecito a livelli.** Ogni passo dell'officina esterna ha un tempo massimo; superato quello, parte il sollecito a chi deve agire, poi sale di livello.

| Passo fermo | Livello 1 | Livello 2 | Livello 3 |
| --- | --- | --- | --- |
| Richiesta inviata, preventivo non arrivato | Ufficio acquisti | Capo officina | Direzione |
| Preventivo arrivato, non confrontato o non mandato in autorizzazione | Capo officina | Ufficio acquisti | Direzione |
| In autorizzazione, nessuna decisione | Titolari | Direzione | — |
| Autorizzato, ordine non confermato | Ufficio acquisti | Capo officina | Direzione |

Giorni di ogni livello, destinatari (per ruolo, non per nome) e canale (avviso nel gestionale, email) sono parametri. Si usano i flussi e i promemoria che già esistono: si aggiungono ai passi del flusso il tempo massimo e i livelli di sollecito, così valgono anche per gli altri flussi autorizzativi.

## Che cosa è parametro e che cosa resta nel codice

Ho riletto tutta la proposta. Ogni numero, elenco o scelta che può cambiare diventa un parametro, con un valore generale e, dove ha senso, un valore diverso per sede (Ravenna, Alfonsine).

| Argomento | Parametri |
| --- | --- |
| Sedi e officine | Sedi dell'officina, posizione e raggio di ogni officina interna ed esterna, magazzini di ogni sede |
| Posizione del mezzo | Raggio di tolleranza, km ammessi per la prova su strada, ore di sosta in officina senza ordine, età massima della posizione GPS |
| Date e avvisi | Giorni di preavviso del ritiro, giorni di ritardo prima della direzione, tempi massimi e livelli di sollecito di ogni passo, destinatari per ruolo, canale |
| Officina esterna | Motivi per mandare fuori, passi e autorizzazione (flusso), soglia di scostamento dal tempario |
| Addebiti a IGSA FM | Ore a costo o a tariffa oraria, tariffa, ricarico sui ricambi, periodicità della fattura (mensile), cliente e tipo di documento |
| Lavorazioni e tempario | Elenco lavorazioni, gruppi, tipi di mezzo, ore standard a mano, numero minimo di interventi per una media affidabile |
| Piani di manutenzione | Soglie di km, ore e mesi per piano e tipo di mezzo, preavviso, mesi su cui calcolare il consumo medio |
| Documenti dall'app | Foto richieste, dotazioni a bordo, liste di controllo, chi firma |
| Cause e fermo | Cause dell'intervento, quali contano come fermo, costo giornaliero di riserva |
| Pneumatici | Profondità minima del battistrada, periodi del cambio stagionale |
| Rese e rifiuti | Categorie di ricambi da rendere, codici dei rifiuti |
| Indicatori | Finestra degli interventi ripetuti (giorni e km), soglia per i mezzi da sostituire |
| Portali dei fornitori | Indirizzo, tipo di portale, credenziali cifrate, cosa si legge, limiti di chiamata, durata della cache, abbinamento delle colonne, sconti |

**Resta nel codice, di proposito:**

- le regole di integrità del database (un solo proprietario, cantiere obbligatorio solo per lo stradale, nulla di collegato si cancella): se fossero parametri si potrebbero spegnere; come sai questo è un dogma assoluto l'integrità del dato. quando saremo andati in produzione bisogna prevedere un regola che nemmeno tu possa bypassare ma ne parlemo più avanti.
- il significato delle fasi, cioè quale documento porta a quale fase; i nomi, l'ordine e quali passi sono obbligatori sono invece nei flussi;
- i calcoli (distanza tra due punti, costo medio, media del tempario);
- l'adattatore per ogni tipo di portale: un sito di tipo nuovo richiede un piccolo adattatore, come già detto;
- la regola di sicurezza «il gestionale non invia mai ordini ai portali dei fornitori»: non diventa un interruttore.

I valori di partenza scritti in questa proposta (300 m, 7 giorni, 20 km e così via) sono solo il primo valore dei parametri.

**Risposte del 12/12 (posizione e scadenze):** raggio 300 m; prova su strada ammessa fino a **5 km**; nel documento di consegna firma **l'autista che consegna**; mezzi senza GPS «non verificabili»; tabella dei solleciti approvata. Via libera alla Fase 1.

## Fase 1 rilasciata (v350, 12/12)

**Decisioni prese prima di sviluppare:**

- **Sedi:** l'officina resta nella divisione Strade e usa le aree che c'erano già, OFFICINA RAVENNA e OFFICINA ALFONSINE (13 meccanici e 22 mezzi le avevano già). Nessuna nuova divisione.
- **Proprietario:** sta sul titolo di possesso di Project. Solo per leasing e noleggio si indica sul singolo mezzo.
- **Tipi di mezzo delle lavorazioni:** le categorie di Project.
- **Magazzini:** due magazzini nuovi, Officina Ravenna e Officina Alfonsine, ognuno con la sua area.

**Che cosa c'è nel gestionale:**

- pagina Officina con le sedi interne ed esterne;
- posizione e raggio di ogni sede, scritti una sola volta (per le interne, sul magazzino);
- proprietario sui titoli di possesso;
- sezione Officina nella scheda del mezzo: proprietario, garanzia e letture di km e ore che non si cancellano;
- ruoli Capo officina e Meccanico;
- controlli di integrità dell'officina.

Da completare: le coordinate delle due officine interne. → vai avanti faccio dopo

**Già nel gestionale, da sistemare dopo, con il tuo OK:** il titolo di possesso è scritto in tre posti. C'è quello strutturato di Project, il testo libero «Proprietà» nella scheda del mezzo (419 mezzi) e il testo del registro gasolio per le accise. La proposta è tenere solo il primo e mostrare gli altri come note (gli altri devono essere collegati a quello, referenziati su quello non come note). confermo per il primo campo

## Titolo di possesso in un solo posto (v351, 12/12)

Le tue scelte: REN noleggi come campo sì/no, revisione sospesa con il motivo, manutenzioni a carico di IGSA sul titolo.

- **Titolo di possesso:** è solo quello di Project. Il testo libero «Proprietà» e il titolo scritto nel registro gasolio sono tolti. I testi di prima sono salvati a parte, quindi nulla è perso.
- **Dati ricavati dal testo:**
  - REN noleggi: 16 mezzi;
  - revisione sospesa: 17 mezzi;
  - manutenzioni a carico di IGSA: titoli P-06 e P-07;
  - altre informazioni: 2 mezzi, finite nelle note.
- **Da correggere in Project:** 4 mezzi hanno un titolo diverso da quello che diceva il testo (453 DY 580 BN, 546 XA 896 ZD, 823 AEP486, 822 AGD481). Restano nei controlli di integrità finché non si correggono.
- **Garanzia:** la data «fino al» è la scadenza del documento Garanzia del mezzo, non un secondo campo.

## Dopo il rilascio delle officine: revisione di tutto il programma

Alla fine delle fasi dell'officina si rivede tutto il programma, tabella per tabella. Si cercano:

- campi obsoleti;
- dati ripetuti in più posti;
- riferimenti senza vincolo o incongruenti.

Per ogni caso si propone la correzione; le anagrafiche si toccano solo con il tuo OK. L'integrità del dato viene prima di tutto.

Già annotato per la revisione: le scadenze della scheda del mezzo (bollo, revisione, assicurazione, tachigrafo, leasing) sono copiate dai documenti e si aggiornano solo in avanti. Se un documento si corregge all'indietro, la scheda resta sbagliata.

## Fase 2: progetto tecnico (da confermare)

**Che cosa ho trovato nel codice.** Le prestazioni sono già documenti del motore dei documenti. La testata è comune a tutti i documenti (data, stato, area, cantiere, numero). Meteo, chilometriche e SIV stanno già in una tabella collegata solo allo stradale. Lo spostamento del meteo fuori dalla testata quindi non serve: è già così.

Il punto vero è un altro: le righe della prestazione (persone, mezzi, materiali) sono agganciate alla parte stradale, non alla testata. È da queste righe che nascono le ore in rilevazione e i costi.

**Ordine di lavoro d'officina:**

- è un nuovo tipo di documento del motore, numerato per anno, con l'area (la sede) nella testata;
- la parte d'officina contiene: mezzo, officina (interna o esterna), causa (guasto, incidente, tagliando, revisione…, elenco a parametro), mezzo fermo sì/no, motivo se va all'esterno;
- la data prevista di ritiro ha lo storico degli spostamenti;
- la lettura dei km e delle ore all'accettazione va nelle letture, collegata al documento;
- le anomalie dei mezzi si collegano all'ordine («Apri ordine di lavoro» dall'anomalia).

**Interventi:**

- è una prestazione di tipo officina, legata all'ordine di lavoro;
- contiene le lavorazioni codificate, le ore dei meccanici, i ricambi dal magazzino della sede, le foto e la lettura dei km.

**Ore dei meccanici:** la rilevazione ore vuole sempre un cantiere. Ogni sede ha quindi il suo cantiere «Officina Ravenna» e «Officina Alfonsine», dove i meccanici timbrano e lavorano. Il costo delle ore e dei ricambi di ogni intervento va sul mezzo, i costi generali sul centro dell'officina.

**App del meccanico:**

- vede gli ordini aperti della sua sede;
- registra l'intervento: lavorazioni, ore, ricambi, foto, km e ore motore;
- funziona anche senza rete.

L'officina esterna (preventivi, autorizzazione, consegna e ritiro con foto, controllo della posizione) è la fase 3, insieme agli acquisti.

**Le tue scelte:** righe uniche per tutte le prestazioni, un cantiere per sede collegato ai centri di costo di Project, Romagnano, Busto e Fiesso solo depositi.

**Rilasciato il 12/12:**

- **v352:** la prestazione è comune a stradale e officina. I dati stradali sono in una tabella collegata, mentre le righe restano sulla prestazione. Per chi usa lo stradale non cambia nulla.
- **v353:** ordini di lavoro e interventi. Comprendono la causa, il mezzo fermo, la data di ritiro con lo storico e le anomalie collegate. Le ore dei meccanici vanno in rilevazione sui cantieri OFF-RAVENNA e OFF-ALFONSINE, le lavorazioni sono registrate con le loro ore, i km e le ore del mezzo entrano nelle letture. Cause e lavorazioni si modificano nella pagina Officina.

**Prossimi passi della fase 2:**

- ricambi negli interventi, scaricati dal magazzino della sede con il costo sul mezzo;
- app del meccanico.

**v354 (12/12), le tue scelte:** ricambi montati sul mezzo, nessun magazzino sotto zero (con un parametro), tempario come budget delle ore.

- **Ricambi:** il documento «RO Ricambi montati in officina» nasce dall'intervento. Il ricambio esce dal magazzino della sede e il costo va sul mezzo.
- **Giacenze:** nessuna giacenza va sotto zero, in tutto il programma. Il parametro è acceso; gli articoli che non movimentano il magazzino sono esclusi.
- **Budget delle ore:** nell'ordine si indicano le lavorazioni previste con le ore proposte dal tempario. Oltre il 10% serve il motivo per passare a «pronto».

**Come nello stradale.** Nelle strade le produzioni attese sono quantità (metri, pezzi), fissate per la squadra nella programmazione. Il caposquadra le conferma e nella prestazione registra quanto ha fatto, con il motivo se resta sotto. Nell'officina l'obiettivo sono le ore per lavorazione e il motivo serve se si va sopra.

**Maurelli e tempario nei preventivi:** fanno parte della fase 3, insieme agli acquisti e all'officina esterna. Il tempario c'è già (ore standard e media reale), ed è la base per confrontare i preventivi esterni.

**v355 (12/12): la fase 2 è completa.**

- **Officina nell'app «IGSA lavoro»:** è la stessa app, con un pulsante in più per meccanico e capo officina (app 1.36.0). Il meccanico vede gli ordini della sua sede e registra l'intervento con ore, lavorazioni, ricambi, km e foto, anche senza rete.
- **Tempario:** ha una voce di menu sua, «Officina: tempario».

Prossima è la fase 3: acquisti, officina esterna (preventivi, autorizzazione, consegna e ritiro), collegamento Maurelli, tempario nei preventivi.

**Decisioni del 12/12 sulla fase 3:**

- **Preventivi esterni:** nel ciclo passivo non c'è un documento «richiesta di preventivo», ma la richiesta d'acquisto (RdA) fa già il lavoro: più fornitori, un'offerta per riga, «un altro fornitore vende a meno», autorizzazione, poi ordine al fornitore e fattura. Si usa la **RdA collegata all'ordine di lavoro**, senza documenti nuovi. Le righe sono le lavorazioni standard (in ore) e i ricambi. Si aggiungono solo le ore offerte da ogni officina, per il confronto con il tempario, e il flusso **«Officina esterna»**: un passo dei titolari, senza soglia, modificabile in Flussi autorizzativi.
- **Magazzino:** la verifica resta, **solo per le righe di ricambio**. Le lavorazioni vanno direttamente all'ufficio acquisti.
- **Maurelli:** via libera, **solo lettura**. Si usa l'utente di Michele Marascio, con la password scritta da voi nelle impostazioni (cifrata). Il collegamento resta spento finché la password non c'è.
- **Ordine dei rilasci:**
  1. v356: officina esterna;
  2. v357: consegna, ritiro, collaudo e posizione;
  3. v358: avvisi e solleciti;
  4. v359: portali dei fornitori.

**v356 (12/12): officina esterna, preventivi.**

- Dalla scheda dell'ordine di lavoro esterno, «Chiedi i preventivi» crea la richiesta d'acquisto (RdA): le lavorazioni previste diventano righe a corpo, i ricambi si aggiungono nella richiesta.
- Il flusso «Officina esterna» è modificabile in Flussi autorizzativi. Il magazzino verifica solo i ricambi, gli acquisti scrivono importo e ore per ogni officina, i titolari autorizzano sempre, senza soglia.
- Nella RdA c'è il confronto con il tempario: ore standard, ore vere dei nostri meccanici, preventivi esterni già autorizzati. Oltre il 20% (parametro) lo scostamento è evidenziato e finisce nella richiesta di autorizzazione.
- L'ordine all'officina va sul mezzo. Si conferma solo se il fornitore è l'officina indicata nell'ordine di lavoro.
- **Da discutere:** quando il magazzino ha già un ricambio, oggi la RdA crea la lista di prelievo sul cantiere dell'officina, come per gli altri acquisti. Va deciso come il ricambio arriva all'officina esterna e come risulta montato sul mezzo.

Prossimo rilascio, v357: consegna, ritiro e collaudo, con foto, firma dell'autista e controllo della posizione.

**v357 (12/12): consegna, ritiro e collaudo (app 1.37.0).**

- Il documento CRM ha tre tipi: consegna, ritiro e collaudo. Contiene foto guidate, dotazioni, km e ore (nelle letture), carburante e la firma dell'autista. Salva anche la posizione del telefono e l'ultima posizione del mezzo nota da Record. Si registra dall'app o dal gestionale.
- La consegna è possibile solo con l'ordine all'officina confermato oppure con il mezzo in garanzia presso quell'officina.
- L'ordine esterno si chiude solo dopo il ritiro e il collaudo superato (parametro). I documenti sbagliati si annullano con il motivo.
- Foto e dotazioni richieste si modificano nella pagina del tempario.
- Ricambi del nostro magazzino (proposta approvata): «Consegna i ricambi all'officina» crea il documento RO dal magazzino della sede al mezzo. La RdA dell'officina non crea più la lista di prelievo.

Prossimi rilasci, nell'ordine:

1. v358: vista della posizione dei mezzi in manutenzione, avvisi sul ritiro e solleciti a livelli.
2. v359: portali dei fornitori (Maurelli).

**v358 (12/12): mezzi in manutenzione e solleciti.**

- Nuova pagina «Officina: mezzi in manutenzione», con elenco, mappa e solleciti. La posizione viene dal localizzatore ed è confrontata con l'officina: entro il raggio o in prova su strada fino a 5 km, oltre è lontano. Una posizione più vecchia di 24 ore non è verificabile. I due valori sono parametri.
- I solleciti seguono la tabella approvata e sono modificabili per livello: giorni, ruoli, canale. Il giro è giornaliero e ogni avviso parte una volta sola.
- **Da confermare:** i giorni proposti. **Da fare da te:** le coordinate delle due officine interne.
- Ogni mezzo può avere un solo ordine di lavoro aperto.
- **Rimandato, da discutere:** la data di ritiro come «mezzo disponibile dal» nella programmazione. Oggi la programmazione non ha una modalità dei tagliandi da riprendere.

Prossimo rilascio: v359, portali dei fornitori (Maurelli).

**v359 (12/12): portali dei fornitori, Maurelli.**

- Gli indirizzi sono stati letti nel portale con Filippo collegato, solo in lettura. Il gestionale accede con l'autenticazione dell'utente, legge il profilo del cliente, le marche, il listino CSV per marca e la disponibilità per codice.
- Il portale dà direttamente il prezzo netto. Le condizioni del cliente sono vuote, quindi non serve calcolare lo sconto per famiglia.
- Le marche sono 12, non circa 40 come avevo scritto.
- Nuova pagina «Acquisti › Portali dei fornitori», con il pulsante 🏷️ nella riga della RdA. I prezzi letti entrano nei listini ricostruiti come «Portale del fornitore».
- **Da fare:** inserire utente e password, accendere il collegamento e provarlo in produzione.

**v360–v364 (12/12): Maurelli in produzione e ricerca in rete degli articoli.**

- v360–v361: collegamento Maurelli provato e funzionante. Nelle righe delle RdA si vede la disponibilità del portale con la data di lettura; un giro orario aggiorna i codici usati. 25 articoli abbinati con certezza (20 nuovi), con la foto di Maurelli come foto di riferimento per l'inventario.
- v362–v363: ricerca in rete degli articoli, solo a pulsante premuto. L'IA propone, il programma controlla (pagina tra i risultati, codice presente, foto della pagina); solo i risultati certi si applicano da soli.
- v364: ogni articolo è «identificabile» o «generico» (classificati dal programma, correggibili a mano); si cercano solo gli identificabili, dal più movimentato del 2026. La ricerca raccoglie anche codici dei fornitori, scheda tecnica e scheda di sicurezza come proposte da applicare o scartare. Le schede si allegano anche al codice del fornitore, per gli articoli generici dove ogni fornitore ha un prodotto diverso; al ricevimento conta anche la scheda di sicurezza del fornitore.
- **Da fare:** completare le marche riconosciute e avviare la prova sui più movimentati.

**v365 (12/12):** prima di avviare la ricerca in rete si vede l'elenco esatto degli articoli che verranno cercati; quelli tolti dall'elenco diventano generici e non vengono più proposti.

**v366 (12/12):** la nota degli articoli di Project entra nel campo note del gestionale (solo dove è vuoto) ed è usata per scegliere gli articoli da cercare e nella ricerca. Le note identiche su molti articoli diversi, probabilmente copiate per errore, non si usano e sono elencate per correggerle.

**v367 (12/12):** articoli simili e sostituzione di un articolo con un altro. Il programma propone i gruppi (senza IA), la sostituzione si conferma dopo una simulazione esatta, sposta righe aperte e giacenza, lascia i documenti chiusi letti come articolo tenuto e si può annullare. Le tabelle collegate si leggono dal database: una tabella nuova senza regola blocca la sostituzione. Utile prima della migrazione a Odoo per non portare doppioni.
