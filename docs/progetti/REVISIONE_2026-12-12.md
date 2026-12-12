# Revisione del programma

Dec 12, 2026 · @filippo

## Metodo

Revisione da programmatore esterno su codice (api.php, i file di lib, app.js) e database (382 tabelle, 4.953 colonne, 871 chiavi esterne), sulla copia locale dei dati di produzione:

- colonne mai lette dal codice o sempre vuote;
- colonne di collegamento (\*\_id) senza chiave esterna e valori orfani;
- indici doppi e tabelle senza chiave primaria (nessuna);
- funzioni mai chiamate e nomi doppi nel JavaScript;
- apertura di tutte le 129 pagine del programma, con tempi, dimensioni dei dati e registro delle query lente del database.

## Fatto subito (v368, in produzione)

Solo interventi senza effetti sui dati e sul funzionamento:

- **8 indici doppi tolti** (aree, articoli, assenze\_giornata, destinazioni, listini, md\_righe, piano\_conti, rate\_fatturazione): ognuno era il primo pezzo di un altro indice che serve anche alla chiave esterna; rallentavano solo le scritture.
- **Codice mai usato tolto:** 15 funzioni PHP e 3 JavaScript che nessuno chiamava (per esempio age\_elemento, sostituita da ageinfo).
- **Verifica:** tutte le 129 pagine aperte una per una senza errori nuovi; controlli di integrità invariati.
- Nella v367 ho trovato e corretto prima del rilascio un conflitto di nomi nel JavaScript: il nuovo riquadro «Articoli simili» usava gli stessi nomi dell'assistenza remota e l'avrebbe rotta. Ora non ci sono nomi di funzione o id di pagina doppi.

## Prestazioni

Il database è veloce: aprendo tutte le pagine solo 7 query hanno superato 0,1 secondi (la più lenta 0,28). Il problema vero è la **quantità di dati mandata al browser** a ogni apertura: il server la comprime, ma telefono e PC devono comunque leggerla e tenerla in memoria.

| Pagina | Dati | Perché | Proposta |
| --- | --- | --- | --- |
| Documenti | 14 MB | tutti i 27.099 documenti a ogni apertura | caricare a pagine, con filtri e ricerca fatti dal server |
| Articoli e fornitori | 12 MB | tutti i 13.629 articoli, comprese circa 7.800 voci di contabilità, con i dati di Project di ognuno | caricare a pagine; voci di contabilità e dati di Project solo all'apertura dell'articolo |
| Personale | 7 MB | per ogni dipendente l'elenco completo dei documenti (circa 8 KB ciascuno) | nell'elenco solo lo stato delle scadenze; i documenti all'apertura del dipendente |
| Strade (committenti, cantieri) | 6,6 MB | tutti i 12.321 cantieri e 7.601 contratti | caricare a pagine o solo quelli attivi |
| RdA, prezzi | 3,4 MB | elenchi completi | stesso criterio |

Sono cambi grossi nel modo in cui le pagine caricano i dati: li farei una pagina alla volta, partendo da Documenti e Articoli, provando ognuna prima del rilascio.

## Integrità e collegamenti

- **Cartelle dell'archivio:** la cartella principale ha padre\_id = 0 invece di vuoto (31 cartelle). Con lo 0 non si può mettere la chiave esterna, quindi il database non impedisce cartelle appese a un padre che non esiste. Proposta: 0 diventa vuoto e si aggiunge la chiave esterna.
- **Liste dentro un campo** (contrarie alla regola «una informazione in un solo posto, niente valori separati da virgola»): tipi e categorie dei fornitori, documenti che evadono un tipo (md\_tipi.evadibile\_da), dettagli della mansione del dipendente, ruoli nelle squadre e nei programmi, scopi dei contatti, categorie dei documenti del personale. Proposta: tabelle di collegamento, una alla volta.
- **Riferimenti «per tipo»** (allegati, contatti, costi, collegamenti PEC): non possono avere chiave esterna per come sono fatti. Proposta: un controllo di integrità che cerca gli orfani per ogni tipo.
- **Date scritte come testo:** mezzi.immatricolazione è testo «gg/mm/aaaa», e c'è anche anno\_imm che ripete l'anno (487 mezzi, tutti coerenti). Proposta: una sola data vera, anno calcolato.
- Colonne \*\_id senza chiave esterna: le altre sono riferimenti a Odoo, Project, Record o messaggi email (codici esterni, corrette senza chiave). Nessun orfano trovato in quelle verificabili.

## Campi obsoleti o doppi

Ho controllato a mano ogni colonna sospetta: molte sono vuote solo perché la funzione non è ancora usata (per esempio i punti del cantiere per la segnaletica, le consegne PEC, la posizione di riferimento delle timbrature) e restano. Quelle davvero obsolete o doppie:

| Campo | Situazione | Proposta |
| --- | --- | --- |
| gas\_movimenti.ore\_motore | mai letto né scritto dal programma, vuoto su 21.338 movimenti | togliere |
| str\_accordi\_quadro.baw\_mezzi e str\_attuativi.baw\_mezzi | mai letti (si usa baw\_mezzi\_scad), vuoti | togliere |
| doc\_categorie.tipo\_vecchio\_id | servito una volta per il passaggio dai vecchi tipi di allegato (4 righe) | togliere con il codice di quel passaggio |
| mezzi.anno\_acquisto | vuoto, ripete data\_acquisto | togliere |
| mezzi.anno\_imm | ripete l'anno di immatricolazione | togliere dopo aver reso data l'immatricolazione |

Ci sono anche 121 tabelle vuote: quasi tutte sono funzioni pronte ma non ancora usate (officina, sollevamento, inventari, Odoo). Non le toglierei.

## Decisioni da prendere

Nessuna di queste cose è stata fatta: aspettano il tuo ok, perché cambiano dati o il modo in cui le pagine funzionano.

1. **Prestazioni:** caricare a pagine Documenti e Articoli, poi Personale e Strade (una pagina per rilascio). vai
2. **Archivio:** cartella principale vuota invece di 0, con chiave esterna. spiega meglio non ho capito
3. **Campi obsoleti:** togliere i cinque della tabella sopra (con backup prima, come sempre). si
4. **Immatricolazione dei mezzi:** da testo a data vera. si
5. **Liste dentro un campo:** passare a tabelle di collegamento, partendo da tipi e categorie dei fornitori e da md\_tipi.evadibile\_da. si
6. **Controllo degli orfani** per allegati, contatti e costi. si

**Avanzamento (12/12):** punti 3, 4 e 6 fatti nella v369 (campi obsoleti tolti perché vuoti in produzione; immatricolazione come data con l'anno coerente; controllo dei collegamenti di allegati, contatti e costi: nessun problema in produzione). Punto 2 spiegato in chat, in attesa di ok. Prossimi: punto 5 (liste nei campi), poi punto 1 (caricamento a pagine).

**Avanzamento (12/12, sera):**

- v370: punto 2 fatto (archivio con chiave esterna); punto 5 per i tipi dei fornitori (tabella di collegamento). Le categorie dei fornitori restano testo libero; la configurazione dei tipi di documento resta a liste di codici ma con un controllo di integrità. Restano da fare: ruoli nelle squadre, mansione del dipendente, scopi dei contatti, categorie dei documenti del personale.
- v371: punto 1 per Documenti (da 14 MB a 270 KB, a pagine), Fornitori (da 12 MB a 1 MB), Articoli (da 12 a 6,4 MB; scheda caricata all'apertura). Prossimi: Articoli a pagine, Personale (7 MB), Strade (6,6 MB).
