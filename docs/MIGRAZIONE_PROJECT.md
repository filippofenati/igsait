# Migrazione da Project Edilizia e collegamento con Odoo

Obiettivo di Filippo: il programma gestisce l'operatività e tutte le anagrafiche e prepara i documenti di ricavo e costo. Odoo (igsa-srl.odoo.com) registra i documenti e fa gli adempimenti contabili e fiscali.

Le fasi sono tre:
1. Project → programma.
2. Anagrafiche e documenti contabili/fiscali → Odoo.
3. Scambio continuo programma ↔ Odoo.

Ogni passaggio è parametrizzato con «corse» numerate, di prova o definitive, che si possono ripetere.

Spiegazione per i programmatori (percorso dei dati, file, protezioni): [lib/modelli/odoo_programmatori.md](../lib/modelli/odoo_programmatori.md), anche dal pulsante «📘 Come funziona» in Amministrazione › Collegamento Odoo (v339).

## Strategia (03/12/2026)

Indicazione di Filippo: prima di tutto l'integrazione **Project → programma**, con un meccanismo strutturato e continuo, non una copia una tantum.
- Nel programma devono esserci tutti i dati che servono a Odoo: clienti e fornitori completi, piano dei conti, voci di spesa, cantieri e ogni anagrafica.
- Il programma non fa adempimenti contabili e fiscali (solo il magazzino, da definire): fatture del ciclo attivo e passivo in Odoo.
- Da Odoo tornano al programma la conciliazione con la fattura del fornitore arrivata dallo SdI e le informazioni su pagamenti e incassi.

## Collegamento continuo Project → programma (v158)

```
Project (J:\Ditte\IGSA, .dbf)  --sola lettura-->  agente (PC/server in ufficio, ogni 15 min)  --HTTPS, solo differenze-->  programma: prj_rec (copia fedele)  --corse-->  anagrafiche e documenti  -->  Odoo
```
- **Agente** (`lib/modelli/prj_agente.py`, Python portatile + libreria dbfread): legge l'intestazione di tutti i `.dbf`, manda l'inventario, e per le tabelle attive e cambiate (data o dimensione del file) legge le righe, calcola l'impronta di ogni riga e manda solo nuove, cambiate ed eliminate, a lotti compressi. Tiene lo stato in `stato/`; se lo perde o non torna il conteggio, si riallinea con le chiavi del programma.
- **Installazione** (`lib/modelli/prj_installa.ps1`): copia in C:\IGSA\AgenteProject, scarica Python portatile da python.org, usa il percorso di rete al posto dell'unità J:, prima prova, operazione pianificata «IGSA Agente Project» ogni 15 minuti con l'utente che vede la cartella.
- **Programma**: API `prjc_sync` (codice dedicato `X-Token`, impronta e copia cifrata nelle impostazioni, mai nel codice); tabelle `prj_sync_tab` (elenco delle tabelle: attiva, chiave, righe, errori), `prj_rec` (una riga per record: tabella, chiave, impronta, dati JSON, eliminato), `prj_sync_log` (giri). Pagina Amministrazione → «Collegamento Project»: scarica l'agente, stato, tabelle da allineare e chiavi, dati di ogni tabella con ricerca, giri.
- **Tabelle allineate di base**: tutte quelle sotto 5 MB più anagrafe, destinaz, conti, canvds, cdcedili, magart, mezzi, dipendenti, costi, pagament, aliquote, banclist, banche. Movimenti e documenti grandi (canrighe, docrig, doctes, righe, teste, scadenze, magmov…) si accendono dalla pagina.
- **Chiave** delle righe: indicata nella pagina, altrimenti ID o CODICE se unici, altrimenti l'impronta della riga (destinaz: CODICECF,CODICEDES).
- **Prossimi passi**: corse dalla copia alle anagrafiche del programma (clienti e fornitori completi per Odoo, piano dei conti, VDS, cantieri…), poi Odoo.

## Cantieri: 4 livelli di Project → AQ, attuativi, ODL, cantieri (03/12/2026)

Indicazione di Filippo: nel programma il cantiere è solo il 4° livello; gli altri livelli sono anagrafiche a parte. Si mantiene la corrispondenza:

| Livello Project (cdcedili, codice di 12 cifre) | Forma del codice | Anagrafica del programma |
|---|---|---|
| 1° | `001000000000` | accordo quadro (`str_accordi_quadro`) |
| 2° | `001002000000` | attuativo (`str_attuativi`, collegato all'AQ) |
| 3° | `001002003000` | ODL (`str_odl`, collegato all'attuativo) |
| 4° | `001002003001` | cantiere (`cantieri`, collegato a ODL, attuativo e AQ) |

Il codice Project resta il riferimento in tutte e quattro le anagrafiche; AQ, attuativi e ODL creati solo nel programma (senza livello in Project) restano del programma.

## Più agenti

L'agente si installa su più computer (es. PC della control room sempre acceso e portatile di Filippo). Uno è il principale; gli altri fanno il giro solo se il principale non l'ha fatto entro 30 minuti. Un giro alla volta.

## Registro e anomalie

Ogni acquisizione resta archiviata nel programma (Amministrazione → Collegamento Project → Registro): giro (quando, origine, chi l'ha chiesto, agente, indirizzo), dettaglio per tabella (righe lette, nuove, cambiate, eliminate, righe nella copia, durata, esito) e registro dell'agente. Le anomalie (errori, conteggi che non tornano, eliminazioni massive, tabelle sparite o illeggibili, accessi rifiutati, giri mancati o interrotti, richieste non eseguite, agente fermo) si segnano come viste e gli errori arrivano agli amministratori nelle notifiche. Esportazione in Excel.

## Fonte: Project Edilizia (J:\Ditte\IGSA)

Archivio Visual FoxPro (`.dbf` con memo `.fpt` e indici `.cdx`):
- 432 tabelle;
- circa 1,6 GB di dati più 1,2 GB di memo.

Si legge in sola lettura, copiando i file nell'ambiente di lavoro.

### Anagrafiche e tabelle (già lette, 02/12/2026)

| Tabella Project | Record | Contenuto | Destinazione nel programma | Destinazione Odoo |
|---|---|---|---|---|
| anagrafe | 1.791 | clienti (codice C…, 117) e fornitori (F…, 1.674); P.IVA, CF, indirizzi, PEC (319), codice destinatario / ufficio PA (97), banca d'appoggio, pagamento, aliquota IVA, dati DURC/INAIL/INPS/CCIAA | `clienti`, `fornitori` (il codice Project resta come riferimento) | `res.partner` (cliente e/o fornitore; 33 sono sia l'uno sia l'altro) |
| destinaz | 222 | destinazioni / sedi dei clienti, con cantiere, CIG/CUP, ufficio PA | `destinazioni` / cantiere | `res.partner` figlio (indirizzo di consegna) |
| banclist, banche | 158, 12 | conti bancari dei clienti/fornitori; banche della ditta | IBAN del fornitore | `res.partner.bank`, `account.journal` (banca) |
| dipendenti | 1.151 | 553 attivi; **data di assunzione (1.147) e di licenziamento (950)**, tempo determinato e scadenza, qualifica, livello, contratto, taglie, IBAN | `dipendenti` + documenti del contratto (lo stato si calcola dalle date: v146–v147) | `hr.employee` (solo se si usa il modulo Dipendenti) |
| mezzi | 657 | mezzi e attrezzature con costo orario, telaio, targa, dati tecnici | `mezzi`, `attrezzature` (470 già collegati per codice) | cespiti (`account.asset`) solo se servono |
| magart | 20.621 | articoli (11.390 movimentati dal 2024) con UM, IVA, contropartite di acquisto/vendita | `articoli` (oggi 20) | `product.product` |
| conti | 1.124 | piano dei conti (474 patrimoniali, 631 economici) | — | `account.account` (da riconciliare con il piano dei conti italiano di Odoo) |
| aliquote | 64 | codici IVA con natura (N1…N7), split payment, esigibilità | IVA delle righe dei documenti | `account.tax` |
| pagament | 75 | condizioni di pagamento (rate, fine mese, codici PA MP..) | pagamento del cliente/fornitore | `account.payment.term` |
| causali, registri, eserc | 75, 9, 22 | causali contabili, registri IVA, esercizi | — | giornali (`account.journal`) |
| canvds, costi, tipilav, CDCESUB, u_odl | 785, 5.528, 40, 123, 2.615 | voci di spesa e costi orari, tipi di lavorazione, sotto-cantieri, ODL | analitica, costi orari, ODL | conti analitici (`account.analytic.account`) |
| cspana | 292 | cespiti | — | `account.asset` |
| fe_fatture | 1.125 | stato delle fatture elettroniche inviate (SdI) | — | riferimento per lo storico |

### Archivi grandi (ancora da copiare: troppo lenti attraverso la VPN)

| Tabella | Dimensione | Contenuto probabile |
|---|---|---|
| cdcedili | 49 MB | **cantieri** (centri di costo edili) |
| doctes / docrig | 93 / 208 MB | **documenti** di vendita e acquisto (testate / righe) |
| canteste / canrighe | 120 / 412 MB | rapportini / movimenti dei cantieri |
| teste / righe | 29 / 95 MB (+191 MB memo) | prima nota contabile |
| scadenze | 37 MB | scadenzario clienti/fornitori |
| doctran | 19 MB | collegamenti tra documenti (evasioni) |
| manmov, mezmov, magmov | 64, 29, 51 MB | ore manodopera, ore mezzi, movimenti di magazzino |

## Primi riscontri con i dati del programma

- **Clienti:** tutti i clienti del programma si ritrovano in Project per P.IVA o codice fiscale. Le strutture territoriali ANAS hanno la stessa P.IVA dell'ANAS: in Project è un solo cliente, nel programma più clienti (da decidere come trattarle verso Odoo).
- **Fornitori:** nel programma sono 0, in Project 1.674.
- **P.IVA ripetute:** in Project 43 P.IVA compaiono più volte (stessa ditta come cliente e fornitore, o doppioni).
- **Dipendenti:** dei 480 dipendenti del programma, 454 si collegano per codice Project o codice fiscale. Le date di assunzione e licenziamento di Project alimentano lo stato (v146–v147).
- **Mezzi:** 470 dei 511 mezzi del programma hanno il codice Project.

## Come funzioneranno le importazioni («corse»)

1. Copia dei file Project → tabelle di appoggio nell'ambiente di lavoro (database `project_stage`).
2. Corrispondenze per ogni archivio (campo Project → campo del programma, con le regole di conversione), salvate e approvate da Filippo prima della prima corsa.
3. **Corsa di prova:** rapporto con nuovi, aggiornati, scartati con il motivo e doppioni. Nulla viene scritto senza conferma. Le corse si possono ripetere: il codice Project resta come chiave, quindi una nuova corsa aggiorna senza duplicare.
4. **Corsa definitiva:** solo dopo le prove; ogni corsa è registrata (data, archivio, numeri) e una corsa di prova si può annullare.
5. Verso Odoo stesso schema: ogni record inviato porta l'identificativo del programma (external id), prima su un database Odoo di prova. Collegamento con l'API JSON-2 e una chiave di un utente dedicato. L'accesso API richiede il piano Odoo «Custom».

## Esportazione dei documenti verso Project: requisiti di Filippo (07/12/2026)

Da rispettare quando arriverà il tracciato di importazione di Project («Da verificare»):
- Testate e righe passate a Project portano il loro id del gestionale (`md_teste.id`, `md_righe.id`). Dalla v219 gli id delle righe restano gli stessi quando il documento si modifica. Servono per la **quadratura** gestionale ↔ Project e per trovare quello che è registrato in Project ma non nel gestionale.
- Sulle testate e sulle righe ci sono tutti i dati che servono a Project per fatturare e registrare: cliente/fornitore, pagamento, banca, aliquota IVA, conto, VdS e centro di costo di Project, cantiere, competenza.
- Project deve restituire numero fiscale e stato SDI e **le scadenze pagate e non pagate**, per avere incassi e pagamenti nel gestionale.
- VdS e centri di costo di Project sono distinti da quelli dell'analitica del gestionale (`an_vds`, `an_cdc`, v218).

## Decisioni da prendere

- Fornitori e articoli: tutti, o solo quelli usati negli ultimi N anni (11.390 articoli movimentati dal 2024 su 20.621)?
- Documenti: da quale anno; solo aperti o anche lo storico.
- IGSA FM: dove sono i suoi dati in Project (altra cartella in J:\Ditte?).
- Piano dei conti: quello di Project o il piano italiano standard di Odoo con una tabella di corrispondenza.
