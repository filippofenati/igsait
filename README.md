# igsait — IgsaFacility

Gestionale web di IGSA srl per il Facility Management (e la divisione Strade e autostrade): cantieri, contratti, canoni, budget ore, assunzioni, rilevazione ore, richieste extra e rapportini, preventivi, acquisti/RdA, contabilità analitica, rate di fatturazione, documentale.

In produzione su **https://igsait.com** (Hostinger, `public_html`).

## Tecnologia

- PHP 8 + MySQL/MariaDB, nessun framework né dipendenze da installare.
- Pagina unica (`index.html` + `assets/app.js` + `assets/app.css`) che parla con `api.php?a=<azione>`.
- `lib/core.php`: costanti, permessi, funzioni comuni e **migrazioni dello schema** (eseguite in automatico al primo accesso dopo un aggiornamento).
- `lib/pdf.php`: generatore PDF minimo (classe `PdfSemplice`).
- `aggiorna.php`: aggiornamento remoto dei file con chiave segreta (vedi sotto).

## Struttura

| Percorso | Contenuto |
|---|---|
| `index.html` | struttura della pagina, menu, viste; i file CSS/JS sono richiamati con `?v=vNN` per evitare la cache |
| `assets/app.js` | tutta l'interfaccia (stato `S`, `api()`, `showView`, viste) |
| `assets/app.css` | stili |
| `api.php` | tutte le azioni del server (`case '...'`); le azioni GET vanno elencate in `$GET_OK` |
| `lib/core.php` | `SCHEMA_VERSIONE`, migrazioni `if ($v < NN)`, funzioni e permessi per divisione (`FUNZIONI`, `FUNZIONI_STRADE`, `PERMESSI_DEFAULT…`) |
| `lib/pdf.php` | PDF (report contratti) |
| `install.php`, `config.sample.php`, `LEGGIMI_INSTALLAZIONE.txt` | prima installazione |
| `aggiorna.php` | pubblicazione remota dei file |
| `docs/SVILUPPI.md` | storia degli sviluppi, versione per versione |
| `docs/STILE_IGSA.md` | stile IGSA: testi, numeri, colori, tabelle, moduli, telefono (regola fissa) |
| `docs/REGOLE_SVILUPPO.md` | regole fisse di sviluppo e di stile (testi, leggibilità, pulsanti) da rispettare in ogni rilascio |
| `docs/DATABASE.md` | il database: tabelle, colonne, chiavi, relazioni e diagrammi per area |
| `strumenti/doc_database.py` | rigenera `docs/DATABASE.md` dalla struttura reale del database |
| `strumenti-excel/` | strumenti Excel e di supporto (previsto in Excel/VBA, copia tabelle analitica di Project, esempi) |

**Mai nel repository:** `config.php` (credenziali), `installato.lock`, la cartella `allegati/` (documenti e backup). Sono esclusi da `.gitignore`.

## Convenzioni di sviluppo

- Ogni rilascio è una versione `vNN` (tag git con lo stesso nome); il numero va anche nel `?v=vNN` di `index.html`.
- Cambi al database: aumentare `SCHEMA_VERSIONE` in `lib/core.php` e aggiungere la migrazione protetta da `if ($v < NN)`; le migrazioni non devono mai distruggere dati. Prima di pubblicare: **backup del database**.
- Le anagrafiche non si toccano con le migrazioni (salvo richiesta esplicita).
- Permessi: `richiedi_perm`, `permesso`, `puo` lato server; `puoV`/`puoM` lato client. I dati economici dei canoni richiedono `canoni_importi`; nei report il gestore non li vede mai.
- Testi e interfaccia in italiano.

## Pubblicazione

1. **Automatica**: `aggiorna.php` riceve i file via HTTPS con la chiave generata in *Amministrazione → Aziende e divisioni → Aggiornamento remoto* (solo admin generale). Salva una copia dei file sostituiti in `allegati/backup_aggiornamenti/<data_ora>/` e permette il ripristino. Non può scrivere `config.php`, `.htaccess`, `installato.lock` né gli allegati.
2. **Manuale**: caricare in `public_html` i file cambiati (stessi percorsi del repository) dal File Manager di hPanel.
