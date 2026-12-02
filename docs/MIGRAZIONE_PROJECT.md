# Migrazione da Project Edilizia e collegamento con Odoo

Obiettivo di Filippo: il programma gestisce l'operatività e tutte le anagrafiche e prepara i documenti di ricavo e costo. Odoo (igsa-srl.odoo.com) registra i documenti e fa gli adempimenti contabili e fiscali.

Le fasi sono tre:
1. Project → programma.
2. Anagrafiche e documenti contabili/fiscali → Odoo.
3. Scambio continuo programma ↔ Odoo.

Ogni passaggio è parametrizzato con «corse» numerate, di prova o definitive, che si possono ripetere.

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

## Decisioni da prendere

- Fornitori e articoli: tutti, o solo quelli usati negli ultimi N anni (11.390 articoli movimentati dal 2024 su 20.621)?
- Documenti: da quale anno; solo aperti o anche lo storico.
- IGSA FM: dove sono i suoi dati in Project (altra cartella in J:\Ditte?).
- Piano dei conti: quello di Project o il piano italiano standard di Odoo con una tabella di corrispondenza.
