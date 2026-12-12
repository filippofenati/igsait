# Gestionale IGSA: requisiti per l'uso professionale e priorità

Dec 11, 2026 · @filippo

## Sintesi

Il gestionale è completo nelle funzioni e curato nell'integrità dei dati, ma non è ancora pronto per 30 utenti in ufficio e 500 sull'app. I punti deboli riguardano la continuità del servizio, non le funzioni: salvataggi, prove, rilasci, server, sicurezza, privacy, assistenza e prestazioni.

La partenza va fatta per gradi: prima l'ufficio e una squadra pilota di 30–50 persone sull'app, poi tutti, solo dopo aver chiuso le priorità bloccanti.

Punti di forza già presenti:

- vincoli tra le tabelle, nulla di collegato si cancella, storico delle modifiche, registro delle azioni, 106 controlli di integrità;
- password cifrate, accesso con codice via email, protezioni contro attacchi comuni, chiavi esterne cifrate, copie del database cifrate;
- ambiente di prova separato, versioni su GitHub con resoconti e documentazione;
- app che lavora senza rete.

## Priorità bloccanti prima della partenza con tutti

Senza questi sei punti la partenza con 530 utenti espone a perdita di dati, fermi o contestazioni.

| # | Azione | Chi | Quando |
| --- | --- | --- | --- |
| 1 | Copie automatiche ogni notte del database e degli allegati, conservate fuori da Hostinger, più una prova di ripristino completa | Filippo (dischi e organizzazione), Claude (copia automatica e prova di ripristino) | Subito |
| 2 | Prova di carico con 100, 300 e 500 utenti simulati; alleggerimento dell'aggiornamento ogni 2 minuti dell'app; scelta del server | Filippo e Claude | Dopo la migrazione su Odoo |
| 3 | Verifica di sicurezza: prima una simulazione interna, poi un test di penetrazione esterno; chiave di aggiornamento limitata | Claude (simulazione e correzioni), ditta esterna (test) | A sviluppi principali finiti |
| 4 | Privacy e articolo 4 dello Statuto dei lavoratori: valutazione d'impatto, informative, accordo sindacale o autorizzazione dell'Ispettorato, contratti con i fornitori | Filippo con DPO o consulente del lavoro | Prima della partenza dell'app per tutti |
| 5 | Regole di rilascio e avvisi automatici sul funzionamento del programma | Filippo (regole), Claude (avvisi) | Prima della partenza |
| 6 | Partenza graduale: ufficio e squadra pilota di 30–50 persone, poi tutti | Filippo | Dopo i punti 1–5 |

## Priorità entro tre mesi dalla partenza

| # | Azione | Chi |
| --- | --- | --- |
| 1 | Prove automatiche sui percorsi critici (timbrature e ore, prestazioni, documenti e fatture, magazzino, accessi e permessi), da far girare prima di ogni rilascio | Claude |
| 2 | Revisione del codice da parte di uno sviluppatore esterno, che diventi il riferimento tecnico dell'azienda | Filippo (scelta), sviluppatore esterno |
| 3 | Riordino graduale dei file più grandi (api.php, assets/app.js) in moduli per area | Claude, con la revisione dello sviluppatore esterno |
| 4 | Assistenza a due livelli: referenti interni con le domande frequenti, secondo livello per i problemi veri | Filippo |

## Dettaglio per punto

### 1. Salvataggi e ripristino

Oggi le copie del database si fanno solo a richiesta (prima dei rilasci) e restano sullo stesso server Hostinger del programma; un ripristino completo non è mai stato provato.

I dischi rimovibili vanno bene come copia fuori sede, a quattro condizioni:

- **automatica, non a mano**: un PC o un NAS in ufficio scarica ogni notte la copia cifrata del database e degli allegati; il disco riceve la copia, nessuno deve ricordarsi di farla;
- **almeno due dischi a rotazione**, uno sempre fuori dall'ufficio (casa o altra sede), così un furto o un incendio non toglie tutto;
- **database e allegati** (documenti, foto, PDF), non solo il database;
- **prova di ripristino ogni mese** su un ambiente separato, con l'esito annotato.

Da decidere: quanti dati si possono perdere al massimo (con una copia per notte, fino a un giorno di lavoro) e in quanto tempo il programma deve tornare in funzione. Da verificare anche se il piano Hostinger include copie automatiche proprie.

### 2. Manutenibilità

Il codice è di circa 60.000 righe molto compresse: `api.php` ha 11.500 righe e 675 azioni in un unico smistamento, `assets/app.js` 14.000 righe, con oltre 800 righe da più di 400 caratteri. È nato in tre settimane con circa 380 salvataggi.

Filippo e Claude possono fare una revisione strutturata (codice inutilizzato, coerenza dei permessi, documentazione per area). Non è però una revisione indipendente: chi ha scritto il codice lo rilegge. Serve comunque uno sviluppatore esterno per qualche giornata, anche come riferimento tecnico se la sessione di sviluppo non è disponibile.

### 3. Prove automatiche e ritorno alla versione precedente

Le prove automatiche si possono fare internamente: Claude le scrive (simulazione del browser e dell'app sui percorsi critici, controlli sul database di prova) e le fa girare prima di ogni rilascio.

Tornare alla versione precedente risolve solo in parte:

- il **codice** si ripristina (copia dei file prima di ogni rilascio e versioni su GitHub);
- il **database** cambia solo in avanti: il codice vecchio su un database già aggiornato può non funzionare, e ripristinare il database vuol dire perdere quanto registrato dopo il rilascio.

Per questo il ritorno indietro è l'ultima risorsa: le prove prima del rilascio servono a non doverlo usare.

### 4. Regole di rilascio

- ogni modifica prima nell'ambiente di prova;
- rilascio solo in una fascia concordata, con la funzione di manutenzione e una copia del database subito prima;
- elenco di controlli dopo il rilascio (accesso, ore, prestazioni, documenti, app);
- nessun rilascio nei giorni di chiusura paghe e a fine mese;
- annotazione di ogni rilascio (già fatta nei resoconti).

### 5. Server

Il piano condiviso Hostinger limita le richieste contemporanee e non è controllabile. Le alternative sono i server virtuali (VPS) con risorse riservate. Prezzi indicativi per circa 4 vCPU e 8 GB di RAM, Iva esclusa, da verificare sui siti:

| Fornitore e piano | Risorse | Prezzo al mese | Sede dei server |
| --- | --- | --- | --- |
| [OVHcloud VPS-2](https://www.ssdnodes.com/learn/lang/it/vps-providers-in-italy-compared) | 4 vCPU, 8 GB, 75 GB NVMe | 7,21 € | Milano |
| [Hetzner CX33](https://www.ssdnodes.com/learn/lang/it/vps-providers-in-italy-compared) | 4 vCPU, 8 GB, 80 GB NVMe | 8,49 € (IPv4 a parte) | Germania o Finlandia |
| [Aruba VPS H.4-8](https://www.ssdnodes.com/learn/lang/it/vps-providers-in-italy-compared) | 4 vCPU, 8 GB, 80 GB SSD | 10,49 € | Italia |
| [Serverplan VPS 3](https://www.ssdnodes.com/learn/lang/it/vps-providers-in-italy-compared) | 4 vCPU, 8 GB, 200 GB NVMe | 15 € | Italia |
| [Hostinger KVM 4](https://www.hostinger.com/vps-hosting.md) | 4 vCPU, 16 GB, 200 GB NVMe | 12,99 $ in promozione, 28,99 $ al rinnovo | a scelta |

Sono server non gestiti: aggiornamenti del sistema, firewall, copie e controllo restano a carico vostro (o di Claude con un responsabile interno). Un VPS gestito dal fornitore costa di più, nell'ordine delle decine fino a circa 100 € al mese. La scelta si fa dopo la prova di carico; con dati dei dipendenti, un server in Italia o nell'Unione Europea semplifica la parte privacy.

### 6. Sicurezza

Una simulazione interna si può fare, solo sull'ambiente di prova:

- revisione del codice sui punti classici: accessi, permessi per azione e per azienda (nessun utente deve vedere dati di un'altra azienda), caricamento di file, iniezioni nel database, script nelle pagine;
- strumenti automatici di scansione contro l'ambiente di prova;
- prove manuali dei percorsi a rischio (utente senza permessi, sessione scaduta, telefono revocato).

Non sostituisce il test di penetrazione esterno, che va fatto da una ditta indipendente prima di aprire il programma a 500 persone.

Misure consigliate subito:

- chiave di aggiornamento remoto **spenta quando non si sviluppa** e con scadenza breve (24 ore invece di 14 giorni);
- accesso degli amministratori con codice da app di autenticazione invece che via email;
- revisione periodica degli utenti amministratori e dei telefoni registrati.

### 7. Privacy e articolo 4

A cura di Filippo con il DPO o il consulente del lavoro: valutazione d'impatto, informative, articolo 4 dello Statuto dei lavoratori per GPS e timbrature, contratti di trattamento dati con Hostinger, Qtnova e il fornitore dell'intelligenza artificiale.

### 8. Controllo del servizio e assistenza

- un servizio esterno che controlla ogni 1–5 minuti che il programma risponda e avvisa per email o SMS (ne esistono con piano gratuito);
- un'email automatica dal gestionale quando gli errori aumentano e quando la copia notturna non riesce;
- una revisione settimanale dei registri e delle segnalazioni;
- assistenza: un referente per area (ufficio, cantieri), un unico canale (il pulsante di segnalazione già presente), domande frequenti e manuali, un secondo livello per i problemi veri, orari chiari.

### 9. Prestazioni

Prova di carico dopo la migrazione su Odoo: 100, 300 e 500 utenti simulati nell'ambiente di prova, con tempi di risposta ed errori. Prima si alleggerisce l'aggiornamento ogni 2 minuti dell'app.

## Sequenza di lavoro

1. Migrazione di prova su Odoo (in corso).
2. Copie automatiche notturne su PC o NAS in ufficio e dischi a rotazione; prima prova di ripristino.
3. Prova di carico e scelta del server.
4. Fine degli sviluppi principali; revisione interna del codice e simulazione di sicurezza sull'ambiente di prova.
5. Test di penetrazione esterno e correzioni.
6. Privacy e articolo 4 chiusi; regole di rilascio e avvisi attivi.
7. Partenza con ufficio e squadra pilota, poi tutti.
8. Entro tre mesi: prove automatiche, revisione esterna del codice, riordino dei file più grandi.

Fonti dei prezzi: [confronto dei VPS in Italia di SSD Nodes](https://www.ssdnodes.com/learn/lang/it/vps-providers-in-italy-compared), [piani VPS di Hostinger](https://www.hostinger.com/vps-hosting.md).
