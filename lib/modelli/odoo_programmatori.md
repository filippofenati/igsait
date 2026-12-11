# Come il gestionale porta i dati da Project a Odoo

Guida per i programmatori e per chi deve spiegarla. Scritta l'11/12/2026 (gestionale v339, aggiornata alla v341). Descrive il codice com'è: ogni nome di file, tabella e funzione si trova nei sorgenti allegati.

## 1. In breve

- Non c'è un programma a parte e nessuno script lanciato a mano su un PC. La migrazione è **codice PHP dentro il gestionale**, sul server igsait.com, e parte da pulsanti della pagina Amministrazione › Collegamento Odoo (solo amministratori).
- Non c'è un collegamento diretto Project → Odoo. I dati passano **sempre dal gestionale**: Project → agente → copia nel gestionale → Odoo.
- Su Odoo si scrive solo con l'**interfaccia ufficiale** (API esterna JSON-RPC su HTTPS), con utente e chiave API. Nessun accesso diretto al database di Odoo, nessun modulo installato in Odoo.
- Ogni passaggio è **ripetibile**: il gestionale ricorda cosa ha già creato in Odoo e non crea doppioni.
- Il codice è su GitHub (repository `igsait`, cartella `lib/`). Le versioni sono etichettate: la migrazione nasce con la v258, il collegamento operativo con la v318.

## 2. Il percorso dei dati

```
Project (archivi .dbf, sola lettura)
   │  agente Python sul PC GSABANB003 (prj_agente.py), ogni 15 minuti
   ▼  HTTPS verso il gestionale, solo righe nuove, cambiate o eliminate
Gestionale – tabella prj_rec (copia fedele di Project, una riga per record, con il suo ID)
   │
   ├─► A) MIGRAZIONE (lib/odoomig.php)  ──JSON-RPC──►  Odoo «igsa-srl-prova»  (database della migrazione)
   │        storico contabile 2026: conti, IVA, clienti e fornitori, prima nota, fatture, partite
   │
   └─► B) COLLEGAMENTO OPERATIVO (lib/odoolink.php …)  ──JSON-RPC──►  Odoo «igsa-srl-demo» (ambiente di prova)
            lavoro di tutti i giorni: documenti del gestionale → bozze in Odoo, ritorno di stato e pagamenti
```

I database Odoo sono tre, ognuno con il suo ruolo:

| Database Odoo | A cosa serve | Chi ci scrive |
|---|---|---|
| `igsa-srl` | Odoo vero (produzione) | Nessuno, per ora. Il collegamento operativo è spento (impostazione `ol_attivo`). |
| `igsa-srl-prova` | Prima migrazione di prova dello storico di Project (Odoo Online) | Solo `lib/odoomig.php` |
| database su `igsa-dev.qtnova.it` | Migrazioni di prova dalla v341 (Odoo Community con moduli OCA, server di Qtnova) | Solo `lib/odoomig.php` |
| `igsa-srl-demo` | Copia di `igsa-srl-prova` per la formazione e le prove | Solo l'ambiente di prova del gestionale |

## 3. Primo tratto: da Project al gestionale

**Cosa:** `lib/modelli/prj_agente.py` (Python), installato in `C:\IGSA\AgenteProject` sul PC GSABANB003 come operazione pianificata di Windows.

**Come funziona:**
- Legge gli archivi `.dbf` di Project **in sola lettura** (libreria `dbfread`). Non apre mai Project in scrittura.
- Per ogni riga calcola un'impronta (hash) e manda al gestionale solo le righe nuove, cambiate o eliminate, a lotti compressi.
- Si autentica con un codice personale (`X-Token`), che sta nel file di configurazione dell'agente e mai nel codice. Nel gestionale c'è solo la sua impronta, più una copia cifrata.
- Il gestionale gli dice quali tabelle leggere, con quali campi e da quale data (le «proiezioni»: per la migrazione, la prima nota dal 1/1/2026).
- Dalla versione 1.8.1 legge anche i file che contengono un carattere di fine file a metà, dove la libreria standard si fermava.

**Dove arrivano i dati:** `lib/prjsync.php`, tabelle:
- `prj_rec`: copia fedele. Chiave primaria (`tabella`, `chiave`), dove chiave è l'ID di Project; poi `hash` e `dati` (il record in JSON). Una riga eliminata in Project non si cancella: si segna in `eliminato`.
- `prj_sync_tab`: elenco delle tabelle da allineare.
- `prj_sync_log`: registro dei giri.

Perché una copia e non una lettura diretta: Project si legge una volta sola, da un solo programma. Tutto il resto lavora sulla copia e si può rifare senza toccare Project.

## 4. Parte A: la migrazione contabile (`lib/odoomig.php`)

### 4.1 Le tabelle di corrispondenza (decisioni dell'amministrazione)

Prima di scrivere in Odoo, il gestionale propone per ogni codice di Project il corrispondente in Odoo, con **regole fisse, senza intelligenza artificiale**. L'amministrazione conferma, corregge o rimanda.

| Tipo | Esempio di regola |
|---|---|
| Piano dei conti | Si tengono codice e descrizione di Project. Il tipo di conto Odoo viene dal mastro. I conti clienti e fornitori diventano partitari. |
| Codici IVA | Imposta di vendita e d'acquisto con la stessa aliquota e natura della fattura elettronica |
| Registri IVA | Vendite, acquisti, liquidazione, sezionali |
| Pagamenti | Rate e giorni presi dai dati di Project |
| Clienti e fornitori | Uniti per partita IVA o codice fiscale, con controlli su P. IVA, indirizzo, PEC e codice destinatario |

**Le decisioni non contengono mai numeri interni di Odoo** (v341). Tengono solo chiavi stabili: codice del conto di Odoo, nome e uso (vendite/acquisti) dell'imposta, codice del giornale. Anche i giornali delle scritture di prima nota e dell'apertura sono decisioni (righe `_PN` e `_APE` dei registri), non codici fissi nel programma (v343). Il numero interno si cerca nel database di destinazione al momento di scrivere. Così le stesse decisioni valgono per ogni migrazione di prova e per quella definitiva, su qualsiasi database.

Le decisioni stanno in `odoo_mig_mappa` (azienda, tipo, codice di Project, decisione, stato `confermata` o `da_decidere`). Si salva **solo la decisione**: le proposte si ricalcolano ogni volta dalla copia di Project, così non ci sono dati duplicati.

### 4.2 Le fasi

Ogni fase è un pulsante. Si lancia con `om_esegui(azienda, fase)` e lavora a blocchi (300 elementi per volta, 150 per le fatture: si preme di nuovo finché non resta nulla), per stare nei tempi del server e nei limiti di Odoo Online.

| # | Fase | Cosa crea in Odoo |
|---|---|---|
| 1 | `conti` | Piano dei conti (837 conti) |
| 2 | `imposte` | Imposte collegate, attivate o create (79), comprese le indetraibili |
| 3 | `giornali` | Registri (9) |
| 4 | `pagamenti` | Termini di pagamento (69) |
| 5 | `soggetti` | Clienti e fornitori (1.489 codici di Project) |
| 6 | `movimenti` | Prima nota 2026: una scrittura per registrazione, riga per riga (conto, cliente o fornitore, dare, avere). L'apertura va in un solo giornale «Apertura dei conti». |
| 7 | `pulizia` | Ripara dopo un giro interrotto: fatture senza corrispondenza, scritture sparite |
| 8 | `apertura_partite` | Il saldo iniziale di ogni cliente e fornitore diviso per fattura aperta, solo se lo scadenzario dà lo stesso saldo |
| 9 | `abbinamenti` | Fatture e pagamenti della stessa partita di Project abbinati in Odoo |
| 10 | `imposte_conti` | Le imposte di Odoo registrano sugli stessi conti IVA di Project |
| 11 | `fatture` | Le registrazioni di fattura diventano vere fatture Odoo con l'IVA, **solo se** Odoo dà gli stessi importi di Project conto per conto; altrimenti resta la scrittura e va nell'elenco da vedere |

Risultato della prova (v260–v262): 15.254 scritture e 6.816 fatture. Saldi uguali a Project su tutti i conti.

### 4.3 Il registro di ciò che è stato creato (rende tutto ripetibile)

Tabella `odoo_mig_rif`: database Odoo, tipo, codice di Project, ID in Odoo. Ogni volta che il gestionale crea qualcosa in Odoo ne scrive l'ID (`om_rif_salva`). Al giro successivo lo trova (`om_rif`) e salta ciò che esiste già. Per questo una fase si può rilanciare, anche dopo un'interruzione, senza doppioni.

### 4.4 La destinazione è un parametro

Impostazioni (pagina Collegamento Odoo › Impostazioni › ③ Odoo della migrazione; dalla v342 i tre collegamenti, vero, dimostrativo e migrazione, sono tutti in «Impostazioni»): `odoo_mig_url` (qualsiasi server Odoo in https), `odoo_mig_db`, `odoo_mig_utente`, `odoo_mig_chiave` (cifrata). Sono separate dal collegamento normale e dal database dimostrativo. Cambiare destinazione non tocca le decisioni; il registro `odoo_mig_rif` riparte vuoto per il nuovo database e quello del vecchio resta.

### 4.5 Le protezioni

- `om_controlla()`, pulsante «Controlla il database», **solo lettura**: versione di Odoo, accesso, aziende (una sola, in euro), moduli installati, presenza di ogni campo usato dalla migrazione (`OM_CAMPI`), piano dei conti e imposte di partenza, registrazioni già presenti, server di posta, canali SDI. Ogni voce è ok, avviso o blocco.
- `om_db_scrittura()`: prima di ogni fase che scrive controlla che la destinazione **non sia** il collegamento normale né il database dimostrativo, e che ci sia un controllo **riuscito** per lo stesso indirizzo, database e utente. Altrimenti rifiuta.
- Tutte le chiamate della migrazione partono con le notifiche di Odoo spente (contesto `tracking_disable`, `mail_notrack`, `mail_create_nolog`…): nessuna email, nessun messaggio nel registro dei documenti.
- La fase `pulizia` toglie solo registrazioni nate dalla migrazione (riferimento o origine «Project …»): quelle messe da altri nel database restano.
- Solo amministratori (`richiedi_amministratore`). Ogni esecuzione è scritta nel registro delle attività (`registra`).
- La migrazione non tocca lo SDI.

## 5. Parte B: il collegamento operativo (ambiente di prova)

Non è la migrazione dello storico: è il funzionamento di tutti i giorni, provato sul database `igsa-srl-demo`.

| File | Cosa fa |
|---|---|
| `lib/odoolink.php` | Le pro forma attive (FT) e passive (FF) diventano bozze di fattura in Odoo, con l'ID del documento e di ogni riga del gestionale (campi `x_gest_*` aggiunti in Odoo). Ogni 15 minuti ritorno di numero fiscale, stato, SDI, scadenze, incassi e pagamenti. |
| `lib/conversioni.php` | Tabelle di conversione gestionale ↔ Project e gestionale ↔ Odoo (`cv_conti`, `cv_iva`, `cv_clienti`…). Un abbinamento superato non si cancella: si chiude con una data. |
| `lib/olmovimenti.php` | Le registrazioni fatte direttamente in Odoo arrivano nel gestionale per l'attribuzione all'analitica |
| `lib/olprimanota.php` | Prima nota verso Odoo (note spese per dipendente e mese), in bozza |

**Protezioni:**
- `ol_target()` decide dove scrivere. Nell'ambiente di prova usa solo il database dimostrativo e rifiuta se coincide con quello vero. In produzione il collegamento resta spento finché l'amministratore non lo attiva.
- Le bozze in Odoo le conferma l'amministrazione. Dopo l'incidente del 10/12 l'invio allo SDI dal database demo è escluso: qualsiasi operazione SDI richiede un via esplicito.

## 6. Il «motore» comune: come si parla con Odoo (`lib/odoo.php`)

Tre funzioni, circa 40 righe:
- `odoo_rpc()`: manda la richiesta HTTPS a `{indirizzo}/jsonrpc`. Se Odoo risponde «troppe richieste» (HTTP 429) aspetta e riprova, fino a 6 volte.
- `odoo_uid()`: accesso con email dell'utente e chiave API.
- `odoo_exec(modello, metodo, …)`: chiama un metodo di Odoo, per esempio `account.move` / `create`.

Esempio reale, da `odoomig.php`, fase `movimenti`: crea le scritture e le registra.
```php
$ids = odoo_exec('account.move', 'create', [array_column($coda, 'v')]);
odoo_exec('account.move', 'action_post', [$ids]);
```

**La chiave API** non è mai nel codice. È nelle impostazioni del gestionale, cifrata (`odoo_chiave`, decifrata solo al momento con `posta_decifra`). Per il database demo è nella configurazione dell'ambiente di prova.

## 7. Dove sta e dove gira

| Cosa | Dove sta | Dove gira | Chi lo avvia |
|---|---|---|---|
| Agente Project | `lib/modelli/prj_agente.py` (GitHub) e `C:\IGSA\AgenteProject` | PC GSABANB003 | Operazione pianificata di Windows, ogni 15 minuti |
| Copia di Project | Tabelle `prj_*` nel database del gestionale | Server igsait.com | L'agente |
| Migrazione | `lib/odoomig.php` + `lib/odoo.php` | Server igsait.com (PHP) | Amministratore, con i pulsanti della pagina Collegamento Odoo |
| Collegamento operativo | `lib/odoolink.php` e collegati | Server igsait.com, ambiente di prova | Pulsanti nei documenti e giro automatico ogni 15 minuti |
| Strumenti di prova di Claude | Area di lavoro di Claude (non sul server) | Fuori dal gestionale | Claude, solo per i test: chiamano le stesse funzioni attraverso l'aggiornamento protetto del server (`aggiorna.php`, azioni `om_esegui` e `ol_prova`) e non contengono logica propria |

Il codice si pubblica sul server con l'aggiornamento protetto (`aggiorna.php`). Prima di ogni pubblicazione si fa la copia di sicurezza del database e dei file, e si verifica che i file arrivati siano identici (impronta SHA-1).

## 8. Domande che faranno i programmatori

- **Perché non un ETL o uno script esterno?** Perché le decisioni (corrispondenze, eccezioni) devono restare nel gestionale, visibili e modificabili dall'amministrazione, e la migrazione deve potersi ripetere. Un solo posto per il codice e per i dati.
- **Come si cambia il database di destinazione?** Si scrivono indirizzo, database, utente e chiave nella pagina, si preme «Controlla il database» e, se è verde, si rilanciano le fasi. Nessuna modifica al codice.
- **Come si evitano i doppioni?** Con `odoo_mig_rif` (migrazione) e con le tabelle di conversione e i campi `x_gest_*` in Odoo (collegamento operativo).
- **Come si controlla che sia giusto?** Con le quadrature conto per conto contro i saldi ufficiali di Project (`om_quadrature`). Le fatture sostituiscono le scritture solo se gli importi coincidono.
- **Cosa succede se si interrompe?** Si rilancia la fase: riparte da dove era. La fase `pulizia` sistema i casi a metà.
- **Si può puntare all'Odoo vero?** Non per errore: due controlli lo rifiutano (`om_db_scrittura` e `ol_target`). Per il passaggio definitivo serve una decisione esplicita.
- **Si modifica Odoo?** Solo con l'API: il collegamento operativo aggiunge campi `x_gest_*` e una vista. Nessun modulo personalizzato, nessun accesso al database di Odoo.

## 9. File allegati

Il pacchetto scaricabile dalla pagina contiene questa guida e i sorgenti citati:
- `lib/odoo.php`
- `lib/odoomig.php`
- `lib/odoolink.php`
- `lib/conversioni.php`
- `lib/olmovimenti.php`
- `lib/olprimanota.php`
- `lib/prjsync.php`
- `lib/modelli/prj_agente.py`

Non contiene configurazioni, chiavi o dati.
