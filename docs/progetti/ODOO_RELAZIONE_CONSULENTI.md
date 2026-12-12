# Collegamento gestionale IGSA – Odoo: relazione per i consulenti

Dec 10, 2026 · @filippo

## Scopo e decisioni prese

Dal 1 gennaio 2027 IGSA srl e IGSA FM tengono la contabilità in Odoo e gestiscono tutto il resto nel gestionale IGSA, che diventa il sistema master al posto di Project. Questo documento descrive ai consulenti Odoo come funziona il collegamento, quali tabelle esistono in entrambi i sistemi e quali punti restano da decidere.

Decisioni già prese da IGSA:

| Tema | Decisione |
| --- | --- |
| Esercizio 2026 | Si chiude in Project, comprese le dichiarazioni. Odoo parte il 1/1/2027 con saldi di apertura e partite aperte. |
| Aziende | IGSA srl e IGSA FM, stesso schema, ognuna con le proprie conversioni. |
| Dati master | Il gestionale è master di clienti, fornitori, piano dei conti generale, tipi documento, aliquote IVA, condizioni di pagamento. |
| Codici in Odoo | Uguali a quelli del gestionale; la tabella di conversione resta comunque, per le eccezioni. |
| Registri | Nel gestionale gli stessi tipi documento di Project, solo per fatture di vendita e di acquisto. In Odoo un registro IVA può raccogliere più tipi (es. VE e VF nello stesso registro); ogni documento Odoo conserva il tipo del gestionale. |
| Scadenze, incassi, pagamenti | Si registrano solo in Odoo; il gestionale ne riceve una copia in sola lettura, legata alle righe dei suoi documenti. |
| Registrazioni fatte direttamente in Odoo | Costi e ricavi tornano al gestionale e finiscono in una coda "da attribuire" per l'analitica. |
| Fornitori nuovi arrivati da SDI | Li crea Odoo; tornano al gestionale come "da completare". |
| Prima nota dal gestionale | Telepass e pedaggi, carburanti, note spese, paghe e contributi. Paghe e professionisti: scritture proposte automaticamente, da studiare nel dettaglio. |
| Ritenute d'acconto | Da definire con i consulenti: chi genera la scrittura e come si arriva al versamento F24. |
| Analitica | Resta nel gestionale, collegata al piano generale; IGSA rivedrà i piani dei conti analitici delle aziende. |
| Dati di prova in produzione | Si annullano, non si cancellano; sono esclusi dall'invio a Odoo. |
| Edizione Odoo | Il collegamento usa solo API standard e campi x\_, così vale per Enterprise e Community. |

**Divisioni e aziende.** Nel gestionale IGSA srl ha divisioni gestite separatamente (Strade e Facility), ma contabilmente e fiscalmente l'azienda è una sola. Piano dei conti, registri IVA, numerazioni delle fatture, tabelle di conversione, liquidazione IVA e tutti i controlli di quadratura valgono per azienda, con le divisioni sommate. L'analitica resta distinta per divisione, con report di aggregazione tra le divisioni. In Odoo ogni registrazione porterà la divisione di origine in un campo dedicato (`x_gest_divisione`), solo come informazione. Aziende diverse (IGSA srl, IGSA FM) restano invece separate in tutto: in Odoo sono aziende distinte, ognuna con le proprie conversioni.

## Architettura

Il gestionale è il sistema master e prepara i documenti; Odoo li registra, dialoga con SDI e gestisce scadenze e pagamenti. Project serve solo per l'importazione finale e per chiudere il 2026.

&#91;embedded content: architettura del collegamento · gestionale, Odoo, SDI, Project\]

Le frecce tra i due sistemi sono le sole vie di scambio: bozze verso Odoo, copia in sola lettura verso il gestionale.

## Piano dei conti e tabelle di conversione

Il gestionale ha un proprio piano dei conti generale per azienda (tabella `pdc`), che oggi riprende uno a uno quello di Project e dal 2027 evolve in autonomia. Ogni tabella master ha due tabelle di conversione: verso Project (storico, usata fino all'importazione) e verso Odoo (usata ogni giorno dal collegamento).

| Tabella master del gestionale | Contenuto | Conversione verso Project | Conversione verso Odoo |
| --- | --- | --- | --- |
| `pdc` | Piano dei conti generale, per azienda, con padre, livello, natura | codice e descrizione Project | `account.account` (id, codice, descrizione) |
| `md_tipi` | Tipi documento delle fatture di vendita e di acquisto, gli stessi di Project (VE, VF, note di credito, fatture fornitori…) | registro e causale Project | registro IVA = `account.journal` (più tipi sullo stesso registro); il tipo resta sul documento in `x_gest_tipo` |
| `aliquote_iva` | Codici IVA con aliquota, natura, indetraibilità, esigibilità, split | codice Project | `account.tax` vendite e acquisti (due id per codice) |
| `pagamenti` | Condizioni di pagamento: modalità, rate, decorrenza, giorni | codice Project | `account.payment.term` (id, nome) |
| `banche` | Banche aziendali con IBAN e conto | codice Project | `account.journal` di tipo banca |
| `clienti`, `fornitori` (+ `clienti_amm`, `fornitori_amm`) | Anagrafiche e dati amministrativi | codice Project | `res.partner` (id) |
| `aziende` | IGSA srl, IGSA FM | ditta Project | `res.company` (id) |

Regole comuni a tutte le tabelle di conversione:

- Ogni riga punta con chiave esterna alla riga master; una tabella per entità, nessuna tabella "jolly" con riferimenti generici.
- Ogni riga conserva codice e descrizione del sistema esterno, oltre all'id Odoo: la descrizione resta leggibile anche se in Odoo cambia.
- Un codice esterno corrisponde a un solo codice del gestionale per azienda (vincolo di unicità).
- Nessuna cancellazione di righe referenziate: un abbinamento superato si chiude con una data di fine validità.
- I codici Odoo sono uguali a quelli del gestionale; la conversione serve per le eccezioni (es. conti standard di Odoo che restano, come 310100).

Il piano dei conti del Facility (R01 Ricavi da canoni…) e le voci di spesa restano classificazioni analitiche. Ogni voce analitica indica il conto generale proposto per le righe dei documenti; IGSA rivedrà i piani analitici delle due aziende prima del cut-over.

## Registri, tipi documento e giornali

Il gestionale avrà come tipi documento veri, ognuno con la propria numerazione, gli stessi 15 tipi di fattura di Project, al posto degli attuali FT e FF. La tabella di conversione verso Project li lega ai tipi di Project. Verso Odoo la conversione è tra tipo documento e registro IVA (giornale): più tipi possono confluire nello stesso registro, per esempio VE e VF nel registro vendite. Su ogni documento Odoo il gestionale scrive il tipo di origine nel campo `x_gest_tipo`, così in Odoo si può sempre filtrare e stampare per tipo. Registro IVA e giornale qui sotto vengono dalla causale contabile di Project e dall'abbinamento della migrazione di prova.

| Tipo (= Project) | Descrizione in Project | Registro IVA Project | Giornale Odoo |
| --- | --- | --- | --- |
| VA | Fattura acconto (TD02) | RV | INV |
| VC | Fattura vendita cespite (TD26) | RV | INV |
| VE | Fattura clienti da emettere | RV | INV |
| VF | Fattura differita (TD24) | RV | INV |
| VI | Fattura immediata (TD01) | RV | INV |
| NC | Nota credito clienti | RV | INV |
| FA | Fattura acquisto | RA | BILL |
| FC | Fattura acquisto cespite | RA | BILL |
| FP | Fattura professionisti | RA | BILL |
| FR | Fattura acquisto da ricevere | RA | BILL |
| NF | Nota credito fornitore | RA | BILL |
| NR | Nota credito da ricevere | RA | BILL |
| F7 | Fattura acquisto servizi estero | RS | AEST |
| F8 | Fattura acquisto intra merce | RE | ACEE |
| N8 | Nota credito acquisto intra merce | RE | ACEE |

I tipi e i registri esatti si completano con l'elenco dei tipi di Project usati per le fatture.

Abbinamento dei registri Project ai giornali usato nella migrazione di prova:

| Registro Project | Giornale Odoo |
| --- | --- |
| RV vendite | INV |
| RA acquisti | BILL |
| RL | TAX |
| RC | ACEEV |
| RE | ACEE |
| RM | RCV |
| RS | AEST |
| RT | ESTV |
| 01 | RIC |

Punto da capire con il commercialista: la numerazione. In Odoo il numero della fattura appartiene al registro, quindi un registro unico per VE e VF produce una sola sequenza, mentre oggi VE e VF hanno numerazioni separate. Il commercialista deve indicare se dal 2027 le due serie devono restare separate (e i consulenti come ottenerlo nello stesso registro) o se è ammessa una numerazione unica. Dato utile per la domanda: in Project tutti i tipi di vendita (VA, VC, VE, VF, VI) e la nota di credito NC usano lo stesso contatore (001).

## Flussi dal gestionale a Odoo

Il gestionale invia a Odoo documenti in bozza, riga per riga, con i propri id; la conferma (registrazione) e l'invio a SDI li fa sempre l'amministrazione in Odoo. Il gestionale non registra e non invia mai nulla a SDI.

**Fatture di vendita** (`out_invoice`, `out_refund`)

1. L'utente crea la fattura nel gestionale (da canoni, SAL, ordini di lavoro) e preme "Passa a Odoo".
2. Il gestionale crea la bozza nel giornale del tipo documento, con cliente, condizione di pagamento, conto e codice IVA convertiti, CIG e CUP.
3. Ogni riga Odoo porta `x_gest_riga_id`; la testata porta `x_gest_testa_id` e `x_gest_rif` (tipo, anno, numero del gestionale).
4. Il gestionale salva l'id Odoo della fattura e di ogni riga nella tabella dei legami.
5. Se la bozza esiste già e non è registrata, un nuovo invio la riscrive; dopo la registrazione il gestionale non la tocca più.

Le righe delle fatture di vendita non usano solo conti di ricavo: possono andare anche su conti patrimoniali (per esempio anticipi). Il gestionale le passa a Odoo con il conto indicato e le esclude dall'analitica di costi e ricavi.

**Fatture di acquisto** (`in_invoice`, `in_refund`)

1. La fattura arriva da SDI in Odoo.
2. Il gestionale può aver già inviato una "proforma" (bozza con `x_gest_proforma_id`) costruita dall'ordine o dal DDT.
3. Quando l'amministrazione registra la fattura SDI, il gestionale propone l'abbinamento con la proforma (stesso fornitore e stesso totale); l'abbinamento si conferma in Odoo e la proforma in bozza viene eliminata.
4. Senza proforma, la fattura torna al gestionale come registrazione diretta (vedi sezione successiva).

**Prima nota** (`account.move` di tipo `entry`)

| Origine nel gestionale | Contenuto della scrittura | Stato |
| --- | --- | --- |
| Telepass e pedaggi | Costo per mezzo e cantiere, contropartita fornitore o carta | Da fare: IGSA fornirà gli esempi dei file (Telepass, pedaggi); oggi i dati non sono nel gestionale |
| Carburanti | Prelievi e fatture del registro gasolio, per mezzo e cantiere | Da progettare |
| Note spese | Spese approvate, contropartita debito verso dipendente o carta | Da progettare |
| Paghe e contributi | Scrittura proposta dalla contabilità del consulente paghe (costo, debiti verso dipendenti, enti, erario) | Da studiare con il consulente paghe |
| Professionisti con ritenuta | Fattura con ritenuta, codice tributo e scadenza F24 | Da definire con i consulenti |

Ogni scrittura di prima nota porta gli stessi campi `x_gest_*` delle fatture, così ogni riga contabile risale alla riga del gestionale che l'ha generata.

**Note spese** (dalla versione 330)

Una registrazione in Odoo per dipendente e mese, in bozza nel giornale scelto (impostazione, di norma Varie), con le spese approvate delle note confermate; le spese diventate fattura del fornitore non ci entrano. Nessuna IVA detratta (scontrini).

| Riga della registrazione | Conto | Partner |
| --- | --- | --- |
| Una per spesa (dare) | Conto della riga o della categoria di spesa, convertito in Odoo | — |
| Rimborso al dipendente (avere), spese con carta personale | **A scelta** (impostazione `ol_ns_modalita`): un solo conto di debito verso i dipendenti con il dipendente come partner, oppure un conto per ogni dipendente (tabella di conversione "Conti dei dipendenti") | Il dipendente (modalità partner) |
| Carta aziendale, carta carburante, Telepass (avere) | Conto della carta indicato nelle impostazioni | — |

Il partner del dipendente si trova per codice fiscale o si crea, e l'abbinamento resta nella tabella "Dipendenti (partner)". La registrazione porta `x_gest_pn_id` (e non entra nella coda "da attribuire"); ogni spesa va una sola volta; se la registrazione si toglie in Odoo le sue spese tornano da mandare.

Tabelle: `ol_prima_nota` (registrazione mandata: genere, dipendente, anno, mese, id e numero Odoo, stato, totale, chi e quando) e `ol_pn_righe` (riga del gestionale → registrazione e riga Odoo; un solo legame valido per riga e database; i legami di una registrazione tolta restano come storico).

**Note di credito** (confermata; realizzata nella versione 329, tranne la proposta sulle non conformità)

Una nota di credito nasce quasi sempre fuori dal flusso normale. Per questo la si lega sempre alla fattura che corregge, senza cambiare lo stato della fattura.

| Caso | Dove nasce | Cosa fa il gestionale |
| --- | --- | --- |
| Nota di credito a cliente (NC) | Nel gestionale, con "Storna" su una fattura VI, VF, VA o VC | Crea la bozza NC con le righe della fattura (anche in parte), legata alla fattura; in Odoo va come `out_refund` con il riferimento alla fattura stornata (`reversed_entry_id`). L'analitica toglie il ricavo dagli stessi cantieri e voci. |
| Nota di credito a cliente fatta in Odoo | In Odoo, dall'amministrazione | Se in Odoo è indicata la fattura stornata e quella è del gestionale: il gestionale crea da solo la NC confermata e legata. Altrimenti le righe vanno nella coda "da attribuire" (importi negativi). |
| Nota di credito da fornitore (NF, NR, N8) | Arriva da SDI in Odoo | Se l'amministrazione indica in Odoo la fattura stornata e quella è del gestionale: il gestionale crea la NF confermata e legata alla fattura d'acquisto, con le righe ripartite come la fattura (stessi cantieri e voci) e scrive l'id in Odoo. Altrimenti le righe vanno nella coda "da attribuire". |
| Nota di credito per una non conformità o un reso | Arriva da SDI in Odoo | Come la riga sopra; in più il gestionale la propone sulla non conformità o sul reso aperto dello stesso fornitore. |

Il legame nota → fattura è un riferimento dedicato (fattura stornata e, se serve, righe stornate), non un'evasione: la fattura resta nel suo stato e il residuo da incassare o pagare si legge da Odoo.

**Evasione dei documenti nel gestionale**

- Evasione normale: ogni riga del nuovo documento punta alla riga d'origine. Un documento può prendere righe da più documenti (molti a uno) e un documento può essere evaso in più volte da più documenti (uno a molti), con le quantità residue.
- Evasione libera (molti a molti): una tabella di legami tra righe (`md_evasioni`: riga, riga d'origine, gruppo, quantità, importo) permette che più righe diventino una o una si divida su più righe, con i totali di ogni gruppo che devono coincidere. È un parametro del tipo documento (`md_tipi.evasione_libera`: da quali tipi d'origine si genera così); oggi VI dal SAL.

## Flussi da Odoo al gestionale

Ogni 15 minuti, e a richiesta con un pulsante, il gestionale legge da Odoo cosa è cambiato e lo copia in sola lettura nelle proprie tabelle. Il gestionale scrive in Odoo solo bozze e i propri campi `x_gest_*`; Odoo non scrive mai nel database del gestionale.

| Dato letto da Odoo | Fonte in Odoo | Dove finisce nel gestionale |
| --- | --- | --- |
| Stato del documento (bozza, registrato, annullato), numero e data definitivi | `account.move` | Testata del documento collegato |
| Stato SDI | campi `l10n_it_edi_*` della fattura | Testata del documento collegato |
| Scadenze | righe `account.move.line` sui conti crediti e debiti | Tabella scadenze, legata alla riga del documento |
| Incassi e pagamenti | `account.partial.reconcile` e pagamenti collegati | Tabella incassi/pagamenti, legata alla scadenza |
| Costi e ricavi registrati direttamente in Odoo | `account.move` senza `x_gest_testa_id`, dalla data di avvio | Coda "da attribuire": l'utente assegna cantiere e voce analitica |
| Fornitori nuovi creati da SDI | `res.partner` senza legame | Anagrafica "da completare" |

Nel gestionale le scadenze e i pagamenti riproducono la struttura di Odoo: una scadenza per ogni riga crediti/debiti (data, importo, residuo) e un movimento per ogni abbinamento (data, importo, metodo, banca). Restano in sola lettura; si correggono in Odoo e la sincronizzazione aggiorna la copia.

Cespiti: le fatture di acquisto dei cespiti si registrano in Odoo e gli ammortamenti si calcolano in Odoo; le quote di ammortamento tornano al gestionale con lo stesso meccanismo delle registrazioni dirette, per essere attribuite all'analitica.

## Strutture tecniche

Il legame tra i due sistemi è doppio: il gestionale conserva l'id Odoo di ogni testata e riga, Odoo conserva l'id del gestionale nei campi `x_gest_*`. Se uno dei due legami si perde, l'altro permette di ricostruirlo.

**Campi creati in Odoo dal gestionale** (campi manuali, nessun modulo da installare)

| Modello | Campo | Tipo | Uso |
| --- | --- | --- | --- |
| `account.move` | `x_gest_testa_id` | intero, indicizzato | Id della testata nel gestionale; 0 = registrazione nata in Odoo |
| `account.move` | `x_gest_rif` | testo 120 | Tipo, anno e numero del documento nel gestionale (es. Gestionale VI 2026/1) |
| `account.move` | `x_gest_tipo` | testo 10, indicizzato | Tipo documento del gestionale (VI, VF, FA, FP…): distingue i tipi dentro lo stesso registro IVA |
| `account.move` | `x_gest_divisione` | testo 60, indicizzato | Divisione del gestionale che ha creato il documento; solo informativo |
| `account.move` | `x_gest_proforma_id` | many2one su `account.move` | Sulla fattura SDI di acquisto: la proforma del gestionale da abbinare |
| `account.move.line` | `x_gest_riga_id` | intero | Id della riga nel gestionale |

I campi si creano dal gestionale con `ir.model.fields` (campi manuali, `state = manual`) e si mostrano sul modulo fattura con la vista ereditata; `x_gest_tipo` esiste dalla versione 326, `x_gest_divisione` dalla 327. Il gestionale sceglie anche il giornale (`journal_id`) dal tipo documento e il tipo di movimento: `out_invoice` / `in_invoice` per le fatture, `out_refund` / `in_refund` per le note di credito.

Scadenze e pagamenti restano legati al documento; la quota di ogni riga si calcola al momento, senza salvarla: peso della riga = importo × (1 + aliquota IVA), quota = totale Odoo × peso / somma dei pesi, pagato = (totale − residuo) × peso / somma dei pesi. L'ultima riga prende gli arrotondamenti, così la somma delle quote è uguale al documento al centesimo.

Una vista ereditata (`igsa_gestionale_fattura`) mostra il riferimento e il campo proforma sul modulo fattura.

**Tabelle del collegamento nel gestionale** (già attive nell'ambiente di prova)

| Tabella | Chiave | Contenuto |
| --- | --- | --- |
| `ol_doc` | database Odoo + testata (unica) | id Odoo, numero e data definitivi, stato, stato pagamento, stato SDI, imponibile, totale, residuo, chi e quando ha inviato, ultimo errore |
| `ol_righe` | database Odoo + riga | id della riga Odoo |
| `ol_scadenze` | id | testata, id riga Odoo, scadenza, importo, residuo |
| `ol_pagamenti` | id | testata, id abbinamento Odoo, data, importo |
| `ol_orfani` | database Odoo + id | registrazioni nate in Odoo, in attesa di attribuzione |
| `ol_partner` | database Odoo + tipo + anagrafica | id `res.partner` |

Da realizzare prima del cut-over: le tabelle di conversione per entità (sezione sul piano dei conti), il legame delle scadenze alla singola riga del documento, le registrazioni di prima nota e la coda "da attribuire" con l'assegnazione analitica. Le chiavi esterne impediscono di cancellare righe referenziate; un documento già passato a Odoo si annulla, non si cancella.

**Accesso**

- Chiamate JSON-RPC (`/jsonrpc`) con utente tecnico e chiave API, una per database; la chiave è salvata cifrata nelle impostazioni del gestionale.
- Metodi usati: `search_read`, `read`, `create`, `write` su bozze, `search_count`; creazione di clienti e fornitori mancanti e, una sola volta, dei campi `x_gest_*` e della vista; nessuna azione di registrazione o di invio SDI.
- Multi-azienda: ogni chiamata indica `company_id` (IGSA srl = 1; IGSA FM da creare).
- Punto aperto: confermare con i consulenti per quanto tempo `/jsonrpc` resta disponibile nelle prossime versioni e se conviene passare alla nuova API JSON di Odoo.

## Piano di passaggio al 1/1/2027

Il passaggio avviene in sette passi; dopo l'ultimo Project non serve più alla gestione corrente e resta solo per chiudere il 2026.

1. **Prove** nel database Odoo di prova (`igsa-srl-demo`) collegato all'ambiente di prova del gestionale; il database reale `igsa-srl` non viene toccato.
2. **Pulizia dei dati di produzione del gestionale**: i documenti creati per prova si annullano (non si cancellano) e restano esclusi dall'invio a Odoo.
3. **Importazione finale da Project** nel gestionale: anagrafiche, piano dei conti, tipi documento, IVA, pagamenti, banche, con le tabelle di conversione verso Project.
4. **Allineamento con Odoo**: piano dei conti, giornali, imposte, termini di pagamento e partner con gli stessi codici; si compilano le conversioni verso Odoo.
5. **Apertura in Odoo** al 1/1/2027: saldi di apertura e partite aperte di clienti e fornitori, dopo la chiusura 2026 in Project (tempistica da concordare con il commercialista).
6. **Avvio del collegamento** in produzione (impostazione di attivazione) con data di partenza, così le registrazioni dirette in Odoo precedenti non entrano nella coda.
7. **Scollegamento da Project**: si fermano importazioni e agente Project; le tabelle di conversione verso Project restano come storico.

Punti aperti per il passaggio: data effettiva di chiusura 2026 in Project, chi carica le partite aperte e con quale formato, creazione di IGSA FM come seconda azienda in Odoo.

## Controlli di migrazione e di quadratura

Ogni passo della migrazione si chiude solo quando tutti i controlli sono verdi, oppure quando una differenza è stata spiegata e accettata per iscritto da chi ne ha la responsabilità. I controlli si possono ripetere quante volte serve e ogni esecuzione resta registrata.

Tutti i controlli si fanno per azienda, sommando le divisioni: Project tiene un'unica contabilità per IGSA srl, quindi l'importazione si confronta con il totale dell'azienda e non con le singole divisioni del gestionale. Il confronto per divisione vale solo per l'analitica.

**Da Project al gestionale**

| Controllo | Come si verifica | Esito atteso |
| --- | --- | --- |
| Conteggi per tabella | Numero di righe in Project e nel gestionale per anagrafiche, piano dei conti, IVA, pagamenti, banche, documenti, righe, scadenze | Uguali |
| Contenuto riga per riga | Impronta dei campi significativi calcolata su entrambi i lati per ogni record | Nessuna impronta diversa |
| Totali dei documenti | Imponibile, IVA e totale per documento, per tipo documento e per mese | Differenza 0,00 |
| Riferimenti risolti | Ogni conto, codice IVA, pagamento, cliente e fornitore usato nei documenti esiste nel gestionale | Nessun riferimento mancante |
| Conversioni complete | Ogni codice Project usato ha la sua riga di conversione | Nessun codice senza conversione |

**Dal gestionale a Odoo**

| Controllo | Come si verifica | Esito atteso |
| --- | --- | --- |
| Tabelle master | Ogni conto, giornale, imposta, termine di pagamento e partner ha la conversione verso Odoo e l'oggetto esiste ancora in Odoo con lo stesso codice | Nessuna conversione mancante o orfana |
| Saldi per conto | Saldo di chiusura 2026 in Project e saldo di apertura 1/1/2027 in Odoo, conto per conto | Differenza 0,00 |
| Partite aperte | Residuo per cliente e fornitore, scadenza per scadenza, in Project al 31/12 e in Odoo all'apertura | Differenza 0,00 |
| Documenti inviati | Per ogni documento: numero di righe, conto e importo di ogni riga, imponibile, IVA, totale | Uguali |
| IVA del periodo | Imponibile e imposta per codice IVA e per mese, gestionale e Odoo | Differenza 0,00 |

**Da Odoo al gestionale (ogni giorno, dopo l'avvio)**

| Controllo | Come si verifica | Esito atteso |
| --- | --- | --- |
| Scadenze | Somma delle scadenze copiate uguale al totale del documento | Uguale |
| Incassi e pagamenti | Residuo del gestionale uguale al residuo Odoo per documento | Uguale |
| Registrazioni dirette | Registrazioni nate in Odoo non ancora attribuite | Elenco da smaltire |
| Sincronizzazione | Data e ora dell'ultimo giro riuscito ed errori aperti | Ultimo giro entro 15 minuti, nessun errore |

**Quadratura tra contabilità generale e analitica (ogni mese)**

Il totale di costi e ricavi della contabilità generale in Odoo deve coincidere al centesimo con il totale attribuito nell'analitica del gestionale, per conto e per mese.

- Entrano nel confronto tutti i conti di costo e di ricavo, comprese le quote di ammortamento dei cespiti e le registrazioni dirette fatte in Odoo.
- Restano fuori i conti patrimoniali, anche quando compaiono sulle righe delle fatture (per esempio anticipi).
- Ogni differenza indica le registrazioni Odoo non ancora attribuite o attribuite solo in parte, con il collegamento al documento.

Dalla versione 325 del gestionale il pannello "Verifica migrazione" esiste, con semaforo, differenze riga per riga, esportazione in Excel, accettazione con nota e registro che non si modifica. Controlli già attivi: tutti quelli da Project al gestionale; dal gestionale a Odoo le conversioni mancanti, i casi di più codici sullo stesso record di Odoo e i saldi 2026 per conto. Da realizzare: partite aperte, documenti inviati, IVA del periodo e i controlli giornalieri da Odoo al gestionale.

**Metodo dei controlli nel dettaglio**

1. **Fotografia di partenza.** Prima di ogni passo si salvano i conteggi e i totali della fonte (Project o gestionale) con data e ora: il controllo confronta sempre la destinazione con quella fotografia, non con dati che nel frattempo possono cambiare.
2. **Impronta di riga.** Per ogni record si calcola un'impronta (hash SHA-256) dei campi significativi, normalizzati allo stesso modo sui due lati: testo senza spazi iniziali e finali, date in formato AAAA-MM-GG, importi con due decimali, codici convertiti con la tabella di conversione. Due impronte uguali vogliono dire record identico; se sono diverse, il controllo indica il campo che differisce.
3. **Campi confrontati per tabella.**
   - Clienti e fornitori: codice, ragione sociale, partita IVA, codice fiscale, indirizzo, codice destinatario SDI, PEC, IBAN, pagamento, codice IVA, conto.
   - Piano dei conti: codice, descrizione, padre, natura.
   - Codici IVA: aliquota, natura, indetraibilità, esigibilità, split payment.
   - Pagamenti: modalità, numero rate, decorrenza, giorni.
   - Documenti: tipo, anno, numero, data, soggetto, imponibile, IVA, totale; righe: conto, codice IVA, quantità, prezzo, importo, CIG, CUP.
   - Scadenze: data, importo, residuo.
4. **Tolleranza.** Gli importi devono coincidere al centesimo; non esiste una tolleranza. Una differenza di arrotondamento è comunque segnalata e va accettata esplicitamente.
5. **Controllo dei due sensi.** Ogni confronto cerca sia ciò che manca nella destinazione sia ciò che nella destinazione c'è in più (per esempio conti presenti solo in Odoo con movimenti).
6. **Esito e accettazione.** Ogni controllo ha tre esiti: verde (nessuna differenza), giallo (differenze accettate con nota, utente e data), rosso (differenze aperte). Un passo del piano di passaggio si chiude solo senza rossi.
7. **Registro delle verifiche.** Ogni esecuzione salva data, utente, passo, controllo, numero di record confrontati, numero di differenze ed elenco delle differenze. Le righe del registro non si modificano e non si cancellano.
8. **Quando si eseguono.** Dopo ogni prova di migrazione nel database di prova; dopo l'importazione finale da Project; dopo il caricamento delle aperture in Odoo; poi ogni giorno, per i controlli da Odoo al gestionale, almeno per i primi tre mesi del 2027.

## Dubbi dell'amministrazione: risposte e punti aperti

La mail "Test su ODOO" del 9/12/2026 dell'amministrazione elenca dieci osservazioni sulle prove nel database di migrazione. Quattro hanno già una risposta dal progetto; le altre sono domande per i consulenti.

| # | Osservazione | Risposta proposta | A chi tocca |
| --- | --- | --- | --- |
| 1 | Bilancio di verifica: saldo iniziale uguale al finale | Probabile effetto del filtro date o delle registrazioni migrate tutte nello stesso periodo; da verificare sul database di prova | Consulenti |
| 2 | Stato patrimoniale e conto economico vuoti | I conti migrati da Project non sono collegati alle righe dei report italiani di Odoo; va completata la classificazione dei conti | Consulenti |
| 3 | Cespiti: anagrafica povera, migrati senza ammortamento e senza fondo; registro beni ammortizzabili poco leggibile (ordine, numero cespite, incrementi) | Le fatture dei cespiti si registrano in Odoo; gli ammortamenti calcolati in Odoo passano al gestionale, che li quadra con l'analitica. Restano da importare i cespiti con valore storico, fondo e metodo e da confermare la conformità del registro. | Consulenti e commercialista |
| 4 | Numero di registrazione di Project (N. mov., protocollo) non visibile | Nella migrazione si può riportare in un campo dedicato e mostrarlo in lista; dal 2027 vale il numero Odoo con il riferimento `x_gest_rif` | Gestionale (proposta) |
| 5 | Partitario: poche opzioni di stampa, mostra sempre il conto debiti verso fornitori | Da verificare le varianti del report e i filtri disponibili | Consulenti |
| 6 | Numero di abbinamento visibile | Nessuna azione | — |
| 7 | Distribuzione analitica non attiva | L'analitica resta nel gestionale (decisione IGSA); in Odoo non serve attivarla | Deciso |
| 8 | Nel pagamento l'IBAN del destinatario non viene proposto | Il gestionale può passare l'IBAN dei fornitori come conto bancario del partner; da confermare che il pagamento lo proponga poi | Gestionale e consulenti |
| 9 | Ritenuta d'acconto non applicata al pagamento | Odoo la applica sulla fattura (imposta "20% RIT"); il flusso dal pagamento al versamento F24 è da definire | Consulenti |
| 10 | Curva di apprendimento, meno stampe e consultazioni; da verificare anagrafiche, CIG, cicli attivo e passivo, liquidazione e registri IVA | Formazione e verifica guidata con i consulenti; CIG e CUP arrivano dal gestionale sulle fatture | Consulenti |

## Incidente SDI nel database demo

Nel database `igsa-srl-demo`, copia neutralizzata del database di prova, una fattura è arrivata al vero SDI. Chiediamo ai consulenti di spiegarne la causa e di indicare come impedirlo in ogni copia futura.

Cosa è successo:

1. Durante le prove la società è stata registrata per SDI dalle impostazioni (`l10n_it_edi_register`), pur con il parametro `account_edi_proxy_client.demo` impostato a demo.
2. Odoo ha creato un utente proxy in modalità produzione (`edi_mode` prod).
3. L'invio della fattura INV/2026/00163 (cliente NUME SRL, totale 5.446,08 euro, file IT02760110391\_10000.xml) è arrivato al vero SDI (transazione 18855148457).
4. L'utente proxy di produzione è stato disattivato; Odoo ha creato un utente proxy demo, oggi l'unico attivo nel database demo.
5. Lo stato della fattura risulta ancora "in elaborazione". La posizione va gestita con commercialista, cliente e assistenza Odoo.

Domande per i consulenti:

- Perché la registrazione in un database neutralizzato crea un utente proxy di produzione?
- Come si chiude correttamente la posizione della fattura inviata (esito SDI, eventuale nota di credito)?
- Quale procedura garantisce che i database di prova non possano mai inviare a SDI?

Da allora il gestionale e chi lavora per IGSA non eseguono registrazioni SDI né invii da Odoo senza un consenso esplicito, caso per caso.

## Enterprise e Community

Il collegamento usa solo modelli del modulo base di contabilità e campi manuali, quindi funziona allo stesso modo su Enterprise (Online, Odoo.sh, installata) e su Community. Oggi IGSA usa Odoo 20 Enterprise Online.

Modelli usati: `account.move`, `account.move.line`, `account.partial.reconcile`, `account.account`, `account.journal`, `account.tax`, `account.payment.term`, `res.partner`, `res.partner.bank`, `res.company`, `ir.model.fields`, `ir.ui.view`. Nessun modulo Studio, nessun modulo personalizzato da installare.

Le funzioni che l'amministrazione usa e che dipendono dall'edizione vanno verificate dai consulenti prima di qualsiasi cambio:

- report contabili (bilancio di verifica, stato patrimoniale, conto economico, partitari, registri e liquidazione IVA);
- gestione cespiti e registro dei beni ammortizzabili;
- fatturazione elettronica SDI e servizio proxy;
- sincronizzazione bancaria e riconciliazione;
- eventuali moduli della comunità (OCA) che sostituirebbero le funzioni mancanti in Community.

## Database del gestionale: tabelle e campi

Le tabelle del gestionale seguono tre regole: chiavi esterne su ogni riferimento, nessuna cancellazione di righe referenziate (si chiudono con una data o si annullano), nessun dato ripetuto in due posti. Database MariaDB 10.11, schema 197 alla versione 327.

**Tabelle di conversione** (una per entità)

| Tabella | Riga del gestionale | Record Odoo |
| --- | --- | --- |
| `cv_conti` | `pdc` (piano dei conti) | `account.account` |
| `cv_iva` | `aliquote_iva` | `account.tax` (vendite e acquisti) |
| `cv_pagamenti` | `pagamenti` | `account.payment.term` |
| `cv_banche` | `banche` | `account.journal` di tipo banca |
| `cv_clienti` | `clienti` | `res.partner` |
| `cv_fornitori` | `fornitori` | `res.partner` |
| `cv_tipi` | `md_tipi` (solo tipi di fattura) | `account.journal` (registro IVA) |

| Colonna | Tipo | Significato |
| --- | --- | --- |
| `id` | intero, chiave | Riga della conversione |
| `azienda_id` | intero | Azienda (chiave esterna su `aziende`) |
| `pdc_id`, `cliente_id`, … | intero | Riga del gestionale; chiave esterna composta (riga, azienda) che impedisce di abbinare una riga di un'altra azienda e di cancellare la riga abbinata |
| `sistema` | project \| odoo | Sistema esterno |
| `db` | testo 100 | Database Odoo (vuoto per Project) |
| `uso` | vendite \| acquisti | Solo in `cv_iva`: imposta di vendita o d'acquisto |
| `codice`, `descrizione` | testo 64, testo 255 | Codice e descrizione nel sistema esterno |
| `odoo_id` | intero | Id del record in Odoo |
| `valido_dal`, `valido_al` | data | Validità; `valido_al` vuoto = abbinamento aperto |
| `nota`, `aggiornato`, `aggiornato_da` | testo, data e ora, testo | Origine dell'abbinamento e ultima modifica |

Vincoli: una sola conversione aperta per riga e sistema; un codice Project aperto su una sola riga per azienda; un id Odoo aperto su una sola riga per database (non per i tipi di fattura, perché più tipi vanno nello stesso registro); controlli sulla coerenza di sistema, database, id e date. I vincoli sulle sole righe aperte usano colonne calcolate (`aperto`, `cod_prj`, `id_odoo`).

**Tipi documento e numerazione**

- `md_tipi.fiscale` (vuoto | fattura | nota) indica i tipi di fattura e di nota di credito; il ciclo (attivo | passivo) dice se sono di vendita o d'acquisto.
- Il numero interno è per azienda, tipo e anno (`md_teste`: azienda, tipo, anno, numero), quindi le divisioni condividono la stessa serie.
- FT e FF restano per i documenti già fatti con `attivo = 0`.
- `md_tipi.evasione_libera`: tipi d'origine da cui il tipo si genera con l'evasione libera (legami riga a riga in `md_evasioni`).
- Note di credito: `md_teste.storno_di_id` (fattura stornata) e `md_righe.storno_riga_id` (riga stornata), chiavi esterne senza cancellazione. Alla conferma l'importo stornato di ogni riga non supera quanto resta della riga della fattura; la fattura non cambia stato. In Odoo la nota porta `reversed_entry_id` verso la fattura stornata.

**Registro delle verifiche**

| Tabella | Contenuto |
| --- | --- |
| `ver_esecuzioni` | Azienda, passo, data e ora, utente, durata, esito (verde, giallo, rosso) |
| `ver_controlli` | Esecuzione, controllo, titolo, righe confrontate, differenze, esito, messaggio, elenco delle differenze (fino a 5.000) |
| `ver_accettazioni` | Controllo, nota obbligatoria, utente, data: una sola per controllo |

Nessuna funzione del programma modifica o cancella queste righe.

**Coda "da attribuire"** (dalla versione 328)

Le righe di costo e ricavo delle registrazioni Odoo non nate dal gestionale (`x_gest_testa_id` vuoto) arrivano a ogni sincronizzazione, dalla data di avvio, leggendo le registrazioni cambiate dall'ultimo giro (`write_date`). Conti considerati: tipi Odoo `income`, `income_other`, `expense`, `expense_depreciation`, `expense_direct_cost`. Importo con segno: costo = dare − avere, ricavo = avere − dare.

| Tabella | Colonne principali | Regole |
| --- | --- | --- |
| `ol_movimenti` | database, id riga e registrazione Odoo, numero, tipo, data, stato in Odoo, partner (→ fornitore o cliente del gestionale), conto Odoo (→ `pdc`), descrizione, riferimento, natura, importo, stato, nota | Unica per database e riga Odoo. Stati: da attribuire, attribuito, da rivedere (cambiata in Odoo dopo l'attribuzione), escluso (nota obbligatoria). Nessuna riga si cancella. |
| `ol_attribuzioni` | riga Odoo, divisione, voce `an_vds`, centro `an_cdc`, importo, origine della proposta, chi e quando, sostituita il/da | Le righe in vigore sommano l'importo al centesimo; quelle sostituite restano come storico. |
| `an_conti_vds` | divisione, conto generale, voce di analitica | Voce proposta per il conto (si impara confermando con "ricorda"). |
| `an_teste` (tipo `odoo`) | `ol_movimento_id`, divisione | Una testata di analitica per riga Odoo e divisione; le righe di analitica seguono le attribuzioni (mese chiuso → rettifica nel primo mese aperto). |

Proposta, sempre da confermare: ultima attribuzione dello stesso fornitore o cliente sullo stesso conto; voce ricordata per il conto generale; targa di un mezzo o codice di un cantiere scritti nel testo. Le divisioni senza piano delle voci (oggi il Facility) tengono l'attribuzione ma non scrivono ancora l'analitica.

## Stato dei lavori e prime differenze trovate

Due rilasci sono in produzione: la versione 325 (tabelle di conversione e verifica della migrazione) e la versione 326 (tipi di fattura di Project). Nella prova una fattura VI è arrivata in Odoo demo come bozza nel registro Vendite con il tipo VI nel campo \`x\_gest\_tipo\`. Le tabelle di conversione contengono già 3.070 abbinamenti verso Project e 2.448 verso Odoo, presi dalla migrazione di prova; il collegamento con Odoo le usa per clienti, fornitori, IVA e pagamenti.

| Fase | Contenuto | Stato |
| --- | --- | --- |
| 1 | Tabelle di conversione, verifica della migrazione | Fatto (v325) |
| 2a | 15 tipi di fattura, conversione tipo → registro IVA, `x_gest_tipo`, note di credito come rimborsi in Odoo | Fatto (v326) |
| 2b | Divisione in Odoo (`x_gest_divisione`), quote per riga di scadenze e pagamenti, controlli quotidiani da Odoo al gestionale | Fatto (v327) |
| 3a | Coda "da attribuire" con proposta e assegnazione analitica | Fatto (v328) |
| 3b | Note di credito legate alla fattura (Storna nel gestionale, collegamento automatico da Odoo), evasione libera come parametro del tipo | Fatto (v329) |
| 3c | Prima nota: note spese per dipendente e mese (fatto, v330); carburanti; Telepass e pedaggi quando arrivano gli esempi dei file | In corso |
| 3d | Nota di credito proposta sulla non conformità o sul reso aperto dello stesso fornitore | Da fare |
| 4 | Controlli mancanti (partite aperte, documenti inviati, IVA del periodo), passaggio al 1/1/2027 | Da fare |

Prime differenze trovate dai controlli sulla copia dei dati di produzione:

- 5 fornitori presenti in Project non sono ancora nel gestionale.
- 18 campi diversi tra Project e gestionale (per esempio 3 IBAN di fornitori e un indirizzo).
- 105 riferimenti a codici che il gestionale non ha (per esempio il pagamento B00D usato da diversi clienti).
- Nella migrazione di prova 15 record di Odoo raccolgono più codici di Project. Tra questi i codici IVA 023 (reverse charge 22% indetraibile 100%) e 02A (reverse charge 22% detraibile) sono sulla stessa imposta di Odoo: va corretto, perché l'indetraibilità cambia il calcolo. Gli altri sono codici di vendita in inversione contabile e di esclusione art. 15 con nature diverse, e alcuni clienti doppi.

## Punti aperti per i consulenti

- [ ] Numerazione VE e VF nel registro IVA unico (da capire con il commercialista): serie separate o numerazione unica dal 2027.
- [ ] Bilancio di verifica con saldo iniziale uguale al finale: causa e correzione.
- [ ] Classificazione dei conti migrati nei report italiani (stato patrimoniale, conto economico).
- [ ] Cespiti: importazione con valore storico, fondo e metodo; conformità del registro dei beni ammortizzabili.
- [ ] Partitario: varianti di stampa e filtri.
- [ ] Proposta dell'IBAN del fornitore nei pagamenti.
- [ ] Ritenute d'acconto: chi genera la scrittura e flusso dal pagamento al versamento F24.
- [ ] Paghe e contributi: forma della scrittura da generare dalla contabilità del consulente paghe.
- [ ] Apertura al 1/1/2027: saldi e partite aperte, chi li carica e in che formato.
- [ ] IGSA FM come seconda azienda in Odoo.
- [ ] Incidente SDI nel database demo: causa, chiusura della fattura inviata, protezione delle copie di prova.
- [ ] Durata del supporto a `/jsonrpc` e passaggio alla nuova API.
- [ ] Funzioni che dipendono dall'edizione (Enterprise o Community).
- [ ] Codici IVA di Project sulla stessa imposta di Odoo (023 e 02A, inversioni contabili, esclusioni art. 15): creare imposte distinte in Odoo o unire i codici.
- [ ] Numero di aziende in Odoo: quante ne comprende il piano attuale (oggi IGSA srl; IGSA FM da aggiungere) e come si configura la multi-azienda, con costi e limiti.
- [ ] Campo divisione su registrazioni e righe: va bene un campo informativo o i consulenti suggeriscono un'altra soluzione standard (per esempio un tag analitico)?
- [ ] Telepass e pedaggi: IGSA invia esempi dei file ricevuti; i consulenti indicano conti, giornale e trattamento IVA delle registrazioni.
