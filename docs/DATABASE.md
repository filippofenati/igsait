# Database IgsaFacility

Documentazione generata dalla struttura reale del database, **schema 72** (146 tabelle). Si rigenera a ogni versione che cambia il database.

- Motore MySQL/MariaDB, tabelle InnoDB, testo utf8mb4. Date in `DATE`, orari in UTC.
- Le migrazioni sono in `lib/core.php` (`aggiorna_schema()`, blocchi `if ($v < NN)`); la storia delle versioni dello schema è in [SVILUPPI.md](SVILUPPI.md).
- **Vincolo FK**: relazione imposta dal database. **Relazione logica**: colonna che punta a un'altra tabella ma è controllata dal programma (nessun vincolo).
- Molti dati sono separati per azienda (`azienda_id`); gli oggetti polimorfici usano `tipo` + `ref_id` (allegati, contatti).

## Mappa principale

Il cuore del Facility Management: chi è il cliente, dove si lavora, con quale contratto, quante ore sono previste e chi le fa.

```mermaid
erDiagram
    clienti ||--o{ contratti : "cliente (e cliente di fatturazione)"
    clienti ||--o{ cantieri : "cliente"
    destinazioni ||--o{ cantieri : "destinazione"
    contratti ||--o{ canoni : "testata"
    cantieri ||--o{ canoni : "luogo"
    canoni ||--o{ budget_ore : "ore previste (28 gg)"
    budget_ore ||--o{ assunzioni : "dipendenti previsti"
    dipendenti ||--o{ assunzioni : "dipendente"
    budget_ore |o--o{ budget_ore : "insieme_a"
    cantieri ||--o{ stato_mese : "rilevazione del mese"
    cantieri ||--o{ righe_mese : "dipendenti aggiunti"
    canoni ||--o{ rate_fatturazione : "rate fatturate"
    cantieri ||--o{ movimenti_analitici : "analitica"
    richieste_extra ||--o{ rapportini : "interventi"
    preventivi |o--o| contratti : "evaso con"
```

## Indice

1. [Organizzazione, utenti e permessi](#organizzazione-utenti-e-permessi) — `aziende`, `divisioni`, `utenti`, `utenti_aziende`, `utenti_accessi`, `utenti_programmi`, `ruoli`, `ruoli_div`, `permessi`, `permessi_div`, `aree`, `flussi`, `dispositivi_fidati`, `login_tentativi`, `impostazioni`, `registro`, `notifiche`
2. [Anagrafiche](#anagrafiche) — `clienti`, `destinazioni`, `contatti`, `dipendenti`, `servizi`, `fornitori`, `tipi_fornitore`, `articoli`, `articoli_fornitori`, `documenti_cliente`, `tipi_allegato`
3. [Contratti, canoni, budget ore e assunzioni](#contratti-canoni-budget-ore-e-assunzioni) — `contratti`, `contratti_stati`, `contratti_modelli`, `cantieri`, `canoni`, `frequenze_fatturazione`, `budget_ore`, `assunzioni`, `assunzioni_sommati`, `budget_mat`
4. [Rilevazione ore e paghe](#rilevazione-ore-e-paghe) — `stato_mese`, `righe_mese`, `celle_manuali`, `assenze_giornata`, `giustificativi`, `festivi`, `costi_orari`, `costi_mensili`, `paghe_mese`
5. [Extra, segnalazioni e commerciale](#extra-segnalazioni-e-commerciale) — `richieste_extra`, `posta_arrivo`, `richiesta_righe`, `rapportini`, `collegamenti_extra`, `attivita_extra`, `segnalazioni`, `segnalazioni_stati`, `tipi_segnalazione`, `preventivi`, `preventivi_stati`, `preventivi_modelli`, `listini`, `listino_righe`
6. [Fatturazione e contabilità analitica](#fatturazione-e-contabilit-analitica) — `rate_fatturazione`, `movimenti_analitici`, `mesi_analitica`, `piano_conti`, `prj_analitica`, `prj_import_excel`, `prj_vds_map`
7. [Acquisti (RdA)](#acquisti-rda) — `rda`, `rda_righe`, `rda_fornitori`, `rda_offerte`, `rda_eventi`, `rda_messaggi`
8. [Strade e autostrade](#strade-e-autostrade) — `str_accordi_quadro`, `str_attuativi`, `str_odl`, `str_cantieri`, `str_voci`, `str_listini`, `str_listino_righe`, `str_prestazioni`, `str_prest_righe`, `str_costi_orari`, `str_contabilita`
9. [Personale Strade](#personale-strade) — `str_dipendenti`, `str_dip_aree`, `str_dip_doc`, `str_doc_tipi`, `str_tabelle`, `str_alloggi`, `str_ccnl`, `str_ccnl_livelli`, `str_risorsa_abilitazioni`
10. [Documenti e allegati](#documenti-e-allegati) — `allegati`, `documenti_link`, `doc_categorie`, `tipi_allegato`
11. Altre tabelle — `articoli_divisioni`, `attrezzature`, `attrezzature_divisioni`, `clienti_divisioni`, `fornitori_divisioni`, `md_causali`, `md_righe`, `md_teste`, `md_tipi`, `mezzi`, `mezzi_divisioni`, `storico_modifiche`, `str_anomalie`, `str_autostrade`, `str_autostrade_cippi`, `str_bt`, `str_bt_righe`, `str_dip_doc_rinnovi`, `str_eventi`, `str_evento_avvisi`, `str_evento_costi`, `str_evento_part`, `str_forn_listino`, `str_gps`, `str_hr_candidati`, `str_hr_lettere`, `str_hr_modelli`, `str_hr_richieste`, `str_hr_storico`, `str_magazzini`, `str_magazzino_aree`, `str_magazzino_utenti`, `str_movimenti`, `str_ore_scelte`, `str_prog_log`, `str_prog_materiali`, `str_prog_membri`, `str_prog_risorse`, `str_prog_segn`, `str_prog_squadre`, `str_risorsa_aree`, `str_rmag`, `str_rmag_righe`, `str_rp`, `str_segn_doc`, `str_segn_righe`, `str_sic_risposte`, `str_sic_schede`, `str_timbrature`

## Organizzazione, utenti e permessi

Aziende, divisioni (Facility, Strade), utenti con accessi per divisione, ruoli e permessi, aree di visibilità, flussi autorizzativi, sicurezza e registro.

```mermaid
erDiagram
    aree ||--o{ utenti : "area_id"
    aree ||--o{ utenti_accessi : "area_id (logica)"
    aziende ||--o{ divisioni : "azienda_id"
    aziende ||--o{ notifiche : "azienda_id (logica)"
    aziende ||--o{ utenti_aziende : "azienda_id"
    divisioni ||--o{ aree : "divisione_id (logica)"
    divisioni ||--o{ flussi : "divisione_id"
    divisioni ||--o{ notifiche : "divisione_id (logica)"
    divisioni ||--o{ permessi_div : "divisione_id"
    divisioni ||--o{ ruoli_div : "divisione_id"
    divisioni ||--o{ utenti_accessi : "divisione_id"
    rda ||--o{ notifiche : "rda_id (logica)"
    utenti ||--o{ dispositivi_fidati : "utente_id"
    utenti ||--o{ notifiche : "utente_id"
    utenti ||--o{ utenti_accessi : "utente_id"
    utenti ||--o{ utenti_aziende : "utente_id"
    utenti ||--o{ utenti_programmi : "utente_id"
```

### `aziende`

Aziende del gruppo (es. IGSA, IGSA FM). Quasi tutti i dati sono separati per azienda (colonna azienda_id).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(100) |  | \\N |  |
| `codice_paghe` | varchar(20) |  | '' |  |

Univoci: `(nome)`

### `divisioni`

Divisioni di ogni azienda: Facility Management, Strade e autostrade.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(100) |  | \\N |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: cascade)

### `utenti`

Utenti del programma (password cifrata, ruolo generale: admin = amministratore generale).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `username` | varchar(60) |  | \\N |  |
| `nome` | varchar(120) |  | '' |  |
| `email` | varchar(160) |  | '' |  |
| `password_hash` | varchar(255) |  | \\N |  |
| `ruolo` | varchar(20) |  | 'lettura' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `cambio_password` | tinyint(1) |  | 0 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `ultimo_accesso` | datetime | sì | NULL |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |

Univoci: `(username)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null)

### `utenti_aziende`

Aziende in cui lavora un utente (admin = amministratore di quell'azienda).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `utente_id` | int(11) |  | \\N | **PK** → `utenti.id` |
| `azienda_id` | int(11) |  | \\N | **PK** → `aziende.id` |
| `admin` | tinyint(1) |  | 0 |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

### `utenti_accessi`

Accesso dell'utente a una divisione: ruolo, area di visibilità, sola lettura.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `utente_id` | int(11) |  | \\N | **PK** → `utenti.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |
| `ruolo` | varchar(20) |  | \\N |  |
| `area_id` | int(11) | sì | NULL | → `aree` (logica) |
| `sola_lettura` | tinyint(1) |  | 0 |  |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade); `area_id` → `aree` (relazione logica (gestita dal programma))

### `utenti_programmi`

Accessi ai programmi (struttura precedente alle divisioni).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `utente_id` | int(11) |  | \\N | **PK** → `utenti.id` |
| `programma` | varchar(20) |  | \\N | **PK** |
| `livello` | enum('L','M') |  | 'M' |  |

Relazioni: `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

### `ruoli`

Ruoli (struttura precedente alle divisioni).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `codice` | varchar(20) |  | \\N | **PK** |
| `nome` | varchar(60) |  | \\N |  |
| `ordine` | smallint(6) |  | 50 |  |

### `ruoli_div`

Ruoli di ogni divisione (direttore, gestore, amministrazione, …).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(60) |  | \\N |  |
| `ordine` | smallint(6) |  | 50 |  |

Univoci: `(divisione_id, codice)`

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `permessi`

Permessi per ruolo e funzione (struttura precedente).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `ruolo` | varchar(20) |  | \\N | **PK** |
| `funzione` | varchar(40) |  | \\N | **PK** |
| `livello` | char(1) |  | \\N |  |

### `permessi_div`

Permessi di ogni ruolo per funzione nella divisione: N nessuno, L lettura, M modifica.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |
| `ruolo` | varchar(20) |  | \\N | **PK** |
| `funzione` | varchar(40) |  | \\N | **PK** |
| `livello` | char(1) |  | \\N |  |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `aree`

Aree (gruppi di visibilità) di azienda e divisione: un utente con area vede solo i cantieri di quell'area.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(100) |  | \\N |  |
| `divisione_id` | int(11) | sì | NULL | → `divisioni` (logica) |
| `attivo` | tinyint(1) |  | 1 |  |

Univoci: `(divisione_id, nome)`

Relazioni: `divisione_id` → `divisioni` (relazione logica (gestita dal programma))

### `flussi`

Flussi autorizzativi della divisione (es. approvazione acquisti), passi in JSON.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |
| `tipo` | varchar(20) |  | \\N | **PK** |
| `passi` | mediumtext |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `dispositivi_fidati`

Dispositivi su cui l'utente ha scelto di non ripetere il codice via email.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `utente_id` | int(11) |  | \\N | → `utenti.id` |
| `selettore` | char(24) |  | \\N |  |
| `token_hash` | char(64) |  | \\N |  |
| `scadenza` | datetime |  | \\N |  |
| `creato` | datetime |  | current_timestamp() |  |
| `descrizione` | varchar(200) |  | '' |  |

Univoci: `(selettore)`

Relazioni: `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

### `login_tentativi`

Tentativi di accesso (blocco dopo troppi errori).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `ip` | varchar(45) |  | \\N |  |
| `username` | varchar(60) |  | '' |  |
| `ts` | datetime |  | current_timestamp() |  |

### `impostazioni`

Parametri chiave/valore: versione dello schema, email, modelli, maggiorazione rate non piene, chiave di aggiornamento remoto (cifrata), casella delle richieste da email per azienda (posta_in_<azienda>, password e chiave AI cifrate), cliente segnaposto delle richieste da email.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `chiave` | varchar(40) |  | \\N | **PK** |
| `valore` | text |  | \\N |  |

### `registro`

Registro delle operazioni (chi, cosa, quando).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `ts` | datetime |  | current_timestamp() |  |
| `utente` | varchar(60) |  | '' |  |
| `azione` | varchar(40) |  | \\N |  |
| `dettaglio` | varchar(255) |  | '' |  |

### `notifiche`

Notifiche agli utenti (es. RdA da approvare).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `utente_id` | int(11) |  | \\N | → `utenti.id` |
| `ts` | datetime |  | \\N |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |
| `divisione_id` | int(11) | sì | NULL | → `divisioni` (logica) |
| `rda_id` | int(11) | sì | NULL | → `rda` (logica) |
| `testo` | varchar(500) |  | \\N |  |
| `letta` | tinyint(1) |  | 0 |  |

Relazioni: `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade); `azienda_id` → `aziende` (relazione logica (gestita dal programma)); `divisione_id` → `divisioni` (relazione logica (gestita dal programma)); `rda_id` → `rda` (relazione logica (gestita dal programma))

## Anagrafiche

Clienti (anche committenti delle Strade), destinazioni, contatti, dipendenti, servizi, fornitori e articoli.

```mermaid
erDiagram
    articoli ||--o{ articoli_fornitori : "articolo_id"
    aziende ||--o{ articoli : "azienda_id (logica)"
    aziende ||--o{ clienti : "azienda_id (logica)"
    aziende ||--o{ destinazioni : "azienda_id (logica)"
    aziende ||--o{ dipendenti : "azienda_id (logica)"
    aziende ||--o{ fornitori : "azienda_id"
    clienti ||--o{ destinazioni : "cliente_id"
    clienti ||--o{ documenti_cliente : "cliente_id"
    doc_categorie ||--o{ documenti_cliente : "tipo_allegato_id"
    fornitori ||--o{ articoli_fornitori : "fornitore_id"
    piano_conti ||--o{ articoli : "conto_id"
```

### `clienti`

Clienti; sono anche clienti di fatturazione e committenti della divisione Strade.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `ragione_sociale` | varchar(200) |  | \\N |  |
| `partita_iva` | varchar(20) |  | '' |  |
| `codice_fiscale` | varchar(20) |  | '' |  |
| `indirizzo` | varchar(200) |  | '' |  |
| `cap` | varchar(10) |  | '' |  |
| `citta` | varchar(100) |  | '' |  |
| `provincia` | varchar(4) |  | '' |  |
| `email` | varchar(160) |  | '' |  |
| `pec` | varchar(160) |  | '' |  |
| `telefono` | varchar(40) |  | '' |  |
| `codice_sdi` | varchar(10) |  | '' |  |
| `referente` | varchar(120) |  | '' |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `versione` | int(11) |  | 1 |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `destinazioni`

Destinazioni (sedi/stabilimenti) dei clienti.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cliente_id` | int(11) |  | \\N | → `clienti.id` |
| `nome` | varchar(200) |  | \\N |  |
| `indirizzo` | varchar(200) |  | '' |  |
| `cap` | varchar(10) |  | '' |  |
| `citta` | varchar(100) |  | '' |  |
| `provincia` | varchar(4) |  | '' |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |

Univoci: `(azienda_id, nome)`

Relazioni: `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `contatti`

Contatti (persona, ruolo, email) di clienti, fornitori o altri oggetti: tipo + ref_id.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `tipo` | varchar(12) |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `nome` | varchar(120) |  | '' |  |
| `ruolo` | varchar(80) |  | '' |  |
| `email` | varchar(160) |  | '' |  |
| `telefono` | varchar(40) |  | '' |  |
| `scopi` | varchar(120) |  | '' |  |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

### `dipendenti`

Anagrafica dei dipendenti.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nominativo` | varchar(160) |  | \\N |  |
| `nominativo_norm` | varchar(160) |  | \\N |  |
| `codice_fiscale` | varchar(16) | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `codice_project` | varchar(20) | sì | NULL |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |

Univoci: `(azienda_id, codice_fiscale)`; `(azienda_id, nominativo_norm)`; `(azienda_id, codice_project)`

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `servizi`

Tipi di servizio (pulizie, facchinaggio, …).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(100) |  | \\N |  |

Univoci: `(nome)`

### `fornitori`

Fornitori.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `ragione_sociale` | varchar(200) |  | \\N |  |
| `partita_iva` | varchar(20) |  | '' |  |
| `codice_fiscale` | varchar(20) |  | '' |  |
| `indirizzo` | varchar(200) |  | '' |  |
| `cap` | varchar(10) |  | '' |  |
| `citta` | varchar(100) |  | '' |  |
| `provincia` | varchar(4) |  | '' |  |
| `email` | varchar(160) |  | '' |  |
| `pec` | varchar(160) |  | '' |  |
| `telefono` | varchar(40) |  | '' |  |
| `iban` | varchar(34) |  | '' |  |
| `categorie` | varchar(255) |  | '' |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `tipi` | varchar(255) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `tipi_fornitore`

Tipologie dei fornitori.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(80) |  | \\N |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |

Univoci: `(nome)`

### `articoli`

Articoli (materiali, DPI, prestazioni) con codici.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `codice` | varchar(40) |  | \\N |  |
| `descrizione` | varchar(200) |  | '' |  |
| `um` | varchar(10) |  | '' |  |
| `categoria` | enum('materiale','attrezzatura','servizio','altro') |  | 'materiale' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `note` | text | sì | NULL |  |
| `conto_id` | int(11) | sì | NULL | → `piano_conti.id` |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |
| `dpi` | tinyint(1) |  | 0 |  |

Univoci: `(azienda_id, codice)`

Relazioni: `conto_id` → `piano_conti` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `articoli_fornitori`

Codici e prezzi degli articoli presso i fornitori.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `fornitore_id` | int(11) |  | \\N | → `fornitori.id` |
| `codice` | varchar(60) |  | '' |  |
| `descrizione` | varchar(200) |  | '' |  |
| `prezzo` | decimal(12,4) | sì | NULL |  |
| `preferito` | tinyint(1) |  | 0 |  |
| `note` | varchar(255) |  | '' |  |

Univoci: `(articolo_id, fornitore_id)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: cascade)

### `documenti_cliente`

Documenti dell'anagrafica cliente con date (inizio, fine, rinnovo) e flag ISTAT.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cliente_id` | int(11) |  | \\N | → `clienti.id` |
| `tipo_allegato_id` | int(11) | sì | NULL | → `doc_categorie.id` |
| `descrizione` | varchar(200) |  | '' |  |
| `data_inizio` | date | sì | NULL |  |
| `data_fine` | date | sì | NULL |  |
| `data_rinnovo` | date | sì | NULL |  |
| `istat` | tinyint(1) |  | 0 |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `cliente_id` → `clienti` (vincolo FK, alla cancellazione: cascade); `tipo_allegato_id` → `doc_categorie` (vincolo FK, alla cancellazione: set null)

### `tipi_allegato`

Tipi di allegato della versione precedente: dalla v81 sono sottocategorie di doc_categorie (tipo_vecchio_id); tabella conservata solo come storico.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(60) |  | \\N |  |
| `in_fatturazione` | tinyint(1) |  | 1 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `ambito` | enum('richiesta','cliente') |  | 'richiesta' |  |
| `campi_contratto` | tinyint(1) |  | 0 |  |

Univoci: `(nome)`

## Contratti, canoni, budget ore e assunzioni

Il contratto è la testata: sotto ci sono i canoni (con importo e fatturazione), sotto ogni canone i budget ore (mese teorico di 28 giorni) e sotto ogni budget i dipendenti previsti (assunzioni). Il cantiere è l'anagrafica del luogo di lavoro.

```mermaid
erDiagram
    aree ||--o{ cantieri : "area_id"
    articoli ||--o{ budget_mat : "articolo_id"
    assunzioni ||--o{ assunzioni_sommati : "assunzione_id"
    aziende ||--o{ cantieri : "azienda_id"
    aziende ||--o{ contratti : "azienda_id (logica)"
    aziende ||--o{ contratti_modelli : "azienda_id (logica)"
    budget_ore ||--o{ assunzioni : "budget_id (logica)"
    budget_ore ||--o{ assunzioni_sommati : "budget_id"
    canoni ||--o{ budget_ore : "canone_id"
    cantieri ||--o{ assunzioni : "cantiere_id"
    cantieri ||--o{ budget_mat : "cantiere_id"
    cantieri ||--o{ budget_ore : "cantiere_id"
    cantieri ||--o{ canoni : "cantiere_id"
    clienti ||--o{ cantieri : "cliente_fatt_id"
    clienti ||--o{ cantieri : "cliente_id"
    clienti ||--o{ contratti : "cliente_fatt_id (logica)"
    clienti ||--o{ contratti : "cliente_id"
    contratti ||--o{ canoni : "contratto_id (logica)"
    contratti ||--o{ contratti_stati : "contratto_id"
    contratti_modelli ||--o{ contratti : "modello_id (logica)"
    destinazioni ||--o{ cantieri : "destinazione_id"
    dipendenti ||--o{ assunzioni : "dipendente_id"
    frequenze_fatturazione ||--o{ canoni : "frequenza_id (logica)"
    frequenze_fatturazione ||--o{ cantieri : "frequenza_id"
    piano_conti ||--o{ canoni : "conto_ricavo_id (logica)"
    piano_conti ||--o{ cantieri : "conto_ricavo_id"
    servizi ||--o{ cantieri : "servizio_id"
```

### `contratti`

Contratti: testata di canoni, budget e assunzioni; numero/anno, cliente, cliente di fatturazione, durata, stato, testo e allegati scritti, maggiorazione rate non piene.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende` (logica) |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `data` | date |  | \\N |  |
| `cliente_id` | int(11) |  | \\N | → `clienti.id` |
| `oggetto` | varchar(500) |  | '' |  |
| `decorrenza` | date | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `preavviso_gg` | smallint(6) |  | 60 |  |
| `valore_annuo` | decimal(14,2) | sì | NULL |  |
| `valore_totale` | decimal(14,2) | sì | NULL |  |
| `stato` | enum('bozza','inviato','firmato','scaduto','disdetto','annullato') |  | 'bozza' |  |
| `luogo` | varchar(100) |  | '' |  |
| `appaltatore_nome` | varchar(200) |  | '' |  |
| `appaltatore` | text | sì | NULL |  |
| `committente` | text | sì | NULL |  |
| `firmatario` | varchar(150) |  | '' |  |
| `titolo` | varchar(200) |  | '' |  |
| `intestazione` | text | sì | NULL |  |
| `sezioni` | mediumtext | sì | NULL |  |
| `clausole` | text | sì | NULL |  |
| `allegati_doc` | mediumtext | sì | NULL |  |
| `modello_id` | int(11) | sì | NULL | → `contratti_modelli` (logica) |
| `note` | text | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `versione` | int(11) |  | 1 |  |
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti` (logica) |
| `magg_parziale` | decimal(5,2) | sì | NULL |  |

Univoci: `(anno, numero)`

Relazioni: `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (relazione logica (gestita dal programma)); `modello_id` → `contratti_modelli` (relazione logica (gestita dal programma)); `cliente_fatt_id` → `clienti` (relazione logica (gestita dal programma))

### `contratti_stati`

Storico degli stati del contratto (bozza, inviato, firmato, …).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `contratto_id` | int(11) |  | \\N | → `contratti.id` |
| `stato` | varchar(20) |  | \\N |  |
| `nota` | varchar(500) |  | '' |  |
| `quando` | datetime |  | \\N |  |
| `utente` | varchar(60) |  | '' |  |

Relazioni: `contratto_id` → `contratti` (vincolo FK, alla cancellazione: cascade)

### `contratti_modelli`

Modello del contratto a versioni (valido da una data).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende` (logica) |
| `valido_dal` | date |  | \\N |  |
| `nota` | varchar(200) |  | '' |  |
| `modello` | mediumtext |  | \\N |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, valido_dal)`

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `cantieri`

Anagrafica del cantiere (luogo di lavoro): cliente, destinazione, area, servizio, date, regola dei festivi, codice project.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `id_riga` | int(11) |  | \\N |  |
| `cliente_id` | int(11) |  | \\N | → `clienti.id` |
| `nome` | varchar(200) |  | \\N |  |
| `inizio` | date | sì | NULL |  |
| `fine` | date | sì | NULL |  |
| `gestione_festivi` | varchar(40) |  | 'Previsto' |  |
| `ore` | text |  | \\N |  |
| `versione` | int(11) |  | 1 |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `tipologia` | enum('ordinario','extra','periodico','generale') |  | 'ordinario' |  |
| `servizio_id` | int(11) | sì | NULL | → `servizi.id` |
| `destinazione_id` | int(11) | sì | NULL | → `destinazioni.id` |
| `codice_project` | varchar(50) | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti.id` |
| `canone_mensile` | decimal(12,2) | sì | NULL |  |
| `frequenza_id` | int(11) | sì | NULL | → `frequenze_fatturazione.id` |
| `fatturazione` | enum('anticipata','posticipata') |  | 'posticipata' |  |
| `conto_ricavo_id` | int(11) | sì | NULL | → `piano_conti.id` |
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `cdc_project` | varchar(255) | sì | NULL |  |

Univoci: `(id_riga)`; `(azienda_id, codice_project)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cliente_fatt_id` → `clienti` (vincolo FK, alla cancellazione: set null); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `conto_ricavo_id` → `piano_conti` (vincolo FK, alla cancellazione: set null); `destinazione_id` → `destinazioni` (vincolo FK, alla cancellazione: set null); `frequenza_id` → `frequenze_fatturazione` (vincolo FK, alla cancellazione: set null); `servizio_id` → `servizi` (vincolo FK, alla cancellazione: set null)

### `canoni`

Canoni mensili del cantiere dentro un contratto: importo, frequenza e modalità di fatturazione, conto di ricavo, periodo.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `descrizione` | varchar(150) |  | '' |  |
| `importo` | decimal(12,2) | sì | NULL |  |
| `frequenza_id` | int(11) | sì | NULL | → `frequenze_fatturazione` (logica) |
| `fatturazione` | enum('anticipata','posticipata') |  | 'posticipata' |  |
| `conto_ricavo_id` | int(11) | sì | NULL | → `piano_conti` (logica) |
| `inizio` | date | sì | NULL |  |
| `fine` | date | sì | NULL |  |
| `note` | varchar(500) |  | '' |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `contratto_id` | int(11) | sì | NULL | → `contratti` (logica) |

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade); `frequenza_id` → `frequenze_fatturazione` (relazione logica (gestita dal programma)); `conto_ricavo_id` → `piano_conti` (relazione logica (gestita dal programma)); `contratto_id` → `contratti` (relazione logica (gestita dal programma))

### `frequenze_fatturazione`

Frequenze di fatturazione (mensile, bimestrale, …) in mesi.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(60) |  | \\N |  |
| `mesi` | tinyint(4) |  | \\N |  |

Univoci: `(nome)`

### `budget_ore`

Budget ore di un canone: mese teorico di 28 giorni (JSON), periodo, eventuale budget a cui è unito in rilevazione (insieme_a).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `canone_id` | int(11) |  | \\N | → `canoni.id` |
| `descrizione` | varchar(150) |  | '' |  |
| `inizio` | date | sì | NULL |  |
| `fine` | date | sì | NULL |  |
| `ore` | text |  | \\N |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `insieme_a` | int(11) | sì | NULL | → `budget_ore` (logica) |

Relazioni: `canone_id` → `canoni` (vincolo FK, alla cancellazione: cascade); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade); `insieme_a` → `budget_ore` (relazione logica (gestita dal programma))

### `assunzioni`

Dipendenti previsti sul budget (ore del mese teorico, periodo).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `id_riga` | int(11) |  | \\N |  |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `dipendente` | varchar(160) |  | \\N |  |
| `cantiere_testo` | varchar(200) |  | '' |  |
| `inizio` | date | sì | NULL |  |
| `fine` | date | sì | NULL |  |
| `ore` | text |  | \\N |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `budget_id` | int(11) | sì | NULL | → `budget_ore` (logica) |

Univoci: `(id_riga)`

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `budget_id` → `budget_ore` (relazione logica (gestita dal programma))

### `assunzioni_sommati`

Altri budget su cui conta un dipendente previsto (budget sommati).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `assunzione_id` | int(11) |  | \\N | **PK** → `assunzioni.id` |
| `budget_id` | int(11) |  | \\N | **PK** → `budget_ore.id` |

Relazioni: `assunzione_id` → `assunzioni` (vincolo FK, alla cancellazione: cascade); `budget_id` → `budget_ore` (vincolo FK, alla cancellazione: cascade)

### `budget_mat`

Budget materiali/attrezzature per cantiere e articolo.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `anno` | smallint(6) |  | \\N |  |
| `mesi` | text |  | \\N |  |
| `note` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(cantiere_id, articolo_id, anno)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade)

## Rilevazione ore e paghe

Stato mensile di ogni cantiere (con la fotografia del mese quando è inserito), righe aggiunte nel mese, ore scritte a mano, assenze, giustificativi, festivi, costi del personale e paghe.

```mermaid
erDiagram
    aziende ||--o{ assenze_giornata : "azienda_id (logica)"
    aziende ||--o{ paghe_mese : "azienda_id"
    budget_ore ||--o{ righe_mese : "budget_id (logica)"
    cantieri ||--o{ celle_manuali : "cantiere_id"
    cantieri ||--o{ righe_mese : "cantiere_id"
    cantieri ||--o{ stato_mese : "cantiere_id"
    dipendenti ||--o{ costi_mensili : "dipendente_id"
    dipendenti ||--o{ costi_orari : "dipendente_id"
    dipendenti ||--o{ righe_mese : "dipendente_id"
```

### `stato_mese`

Stato mensile del cantiere in rilevazione (da inserire, inserito, …) con la fotografia del mese in JSON.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `stato` | enum('da_inserire','inserito','controllato') |  | 'da_inserire' |  |
| `snapshot` | mediumtext | sì | NULL |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(cantiere_id, anno, mese)`

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade)

### `righe_mese`

Dipendenti aggiunti nel mese a un cantiere, con la riga di budget su cui contano.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `dipendente` | varchar(160) |  | \\N |  |
| `note` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `budget_id` | int(11) | sì | NULL | → `budget_ore` (logica) |

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `budget_id` → `budget_ore` (relazione logica (gestita dal programma))

### `celle_manuali`

Valori scritti a mano nella rilevazione (riga, giorno, valore o codice).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `riga` | varchar(20) |  | \\N |  |
| `giorno` | tinyint(4) |  | \\N |  |
| `valore` | varchar(16) |  | \\N |  |
| `dipendente` | varchar(160) |  | '' |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(cantiere_id, anno, mese, riga, giorno)`

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade)

### `assenze_giornata`

Assenze di giornata intera (ferie, malattia, …) valide su tutti i cantieri del dipendente.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `dipendente` | varchar(160) |  | \\N |  |
| `data` | date |  | \\N |  |
| `codice` | varchar(8) |  | \\N |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |

Univoci: `(azienda_id, dipendente, data)`

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `giustificativi`

Codici di assenza e ore lavorate con codice.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `codice` | varchar(8) |  | \\N |  |
| `descrizione` | varchar(100) |  | '' |  |
| `tipo` | enum('giornata','ore','lavoro') |  | 'giornata' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `codice_paghe` | varchar(4) |  | '' |  |

Univoci: `(codice)`

### `festivi`

Festivi aggiuntivi (generali o per cantiere).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `data` | date |  | \\N |  |
| `descrizione` | varchar(160) |  | '' |  |
| `chiave_cantiere` | varchar(120) |  | '' |  |

### `costi_orari`

Costo orario del dipendente per mese.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `costo` | decimal(10,4) |  | \\N |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(dipendente_id, anno, mese)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade)

### `costi_mensili`

Costo mensile del dipendente.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `dipendente_id` | int(11) |  | \\N | **PK** → `dipendenti.id` |
| `anno` | smallint(6) |  | \\N | **PK** |
| `mese` | tinyint(4) |  | \\N | **PK** |
| `costo` | decimal(12,2) |  | \\N |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade)

### `paghe_mese`

Dati preparati per le paghe del mese (JSON).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `anno` | smallint(6) |  | \\N | **PK** |
| `mese` | tinyint(4) |  | \\N | **PK** |
| `azienda_id` | int(11) |  | \\N | **PK** → `aziende.id` |
| `dati` | mediumtext |  | \\N |  |
| `preparato` | datetime |  | current_timestamp() |  |
| `preparato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: cascade)

## Extra, segnalazioni e commerciale

Richieste extra con righe e rapportini (ore collegate alla rilevazione), segnalazioni, preventivi con modelli e stati, listini.

```mermaid
erDiagram
    articoli ||--o{ listino_righe : "articolo_id"
    articoli ||--o{ richiesta_righe : "articolo_id"
    aziende ||--o{ listini : "azienda_id (logica)"
    aziende ||--o{ posta_arrivo : "azienda_id (logica)"
    aziende ||--o{ preventivi : "azienda_id (logica)"
    aziende ||--o{ preventivi_modelli : "azienda_id (logica)"
    aziende ||--o{ richieste_extra : "azienda_id (logica)"
    aziende ||--o{ segnalazioni : "azienda_id (logica)"
    cantieri ||--o{ collegamenti_extra : "cantiere_id (logica)"
    cantieri ||--o{ listini : "cantiere_id"
    cantieri ||--o{ rapportini : "cantiere_id"
    cantieri ||--o{ richieste_extra : "cantiere_id"
    cantieri ||--o{ segnalazioni : "cantiere_id"
    clienti ||--o{ attivita_extra : "cliente_id"
    clienti ||--o{ listini : "cliente_id"
    clienti ||--o{ preventivi : "cliente_id (logica)"
    clienti ||--o{ richieste_extra : "cliente_fatt_id"
    clienti ||--o{ richieste_extra : "cliente_id"
    clienti ||--o{ segnalazioni : "cliente_id"
    contratti ||--o{ preventivi : "contratto_id (logica)"
    contratti_modelli ||--o{ preventivi : "modello_id (logica)"
    destinazioni ||--o{ richieste_extra : "destinazione_id"
    destinazioni ||--o{ segnalazioni : "destinazione_id"
    listini ||--o{ listino_righe : "listino_id"
    listini ||--o{ richiesta_righe : "listino_id"
    preventivi ||--o{ preventivi_stati : "preventivo_id"
    rapportini ||--o{ collegamenti_extra : "rapportino_id"
    richieste_extra ||--o{ posta_arrivo : "richiesta_id (logica)"
    richieste_extra ||--o{ preventivi : "richiesta_id (logica)"
    richieste_extra ||--o{ rapportini : "richiesta_id"
    richieste_extra ||--o{ richiesta_righe : "richiesta_id"
    richieste_extra ||--o{ segnalazioni : "richiesta_id"
    segnalazioni ||--o{ posta_arrivo : "segnalazione_id (logica)"
    segnalazioni ||--o{ rapportini : "segnalazione_id"
    segnalazioni ||--o{ segnalazioni_stati : "segnalazione_id"
    servizi ||--o{ richieste_extra : "servizio_id"
    tipi_segnalazione ||--o{ segnalazioni : "tipo_id"
```

### `richieste_extra`

Richieste di lavori extra del cliente (con preventivo, importo, budget ore, stato). Stato "da_controllare" per quelle arrivate per email (origine = email, email_mittente, email_id per non importarle due volte, riconoscimento = come sono stati ricavati cliente e cantiere).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `data_richiesta` | date |  | \\N |  |
| `cliente_id` | int(11) |  | \\N | → `clienti.id` |
| `destinazione_id` | int(11) | sì | NULL | → `destinazioni.id` |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `servizio_id` | int(11) | sì | NULL | → `servizi.id` |
| `oggetto` | varchar(200) |  | \\N |  |
| `descrizione` | text | sì | NULL |  |
| `categoria` | enum('preventivo','consuntivo') |  | 'preventivo' |  |
| `importo` | decimal(12,2) | sì | NULL |  |
| `budget_ore` | decimal(8,2) | sì | NULL |  |
| `stato` | enum('da_controllare','aperta','chiusa') |  | 'aperta' |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti.id` |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |
| `origine` | varchar(20) |  | '' |  |
| `email_mittente` | varchar(200) |  | '' |  |
| `email_id` | varchar(250) | sì | NULL |  |
| `riconoscimento` | text | sì | NULL |  |

Univoci: `(azienda_id, anno, numero)`

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `cliente_fatt_id` → `clienti` (vincolo FK, alla cancellazione: set null); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `destinazione_id` → `destinazioni` (vincolo FK, alla cancellazione: set null); `servizio_id` → `servizi` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `posta_arrivo`

Posta in arrivo della casella unica delle richieste da email (fuori dalle aziende): mail importate con testo, allegati salvati (JSON), suggerimento = cliente/cantiere riconosciuti in ogni azienda e azienda suggerita; stato da_smistare/smistata/scartata; creata_come = richiesta o segnalazione, con azienda_id e richiesta_id o segnalazione_id di ciò che è stato creato.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `ricevuta` | datetime |  | \\N |  |
| `message_id` | varchar(250) |  | \\N |  |
| `mittente` | varchar(200) |  | '' |  |
| `nome_mittente` | varchar(200) |  | '' |  |
| `inoltrata_da` | varchar(200) |  | '' |  |
| `oggetto` | varchar(200) |  | '' |  |
| `data_mail` | date | sì | NULL |  |
| `testo` | mediumtext | sì | NULL |  |
| `allegati` | mediumtext | sì | NULL |  |
| `suggerimento` | mediumtext | sì | NULL |  |
| `stato` | enum('da_smistare','smistata','scartata') |  | 'da_smistare' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |
| `richiesta_id` | int(11) | sì | NULL | → `richieste_extra` (logica) |
| `creata_come` | varchar(12) |  | '' |  |
| `segnalazione_id` | int(11) | sì | NULL | → `segnalazioni` (logica) |
| `smistata_da` | varchar(60) |  | '' |  |
| `smistata_il` | datetime | sì | NULL |  |

Univoci: `(message_id)`

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma)); `richiesta_id` → `richieste_extra` (relazione logica (gestita dal programma)); `segnalazione_id` → `segnalazioni` (relazione logica (gestita dal programma))

### `richiesta_righe`

Righe (articoli/prestazioni) della richiesta extra.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `richiesta_id` | int(11) |  | \\N | → `richieste_extra.id` |
| `ordine` | smallint(6) |  | 0 |  |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `listino_id` | int(11) | sì | NULL | → `listini.id` |
| `origine` | enum('cantiere','cliente','manuale','libera') |  | 'libera' |  |
| `codice` | varchar(40) |  | '' |  |
| `descrizione` | varchar(255) |  | '' |  |
| `um` | varchar(10) |  | '' |  |
| `quantita` | decimal(12,3) |  | 0.000 |  |
| `prezzo` | decimal(12,4) |  | 0.0000 |  |
| `data_esecuzione` | date | sì | NULL |  |
| `note` | varchar(500) |  | '' |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: set null); `listino_id` → `listini` (vincolo FK, alla cancellazione: set null); `richiesta_id` → `richieste_extra` (vincolo FK, alla cancellazione: cascade)

### `rapportini`

Rapportini di intervento delle richieste extra o segnalazioni.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `richiesta_id` | int(11) | sì | NULL | → `richieste_extra.id` |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `stato` | enum('in_corso','eseguito','fatturabile','fatturato') |  | 'in_corso' |  |
| `note` | varchar(255) |  | '' |  |
| `riferimento_fattura` | varchar(80) |  | '' |  |
| `eseguito_il` | datetime | sì | NULL |  |
| `eseguito_da` | varchar(60) |  | '' |  |
| `fatturato_il` | datetime | sì | NULL |  |
| `fatturato_da` | varchar(60) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `fatt_richiesta_il` | datetime | sì | NULL |  |
| `fatt_richiesta_da` | varchar(60) |  | '' |  |
| `fatt_richiesta_a` | varchar(255) |  | '' |  |
| `data_fattura` | date | sì | NULL |  |
| `manuale` | tinyint(1) |  | 0 |  |
| `data_chiusura` | date | sì | NULL |  |
| `segnalazione_id` | int(11) | sì | NULL | → `segnalazioni.id` |

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade); `richiesta_id` → `richieste_extra` (vincolo FK, alla cancellazione: restrict); `segnalazione_id` → `segnalazioni` (vincolo FK, alla cancellazione: restrict)

### `collegamenti_extra`

Ore della rilevazione (cantiere, riga, giorno) collegate a un rapportino.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rapportino_id` | int(11) |  | \\N | → `rapportini.id` |
| `cantiere_id` | int(11) |  | \\N | → `cantieri` (logica) |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `riga` | varchar(20) |  | \\N |  |
| `giorno` | tinyint(4) |  | \\N |  |

Univoci: `(cantiere_id, anno, mese, riga, giorno)`

Relazioni: `rapportino_id` → `rapportini` (vincolo FK, alla cancellazione: cascade); `cantiere_id` → `cantieri` (relazione logica (gestita dal programma))

### `attivita_extra`

Attività extra (struttura storica, sostituita dalle richieste extra).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `cliente_id` | int(11) | sì | NULL | → `clienti.id` |
| `cantiere` | varchar(200) |  | '' |  |
| `dipendente` | varchar(160) |  | \\N |  |
| `ore` | text |  | \\N |  |
| `note` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `cliente_id` → `clienti` (vincolo FK, alla cancellazione: set null)

### `segnalazioni`

Segnalazioni (reclami, non conformità, guasti).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende` (logica) |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `data` | datetime |  | \\N |  |
| `segnalato_da` | varchar(150) |  | '' |  |
| `canale` | varchar(30) |  | '' |  |
| `cliente_id` | int(11) |  | \\N | → `clienti.id` |
| `destinazione_id` | int(11) | sì | NULL | → `destinazioni.id` |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `tipo_id` | int(11) | sì | NULL | → `tipi_segnalazione.id` |
| `priorita` | enum('bassa','media','alta','urgente') |  | 'media' |  |
| `oggetto` | varchar(200) |  | \\N |  |
| `descrizione` | text | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `responsabile_id` | int(11) | sì | NULL |  |
| `stato` | enum('aperta','presa_in_carico','in_lavorazione','risolta','chiusa','annullata') |  | 'aperta' |  |
| `a_carico_cliente` | tinyint(1) |  | 0 |  |
| `richiesta_id` | int(11) | sì | NULL | → `richieste_extra.id` |
| `causa` | text | sì | NULL |  |
| `azione` | text | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `risolta_il` | datetime | sì | NULL |  |
| `chiusa_il` | datetime | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `versione` | int(11) |  | 1 |  |

Univoci: `(azienda_id, anno, numero)`

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `destinazione_id` → `destinazioni` (vincolo FK, alla cancellazione: set null); `richiesta_id` → `richieste_extra` (vincolo FK, alla cancellazione: set null); `tipo_id` → `tipi_segnalazione` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `segnalazioni_stati`

Storico degli stati delle segnalazioni.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `segnalazione_id` | int(11) |  | \\N | → `segnalazioni.id` |
| `stato` | varchar(20) |  | \\N |  |
| `nota` | varchar(500) |  | '' |  |
| `quando` | datetime |  | \\N |  |
| `utente` | varchar(60) |  | '' |  |

Relazioni: `segnalazione_id` → `segnalazioni` (vincolo FK, alla cancellazione: cascade)

### `tipi_segnalazione`

Tipi di segnalazione.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(80) |  | \\N |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |

Univoci: `(nome)`

### `preventivi`

Preventivi (offerte) con revisioni, valori e stato; evasi con un contratto o una richiesta extra.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende` (logica) |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `revisione` | int(11) |  | 1 |  |
| `data` | date |  | \\N |  |
| `cliente_id` | int(11) | sì | NULL | → `clienti` (logica) |
| `destinatario` | text | sì | NULL |  |
| `attenzione` | varchar(200) |  | '' |  |
| `luogo` | varchar(100) |  | '' |  |
| `referente` | varchar(150) |  | '' |  |
| `oggetto` | text | sì | NULL |  |
| `sezioni` | mediumtext | sì | NULL |  |
| `importo` | decimal(14,2) | sì | NULL |  |
| `stato` | enum('richiesto','fatto','inviato','accettato','non_accettato','standby') |  | 'richiesto' |  |
| `note` | text | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `versione` | int(11) |  | 1 |  |
| `modello_id` | int(11) | sì | NULL | → `contratti_modelli` (logica) |
| `contratto_id` | int(11) | sì | NULL | → `contratti` (logica) |
| `valore_annuo` | decimal(14,2) | sì | NULL |  |
| `valore_totale` | decimal(14,2) | sì | NULL |  |
| `richiesta_id` | int(11) | sì | NULL | → `richieste_extra` (logica) |

Univoci: `(anno, numero, revisione)`

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma)); `cliente_id` → `clienti` (relazione logica (gestita dal programma)); `modello_id` → `contratti_modelli` (relazione logica (gestita dal programma)); `contratto_id` → `contratti` (relazione logica (gestita dal programma)); `richiesta_id` → `richieste_extra` (relazione logica (gestita dal programma))

### `preventivi_stati`

Storico degli stati dei preventivi.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `preventivo_id` | int(11) |  | \\N | → `preventivi.id` |
| `stato` | varchar(20) |  | \\N |  |
| `nota` | varchar(500) |  | '' |  |
| `quando` | datetime |  | \\N |  |
| `utente` | varchar(60) |  | '' |  |

Relazioni: `preventivo_id` → `preventivi` (vincolo FK, alla cancellazione: cascade)

### `preventivi_modelli`

Modello del preventivo a versioni.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende` (logica) |
| `valido_dal` | date |  | \\N |  |
| `nota` | varchar(200) |  | '' |  |
| `modello` | mediumtext |  | \\N |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, valido_dal)`

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `listini`

Listini prezzi (per cliente o cantiere).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(150) |  | \\N |  |
| `cliente_id` | int(11) | sì | NULL | → `clienti.id` |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: cascade); `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `listino_righe`

Righe dei listini.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `listino_id` | int(11) |  | \\N | → `listini.id` |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `um` | varchar(10) |  | '' |  |
| `prezzo` | decimal(12,4) |  | 0.0000 |  |

Univoci: `(listino_id, articolo_id)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `listino_id` → `listini` (vincolo FK, alla cancellazione: cascade)

## Fatturazione e contabilità analitica

Rate dei canoni fatturate (con calcolo della quota parte), movimenti analitici per cantiere, mesi chiusi, piano dei conti, import dell'analitica di Project.

```mermaid
erDiagram
    aree ||--o{ movimenti_analitici : "area_id (logica)"
    aziende ||--o{ mesi_analitica : "azienda_id (logica)"
    aziende ||--o{ movimenti_analitici : "azienda_id"
    aziende ||--o{ piano_conti : "azienda_id (logica)"
    aziende ||--o{ prj_analitica : "azienda_id (logica)"
    aziende ||--o{ prj_import_excel : "azienda_id (logica)"
    aziende ||--o{ prj_vds_map : "azienda_id (logica)"
    aziende ||--o{ rate_fatturazione : "azienda_id"
    canoni ||--o{ movimenti_analitici : "canone_id (logica)"
    canoni ||--o{ rate_fatturazione : "canone_id (logica)"
    cantieri ||--o{ movimenti_analitici : "cantiere_id"
    cantieri ||--o{ rate_fatturazione : "cantiere_id"
    clienti ||--o{ movimenti_analitici : "cliente_fatt_id (logica)"
    clienti ||--o{ movimenti_analitici : "cliente_id (logica)"
    clienti ||--o{ rate_fatturazione : "cliente_fatt_id (logica)"
    contratti ||--o{ rate_fatturazione : "contratto_id (logica)"
    destinazioni ||--o{ movimenti_analitici : "destinazione_id (logica)"
    dipendenti ||--o{ movimenti_analitici : "dipendente_id"
    piano_conti ||--o{ movimenti_analitici : "conto_id"
    piano_conti ||--o{ prj_vds_map : "conto_id (logica)"
    prj_import_excel ||--o{ prj_analitica : "import_id (logica)"
    servizi ||--o{ movimenti_analitici : "servizio_id (logica)"
```

### `rate_fatturazione`

Rate di canone segnate come fatturate (periodo, importo, numero e data fattura, calcolo della quota parte, cliente di fatturazione, contratto).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `periodo_dal` | date |  | \\N |  |
| `periodo_al` | date |  | \\N |  |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `mesi` | tinyint(4) |  | \\N |  |
| `canone` | decimal(12,2) |  | \\N |  |
| `importo` | decimal(12,2) |  | \\N |  |
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti` (logica) |
| `numero_fattura` | varchar(80) |  | '' |  |
| `data_fattura` | date | sì | NULL |  |
| `note` | varchar(255) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `canone_id` | int(11) | sì | NULL | → `canoni` (logica) |
| `calcolo` | text | sì | NULL |  |
| `contratto_id` | int(11) | sì | NULL | → `contratti` (logica) |

Univoci: `(canone_id, periodo_dal)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `cliente_fatt_id` → `clienti` (relazione logica (gestita dal programma)); `canone_id` → `canoni` (relazione logica (gestita dal programma)); `contratto_id` → `contratti` (relazione logica (gestita dal programma))

### `movimenti_analitici`

Movimenti della contabilità analitica per cantiere (ricavi dei canoni, costi del personale, manuali).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `conto_id` | int(11) |  | \\N | → `piano_conti.id` |
| `importo` | decimal(12,2) |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `origine` | enum('canone','extra','manuale','personale') |  | 'manuale' |  |
| `rif` | varchar(80) |  | '' |  |
| `cliente_id` | int(11) | sì | NULL | → `clienti` (logica) |
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti` (logica) |
| `destinazione_id` | int(11) | sì | NULL | → `destinazioni` (logica) |
| `servizio_id` | int(11) | sì | NULL | → `servizi` (logica) |
| `area_id` | int(11) | sì | NULL | → `aree` (logica) |
| `tipologia` | varchar(20) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `ore` | decimal(10,2) | sì | NULL |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `canone_id` | int(11) | sì | NULL | → `canoni` (logica) |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `conto_id` → `piano_conti` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `cliente_id` → `clienti` (relazione logica (gestita dal programma)); `cliente_fatt_id` → `clienti` (relazione logica (gestita dal programma)); `destinazione_id` → `destinazioni` (relazione logica (gestita dal programma)); `servizio_id` → `servizi` (relazione logica (gestita dal programma)); `area_id` → `aree` (relazione logica (gestita dal programma)); `canone_id` → `canoni` (relazione logica (gestita dal programma))

### `mesi_analitica`

Mesi dell'analitica generati e chiusi.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `anno` | smallint(6) |  | \\N | **PK** |
| `mese` | tinyint(4) |  | \\N | **PK** |
| `chiuso` | tinyint(1) |  | 0 |  |
| `generato` | datetime | sì | NULL |  |
| `generato_da` | varchar(60) |  | '' |  |
| `chiuso_il` | datetime | sì | NULL |  |
| `chiuso_da` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) |  | 1 | **PK** |

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `piano_conti`

Piano dei conti dell'analitica (ricavi e costi).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `codice` | varchar(20) |  | \\N |  |
| `descrizione` | varchar(150) |  | \\N |  |
| `tipo` | enum('ricavo','costo') |  | \\N |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `uso` | enum('','canoni','personale') |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `prj_analitica`

Righe dell'analitica importate da Project (centri di costo, voci di spesa).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende` (logica) |
| `import_id` | int(11) |  | \\N | → `prj_import_excel` (logica) |
| `data_reg` | date | sì | NULL |  |
| `comp_ini` | date | sì | NULL |  |
| `comp_fin` | date | sì | NULL |  |
| `cdc` | varchar(20) |  | '' |  |
| `cdc_desc` | varchar(200) |  | '' |  |
| `cdc_l1` | varchar(200) |  | '' |  |
| `cdc_l2` | varchar(200) |  | '' |  |
| `cdc_l3` | varchar(200) |  | '' |  |
| `vds_l1` | varchar(150) |  | '' |  |
| `vds_l2` | varchar(150) |  | '' |  |
| `vds` | varchar(150) |  | '' |  |
| `tipo` | varchar(10) |  | '' |  |
| `nr_doc` | varchar(60) |  | '' |  |
| `protocollo` | varchar(40) |  | '' |  |
| `cli_for` | varchar(200) |  | '' |  |
| `descrizione` | varchar(250) |  | '' |  |
| `risorsa` | varchar(120) |  | '' |  |
| `um` | varchar(10) |  | '' |  |
| `quantita` | decimal(14,4) | sì | NULL |  |
| `prezzo` | decimal(14,4) | sì | NULL |  |
| `ricavi` | decimal(14,2) |  | 0.00 |  |
| `costi` | decimal(14,2) |  | 0.00 |  |
| `altro` | text | sì | NULL |  |
| `anno` | smallint(6) | sì | NULL |  |
| `mese` | tinyint(4) | sì | NULL |  |

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma)); `import_id` → `prj_import_excel` (relazione logica (gestita dal programma))

### `prj_import_excel`

Importazioni dell'analitica di Project.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende` (logica) |
| `file` | varchar(200) |  | '' |  |
| `stato` | enum('in_corso','completato','annullato') |  | 'in_corso' |  |
| `dal` | date | sì | NULL |  |
| `al` | date | sì | NULL |  |
| `rami` | varchar(200) |  | '' |  |
| `righe` | int(11) |  | 0 |  |
| `sostituite` | int(11) |  | 0 |  |
| `ricavi` | decimal(14,2) |  | 0.00 |  |
| `costi` | decimal(14,2) |  | 0.00 |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `mesi` | varchar(500) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `prj_vds_map`

Corrispondenza tra voci di spesa di Project e conti del piano.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `azienda_id` | int(11) |  | \\N | **PK** |
| `vds` | varchar(150) |  | \\N | **PK** |
| `conto_id` | int(11) | sì | NULL | → `piano_conti` (logica) |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma)); `conto_id` → `piano_conti` (relazione logica (gestita dal programma))

## Acquisti (RdA)

Richieste d'acquisto con righe, fornitori interpellati, offerte, eventi del flusso autorizzativo e messaggi.

```mermaid
erDiagram
    aree ||--o{ rda : "area_id (logica)"
    articoli ||--o{ rda_righe : "articolo_id"
    aziende ||--o{ rda : "azienda_id"
    cantieri ||--o{ rda : "cantiere_id (logica)"
    divisioni ||--o{ rda : "divisione_id"
    fornitori ||--o{ rda : "fornitore_prop_id"
    fornitori ||--o{ rda_fornitori : "fornitore_id"
    fornitori ||--o{ rda_offerte : "fornitore_id"
    rda ||--o{ rda_eventi : "rda_id"
    rda ||--o{ rda_fornitori : "rda_id"
    rda ||--o{ rda_messaggi : "rda_id"
    rda ||--o{ rda_righe : "rda_id"
    rda_righe ||--o{ rda_offerte : "riga_id"
    utenti ||--o{ rda : "richiedente_id"
    utenti ||--o{ rda_eventi : "utente_id (logica)"
    utenti ||--o{ rda_messaggi : "utente_id (logica)"
```

### `rda`

Richieste d'acquisto (RdA).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `richiedente_id` | int(11) |  | \\N | → `utenti.id` |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri` (logica) |
| `oggetto` | varchar(200) |  | \\N |  |
| `descrizione` | text | sì | NULL |  |
| `data_esecuzione` | date | sì | NULL |  |
| `fornitore_prop_id` | int(11) | sì | NULL | → `fornitori.id` |
| `fornitore_prop` | varchar(200) |  | '' |  |
| `area_id` | int(11) | sì | NULL | → `aree` (logica) |
| `stato` | varchar(20) |  | 'bozza' |  |
| `parziale` | tinyint(1) |  | 0 |  |
| `data_pronto` | date | sì | NULL |  |
| `ritirato_il` | datetime | sì | NULL |  |
| `note_magazzino` | text | sì | NULL |  |
| `passo_aut` | tinyint(4) |  | 0 |  |
| `totale` | decimal(14,2) | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |

Univoci: `(azienda_id, anno, numero)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict); `fornitore_prop_id` → `fornitori` (vincolo FK, alla cancellazione: set null); `richiedente_id` → `utenti` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (relazione logica (gestita dal programma)); `area_id` → `aree` (relazione logica (gestita dal programma))

### `rda_righe`

Righe dell'RdA.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rda_id` | int(11) |  | \\N | → `rda.id` |
| `ordine` | smallint(6) |  | 0 |  |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `descrizione` | varchar(255) |  | \\N |  |
| `um` | varchar(10) |  | '' |  |
| `qta` | decimal(12,3) |  | \\N |  |
| `qta_disp` | decimal(12,3) | sì | NULL |  |
| `note` | varchar(255) |  | '' |  |
| `qta_evasa` | decimal(12,3) |  | 0.000 |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `rda_id` → `rda` (vincolo FK, alla cancellazione: cascade)

### `rda_fornitori`

Fornitori interpellati per l'RdA.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `rda_id` | int(11) |  | \\N | **PK** → `rda.id` |
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `consegna` | date | sì | NULL |  |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Relazioni: `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `rda_id` → `rda` (vincolo FK, alla cancellazione: cascade)

### `rda_offerte`

Offerte ricevute.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `riga_id` | int(11) |  | \\N | **PK** → `rda_righe.id` |
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `prezzo` | decimal(12,4) |  | \\N |  |
| `scelta` | tinyint(1) |  | 0 |  |

Relazioni: `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `riga_id` → `rda_righe` (vincolo FK, alla cancellazione: cascade)

### `rda_eventi`

Eventi del flusso autorizzativo dell'RdA.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rda_id` | int(11) |  | \\N | → `rda.id` |
| `ts` | datetime |  | \\N |  |
| `utente_id` | int(11) | sì | NULL | → `utenti` (logica) |
| `utente` | varchar(120) |  | '' |  |
| `azione` | varchar(30) |  | \\N |  |
| `da_stato` | varchar(20) |  | '' |  |
| `a_stato` | varchar(20) |  | '' |  |
| `nota` | text | sì | NULL |  |
| `passo` | tinyint(4) | sì | NULL |  |

Relazioni: `rda_id` → `rda` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (relazione logica (gestita dal programma))

### `rda_messaggi`

Messaggi (chat) dell'RdA.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rda_id` | int(11) |  | \\N | → `rda.id` |
| `ts` | datetime |  | \\N |  |
| `utente_id` | int(11) | sì | NULL | → `utenti` (logica) |
| `utente` | varchar(120) |  | '' |  |
| `testo` | text |  | \\N |  |

Relazioni: `rda_id` → `rda` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (relazione logica (gestita dal programma))

## Strade e autostrade

Accordi quadro, attuativi e ODL (tre tabelle separate, senza albero) e cantieri della divisione Strade, collegati con tre campi.

```mermaid
erDiagram
    aree ||--o{ str_cantieri : "area_id"
    articoli ||--o{ str_prest_righe : "articolo_id"
    attrezzature ||--o{ str_prest_righe : "attrezzatura_id"
    aziende ||--o{ str_accordi_quadro : "azienda_id"
    aziende ||--o{ str_attuativi : "azienda_id"
    aziende ||--o{ str_cantieri : "azienda_id"
    aziende ||--o{ str_contabilita : "azienda_id"
    aziende ||--o{ str_costi_orari : "azienda_id"
    aziende ||--o{ str_listini : "azienda_id"
    aziende ||--o{ str_odl : "azienda_id"
    aziende ||--o{ str_prestazioni : "azienda_id"
    aziende ||--o{ str_voci : "azienda_id"
    clienti ||--o{ str_accordi_quadro : "committente_id"
    clienti ||--o{ str_attuativi : "committente_id"
    clienti ||--o{ str_cantieri : "committente_id"
    clienti ||--o{ str_listini : "committente_id"
    clienti ||--o{ str_odl : "committente_id"
    fornitori ||--o{ str_prest_righe : "fornitore_id"
    mezzi ||--o{ str_prest_righe : "mezzo_id"
    str_accordi_quadro ||--o{ str_attuativi : "aq_id"
    str_accordi_quadro ||--o{ str_cantieri : "aq_id"
    str_attuativi ||--o{ str_cantieri : "att_id"
    str_attuativi ||--o{ str_odl : "att_id"
    str_autostrade ||--o{ str_cantieri : "autostrada_id"
    str_autostrade ||--o{ str_prestazioni : "autostrada_id"
    str_cantieri ||--o{ str_contabilita : "cantiere_id"
    str_cantieri ||--o{ str_prestazioni : "cantiere_id"
    str_dipendenti ||--o{ str_prest_righe : "dipendente_id"
    str_dipendenti ||--o{ str_prest_righe : "operatore_id"
    str_listini ||--o{ str_accordi_quadro : "listino_id"
    str_listini ||--o{ str_attuativi : "listino_id"
    str_listini ||--o{ str_contabilita : "listino_id"
    str_listini ||--o{ str_listino_righe : "listino_id"
    str_listini ||--o{ str_odl : "listino_id"
    str_odl ||--o{ str_cantieri : "odl_id"
    str_prestazioni ||--o{ str_prest_righe : "prestazione_id"
    str_voci ||--o{ str_contabilita : "voce_id"
    str_voci ||--o{ str_listino_righe : "voce_id"
```

### `str_accordi_quadro`

Strade: accordi quadro del committente (codice, CIG/CUP, importo, date, stato, listino_id).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `committente_id` | int(11) |  | \\N | → `clienti.id` |
| `codice` | varchar(60) |  | \\N |  |
| `codice_committente` | varchar(80) |  | '' |  |
| `descrizione` | varchar(255) |  | \\N |  |
| `cig` | varchar(20) |  | '' |  |
| `cup` | varchar(20) |  | '' |  |
| `importo` | decimal(14,2) | sì | NULL |  |
| `data_stipula` | date | sì | NULL |  |
| `data_inizio` | date | sì | NULL |  |
| `data_scadenza` | date | sì | NULL |  |
| `stato` | varchar(12) |  | 'attivo' |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `listino_id` | int(11) | sì | NULL | → `str_listini.id` |
| `convalidatore` | varchar(100) |  | '' |  |
| `baw_cantiere` | varchar(40) |  | '' |  |
| `baw_cantiere_scad` | date | sì | NULL |  |
| `baw_mezzi` | varchar(40) |  | '' |  |
| `baw_mezzi_scad` | date | sì | NULL |  |

Univoci: `(azienda_id, committente_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `listino_id` → `str_listini` (vincolo FK, alla cancellazione: restrict)

### `str_attuativi`

Strade: attuativi del committente; aq_id = accordo quadro richiamato; listino_id = listino collegato.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `committente_id` | int(11) |  | \\N | → `clienti.id` |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `codice` | varchar(60) |  | \\N |  |
| `codice_committente` | varchar(80) |  | '' |  |
| `descrizione` | varchar(255) |  | \\N |  |
| `cig` | varchar(20) |  | '' |  |
| `cup` | varchar(20) |  | '' |  |
| `importo` | decimal(14,2) | sì | NULL |  |
| `data_stipula` | date | sì | NULL |  |
| `data_inizio` | date | sì | NULL |  |
| `data_scadenza` | date | sì | NULL |  |
| `stato` | varchar(12) |  | 'attivo' |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `listino_id` | int(11) | sì | NULL | → `str_listini.id` |
| `convalidatore` | varchar(100) |  | '' |  |
| `baw_cantiere` | varchar(40) |  | '' |  |
| `baw_cantiere_scad` | date | sì | NULL |  |
| `baw_mezzi` | varchar(40) |  | '' |  |
| `baw_mezzi_scad` | date | sì | NULL |  |

Univoci: `(azienda_id, committente_id, codice)`

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `listino_id` → `str_listini` (vincolo FK, alla cancellazione: restrict)

### `str_odl`

Strade: ordini di lavoro (ODL); att_id = attuativo richiamato; codice_committente = numero ODL del cliente; listino_id.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `committente_id` | int(11) |  | \\N | → `clienti.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `codice` | varchar(60) |  | \\N |  |
| `codice_committente` | varchar(80) |  | '' |  |
| `descrizione` | varchar(255) |  | \\N |  |
| `cig` | varchar(20) |  | '' |  |
| `cup` | varchar(20) |  | '' |  |
| `importo` | decimal(14,2) | sì | NULL |  |
| `data_stipula` | date | sì | NULL |  |
| `data_inizio` | date | sì | NULL |  |
| `data_scadenza` | date | sì | NULL |  |
| `stato` | varchar(12) |  | 'attivo' |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `listino_id` | int(11) | sì | NULL | → `str_listini.id` |

Univoci: `(azienda_id, committente_id, codice)`

Relazioni: `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `listino_id` → `str_listini` (vincolo FK, alla cancellazione: restrict)

### `str_cantieri`

Strade: cantieri del committente, collegati con tre campi indipendenti ad accordo quadro (aq_id), attuativo (att_id) e ODL (odl_id); gruppo (area).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(40) |  | \\N |  |
| `codice_project` | varchar(40) | sì | NULL |  |
| `codice_committente` | varchar(80) |  | '' |  |
| `descrizione` | varchar(255) |  | \\N |  |
| `descrizione_lunga` | text | sì | NULL |  |
| `latitudine` | decimal(10,7) | sì | NULL |  |
| `longitudine` | decimal(10,7) | sì | NULL |  |
| `autostrada_id` | int(11) | sì | NULL | → `str_autostrade.id` |
| `carreggiata` | varchar(12) |  | '' |  |
| `pkm_da` | decimal(8,3) | sì | NULL |  |
| `pkm_a` | decimal(8,3) | sì | NULL |  |
| `committente_id` | int(11) |  | \\N | → `clienti.id` |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `odl_id` | int(11) | sì | NULL | → `str_odl.id` |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `importo_stimato` | decimal(14,2) | sì | NULL |  |
| `prev_inizio` | date | sì | NULL |  |
| `prev_fine` | date | sì | NULL |  |
| `prog_inizio` | date | sì | NULL |  |
| `prog_fine` | date | sì | NULL |  |
| `eff_inizio` | date | sì | NULL |  |
| `eff_fine` | date | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`; `(azienda_id, codice_project)`

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: restrict); `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: restrict); `autostrada_id` → `str_autostrade` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `odl_id` → `str_odl` (vincolo FK, alla cancellazione: restrict)

### `str_voci`

Strade: voci di elenco prezzi (codice, descrizione, unità di misura), distinte dagli articoli di magazzino.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(40) |  | \\N |  |
| `descrizione` | text |  | \\N |  |
| `um` | varchar(12) |  | '' |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_listini`

Strade: listini dell elenco prezzi con % di ribasso; si collegano ad accordi quadro, attuativi o ODL (colonna listino_id) e valgono per i loro cantieri.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(40) |  | \\N |  |
| `nome` | varchar(200) |  | \\N |  |
| `committente_id` | int(11) | sì | NULL | → `clienti.id` |
| `ribasso` | decimal(7,4) |  | 0.0000 |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict)

### `str_listino_righe`

Strade: prezzo di ogni voce nel listino (il netto si ottiene applicando il ribasso del listino).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `listino_id` | int(11) |  | \\N | → `str_listini.id` |
| `voce_id` | int(11) |  | \\N | → `str_voci.id` |
| `prezzo` | decimal(14,4) |  | \\N |  |

Univoci: `(listino_id, voce_id)`

Relazioni: `listino_id` → `str_listini` (vincolo FK, alla cancellazione: cascade); `voce_id` → `str_voci` (vincolo FK, alla cancellazione: restrict)

### `str_prestazioni`

Strade: documenti prestazione (uno o più per giorno e cantiere, numero P anno/n): data di esecuzione, descrizione e meteo del giorno da Open-Meteo (min/max, condizioni, pioggia, vento, link, dati orari in meteo_dati; la scheda SVG è tra gli allegati str_prest).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `cantiere_id` | int(11) |  | \\N | → `str_cantieri.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `data` | date |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `autostrada_id` | int(11) | sì | NULL | → `str_autostrade.id` |
| `carreggiata` | varchar(12) |  | '' |  |
| `pkm_da` | decimal(8,3) | sì | NULL |  |
| `pkm_a` | decimal(8,3) | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `meteo_tmin` | decimal(4,1) | sì | NULL |  |
| `meteo_tmax` | decimal(4,1) | sì | NULL |  |
| `meteo_codice` | smallint(6) | sì | NULL |  |
| `meteo_descr` | varchar(120) |  | '' |  |
| `meteo_pioggia` | decimal(6,1) | sì | NULL |  |
| `meteo_vento` | decimal(5,1) | sì | NULL |  |
| `meteo_link` | varchar(600) |  | '' |  |
| `meteo_dati` | mediumtext | sì | NULL |  |
| `meteo_il` | datetime | sì | NULL |  |
| `meteo_errore` | varchar(255) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `versione` | int(11) |  | 1 |  |
| `caposquadra_id` | int(11) | sì | NULL |  |
| `furgone_id` | int(11) | sì | NULL |  |
| `meteo_lat` | decimal(9,6) | sì | NULL |  |
| `meteo_lon` | decimal(9,6) | sì | NULL |  |
| `meteo_fonte` | varchar(20) |  | '' |  |

Univoci: `(azienda_id, anno, numero)`

Relazioni: `autostrada_id` → `str_autostrade` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: restrict)

### `str_prest_righe`

Strade: righe del documento prestazione: personale (dipendente e ore), mezzo e attrezzatura (ore), materiale (da magazzino, da mezzo, da ordine o DDT del fornitore) e noleggio, con quantità, U.M., costo unitario, fornitore e documento.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `prestazione_id` | int(11) |  | \\N | → `str_prestazioni.id` |
| `tipo` | enum('personale','mezzo','attrezzatura','materiale','noleggio') |  | \\N |  |
| `dipendente_id` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `attrezzatura_id` | int(11) | sì | NULL | → `attrezzature.id` |
| `operatore_id` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `origine` | varchar(12) |  | '' |  |
| `descrizione` | varchar(255) |  | '' |  |
| `quantita` | decimal(12,3) |  | 0.000 |  |
| `um` | varchar(12) |  | '' |  |
| `costo_unitario` | decimal(14,4) | sì | NULL |  |
| `documento` | varchar(80) |  | '' |  |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |
| `avvisi` | varchar(500) |  | '' |  |
| `ore_da_dip` | tinyint(1) |  | 0 |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: restrict); `operatore_id` → `str_dipendenti` (vincolo FK, alla cancellazione: restrict); `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: cascade)

### `str_costi_orari`

Strade: costo orario per mese e anno di ogni dipendente, mezzo e attrezzatura (genere + ref_id); valorizza le ore dei documenti prestazione.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `genere` | enum('dipendente','mezzo','attrezzatura') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `costo` | decimal(10,4) |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, genere, ref_id, anno, mese)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_contabilita`

Strade: contabilità del cantiere per giorno sulle voci di elenco prezzi: quantità, prezzo e ribasso copiati dal listino del cantiere al salvataggio (origine manuale o ai).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `cantiere_id` | int(11) |  | \\N | → `str_cantieri.id` |
| `data` | date |  | \\N |  |
| `voce_id` | int(11) |  | \\N | → `str_voci.id` |
| `quantita` | decimal(14,3) |  | \\N |  |
| `prezzo` | decimal(14,4) |  | \\N |  |
| `ribasso` | decimal(7,4) |  | 0.0000 |  |
| `listino_id` | int(11) | sì | NULL | → `str_listini.id` |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |
| `origine` | varchar(12) |  | 'manuale' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: restrict); `listino_id` → `str_listini` (vincolo FK, alla cancellazione: set null); `voce_id` → `str_voci` (vincolo FK, alla cancellazione: restrict)

## Personale Strade

Anagrafica del personale della divisione Strade (separata dai dipendenti Facility), documenti con storico, formazione, abilitazioni e permessi a manovre.

```mermaid
erDiagram
    aree ||--o{ str_dip_aree : "area_id"
    aree ||--o{ str_dipendenti : "area_id"
    aziende ||--o{ str_alloggi : "azienda_id"
    aziende ||--o{ str_ccnl : "azienda_id"
    aziende ||--o{ str_dipendenti : "azienda_id"
    aziende ||--o{ str_doc_tipi : "azienda_id"
    aziende ||--o{ str_tabelle : "azienda_id"
    doc_categorie ||--o{ str_doc_tipi : "categoria_id"
    str_accordi_quadro ||--o{ str_dip_doc : "aq_id"
    str_alloggi ||--o{ str_dipendenti : "alloggio_id"
    str_attuativi ||--o{ str_dip_doc : "att_id"
    str_ccnl ||--o{ str_ccnl_livelli : "ccnl_id"
    str_ccnl_livelli ||--o{ str_dip_doc : "ccnl_livello_id"
    str_dipendenti ||--o{ str_dip_aree : "dipendente_id"
    str_dipendenti ||--o{ str_dip_doc : "dipendente_id"
    str_doc_tipi ||--o{ str_dip_doc : "tipo_id"
    str_doc_tipi ||--o{ str_risorsa_abilitazioni : "tipo_id"
    str_tabelle ||--o{ str_dipendenti : "cittadinanza_id"
    str_tabelle ||--o{ str_dipendenti : "luogo_nascita_id"
    str_tabelle ||--o{ str_dipendenti : "mansione_id"
    utenti ||--o{ str_dipendenti : "utente_id"
```

### `str_dipendenti`

Personale Strade: anagrafica (codice Project, cognome, nome, CF, nascita, cittadinanza, contatti, indirizzo di residenza, mansione e dettagli, alloggio, area principale, taglie, stato in forza/cessato). I campi indicati nell impostazione str_campi_sensibili_<azienda> sono visibili solo con il permesso dei dati sensibili.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice_project` | varchar(20) | sì | NULL |  |
| `cognome` | varchar(80) |  | \\N |  |
| `nome` | varchar(80) |  | '' |  |
| `sesso` | char(1) |  | '' |  |
| `codice_fiscale` | varchar(16) |  | '' |  |
| `data_nascita` | date | sì | NULL |  |
| `luogo_nascita_id` | int(11) | sì | NULL | → `str_tabelle.id` |
| `cittadinanza_id` | int(11) | sì | NULL | → `str_tabelle.id` |
| `email` | varchar(160) |  | '' |  |
| `telefono` | varchar(40) |  | '' |  |
| `indirizzo` | varchar(200) |  | '' |  |
| `cap` | varchar(10) |  | '' |  |
| `comune` | varchar(100) |  | '' |  |
| `provincia` | varchar(4) |  | '' |  |
| `mansione_id` | int(11) | sì | NULL | → `str_tabelle.id` |
| `dettagli_mansione` | varchar(255) |  | '' |  |
| `alloggio_id` | int(11) | sì | NULL | → `str_alloggi.id` |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `taglia_scarpe_id` | int(11) | sì | NULL |  |
| `taglia_giubbotto_id` | int(11) | sì | NULL |  |
| `taglia_maglia_id` | int(11) | sì | NULL |  |
| `taglia_pantaloni_id` | int(11) | sì | NULL |  |
| `stato` | enum('in_forza','cessato','potenziale') |  | 'in_forza' |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `versione` | int(11) |  | 1 |  |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `caposquadra` | tinyint(1) |  | 0 |  |
| `timbra_fisso` | tinyint(1) |  | 0 |  |
| `timbra_luogo` | varchar(150) |  | '' |  |
| `timbra_lat` | decimal(9,6) | sì | NULL |  |
| `timbra_lon` | decimal(9,6) | sì | NULL |  |
| `token_timbra` | varchar(40) | sì | NULL |  |

Univoci: `(token_timbra)`; `(azienda_id, codice_project)`

Relazioni: `alloggio_id` → `str_alloggi` (vincolo FK, alla cancellazione: restrict); `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cittadinanza_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `luogo_nascita_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `mansione_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `utente_id` → `utenti` (vincolo FK, alla cancellazione: set null)

### `str_dip_aree`

Personale Strade: aree del dipendente (più di una): decidono quali capi cantiere lo vedono.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `dipendente_id` | int(11) |  | \\N | **PK** → `str_dipendenti.id` |
| `area_id` | int(11) |  | \\N | **PK** → `aree.id` |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: cascade); `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: cascade)

### `str_dip_doc`

Personale Strade: documenti del dipendente con storico: data, scadenza, data prevista, stato, numero, ore, livello, rischio, tronco, accordo quadro/attuativo (permessi a manovre), CCNL e livello (assunzione), categorie della patente, giudizio e limitazioni (visita medica, ordine di servizio); padre_id collega proroghe/variazioni all assunzione.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `dipendente_id` | int(11) |  | \\N | → `str_dipendenti.id` |
| `tipo_id` | int(11) |  | \\N | → `str_doc_tipi.id` |
| `padre_id` | int(11) | sì | NULL | → `str_dip_doc.id` |
| `data` | date | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `prevista` | date | sì | NULL |  |
| `stato` | varchar(30) |  | '' |  |
| `numero` | varchar(60) |  | '' |  |
| `ore` | decimal(6,1) | sì | NULL |  |
| `livello` | varchar(40) |  | '' |  |
| `rischio` | varchar(20) |  | '' |  |
| `tronco` | varchar(20) |  | '' |  |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `contratto_cliente` | varchar(60) |  | '' |  |
| `ccnl_livello_id` | int(11) | sì | NULL | → `str_ccnl_livelli.id` |
| `tipo_contratto` | varchar(30) |  | '' |  |
| `categorie` | text | sì | NULL |  |
| `giudizio` | varchar(60) |  | '' |  |
| `limitazioni` | text | sì | NULL |  |
| `descrizione` | text | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `origine` | varchar(12) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `tag` | varchar(500) |  | '' |  |

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: restrict); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: restrict); `ccnl_livello_id` → `str_ccnl_livelli` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: cascade); `padre_id` → `str_dip_doc` (vincolo FK, alla cancellazione: cascade); `tipo_id` → `str_doc_tipi` (vincolo FK, alla cancellazione: restrict)

### `str_doc_tipi`

Personale Strade: tipi di documento configurabili: gruppo, campi usati, validità in mesi, sensibile (visibile solo con il permesso dei dati sensibili), colonna nel riepilogo; speciale = comportamento di sistema (patente, assunzione, variazione, visita, ods, permesso); categoria_id = sottocategoria della gestione documentale (sotto Personale e mezzi).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(30) |  | \\N |  |
| `nome` | varchar(120) |  | \\N |  |
| `gruppo` | varchar(40) |  | 'Formazione' |  |
| `speciale` | varchar(20) |  | '' |  |
| `campi` | varchar(255) |  | 'scadenza,prevista' |  |
| `validita_mesi` | smallint(6) | sì | NULL |  |
| `rinnovo` | varchar(10) |  | 'nuovo' |  |
| `sensibile` | tinyint(1) |  | 0 |  |
| `in_riepilogo` | tinyint(1) |  | 1 |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `categoria_id` | int(11) | sì | NULL | → `doc_categorie.id` |
| `occorrente` | text | sì | NULL |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `categoria_id` → `doc_categorie` (vincolo FK, alla cancellazione: set null)

### `str_tabelle`

Personale Strade: valori tabellati (mansioni, dettagli mansione, cittadinanze, comuni/stati di nascita con codice catastale, taglie).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `tipo` | varchar(30) |  | \\N |  |
| `valore` | varchar(150) |  | \\N |  |
| `codice` | varchar(20) |  | '' |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |

Univoci: `(azienda_id, tipo, valore)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_alloggi`

Personale Strade: alloggi aziendali.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `nome` | varchar(100) |  | \\N |  |
| `indirizzo` | varchar(200) |  | '' |  |
| `posti` | smallint(6) | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, nome)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_ccnl`

Personale Strade: CCNL con variante territoriale (testo allegato).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `nome` | varchar(100) |  | \\N |  |
| `variante` | varchar(60) |  | '' |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, nome, variante)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_ccnl_livelli`

Personale Strade: livelli e qualifiche del CCNL.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `ccnl_id` | int(11) |  | \\N | → `str_ccnl.id` |
| `livello` | varchar(40) |  | \\N |  |
| `qualifica` | varchar(80) |  | '' |  |
| `descrizione` | varchar(200) |  | '' |  |
| `ordine` | int(11) |  | 0 |  |

Univoci: `(ccnl_id, livello, qualifica)`

Relazioni: `ccnl_id` → `str_ccnl` (vincolo FK, alla cancellazione: cascade)

### `str_risorsa_abilitazioni`

Strade: abilitazioni documentali richieste per usare un mezzo o un attrezzatura (tipo di documento ed eventuale categoria di patente).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `genere` | enum('mezzo','attrezzatura') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `tipo_id` | int(11) |  | \\N | → `str_doc_tipi.id` |
| `categoria` | varchar(10) |  | '' |  |

Univoci: `(genere, ref_id, tipo_id, categoria)`

Relazioni: `tipo_id` → `str_doc_tipi` (vincolo FK, alla cancellazione: cascade)

## Documenti e allegati

Tutti i file caricati (allegati, con tipo e riferimento), archivio documentale con categorie a due livelli e collegamenti a più oggetti.

```mermaid
erDiagram
    allegati ||--o{ documenti_link : "allegato_id"
    aziende ||--o{ allegati : "azienda_id (logica)"
    divisioni ||--o{ allegati : "divisione_id (logica)"
    divisioni ||--o{ doc_categorie : "divisione_id (logica)"
    doc_categorie ||--o{ allegati : "categoria_id (logica)"
    doc_categorie ||--o{ allegati : "tipo_allegato_id"
```

### `allegati`

Tutti i file caricati: tipo (contratto, richiesta, documento, …) + ref_id, nome, dimensione, azienda e divisione; categoria_id (archivio) e tipo_allegato_id (sottocategoria di doc_categorie per allegati di richieste e rapportini).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `tipo` | enum('richiesta','rapportino','cliente','prev_stampa','prev_corredo','prev_pdf','segnalazione','contr_stampa','contr_corredo','contr_pdf','documento','str_nodo','str_aq','str_att','str_odl','str_prest','str_dipdoc','str_ccnl','str_cantiere','str_fornitore','art_tecnica','art_sicurezza','rda','str_hr_rich','str_hr_modello','str_hr_firma','str_hr_lettera','str_prog','str_anomalia','str_mezzo','str_segn','str_segn_img') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `nome` | varchar(200) |  | \\N |  |
| `file` | varchar(120) |  | \\N |  |
| `mime` | varchar(80) |  | \\N |  |
| `dimensione` | int(11) |  | \\N |  |
| `caricato` | datetime |  | current_timestamp() |  |
| `caricato_da` | varchar(60) |  | '' |  |
| `tipo_allegato_id` | int(11) | sì | NULL | → `doc_categorie.id` |
| `ordine` | int(11) |  | 0 |  |
| `gruppo` | varchar(5) |  | '' |  |
| `categoria_id` | int(11) | sì | NULL | → `doc_categorie` (logica) |
| `descrizione` | varchar(255) |  | '' |  |
| `data_doc` | date | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |
| `divisione_id` | int(11) | sì | NULL | → `divisioni` (logica) |

Relazioni: `tipo_allegato_id` → `doc_categorie` (vincolo FK, alla cancellazione: set null); `categoria_id` → `doc_categorie` (relazione logica (gestita dal programma)); `azienda_id` → `aziende` (relazione logica (gestita dal programma)); `divisione_id` → `divisioni` (relazione logica (gestita dal programma))

### `documenti_link`

Collegamenti di un documento dell'archivio a più oggetti (cliente, cantiere, contratto, …).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `allegato_id` | int(11) |  | \\N | → `allegati.id` |
| `oggetto` | enum('cliente','cantiere','destinazione','contratto','preventivo','richiesta','rapportino','segnalazione','dipendente','str_cantiere','str_contratto','str_aq','str_att','str_odl','str_dipendente','fornitore','articolo','rda') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |

Univoci: `(allegato_id, oggetto, ref_id)`

Relazioni: `allegato_id` → `allegati` (vincolo FK, alla cancellazione: cascade)

### `doc_categorie`

Categorie e sottocategorie di tutti i documenti (due livelli). ambito: archivio, cliente (tipi dei documenti dei clienti, con campi_contratto) o richiesta (tipi degli allegati delle richieste extra, con in_fatturazione).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(80) |  | \\N |  |
| `padre_id` | int(11) | sì | NULL | → `doc_categorie.id` |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `divisione_id` | int(11) | sì | NULL | → `divisioni` (logica) |
| `ambito` | varchar(20) |  | 'archivio' |  |
| `in_fatturazione` | tinyint(1) |  | 0 |  |
| `campi_contratto` | tinyint(1) |  | 0 |  |
| `tipo_vecchio_id` | int(11) | sì | NULL |  |

Relazioni: `padre_id` → `doc_categorie` (vincolo FK, alla cancellazione: cascade); `divisione_id` → `divisioni` (relazione logica (gestita dal programma))

### `tipi_allegato`

Tipi di allegato della versione precedente: dalla v81 sono sottocategorie di doc_categorie (tipo_vecchio_id); tabella conservata solo come storico.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(60) |  | \\N |  |
| `in_fatturazione` | tinyint(1) |  | 1 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `ambito` | enum('richiesta','cliente') |  | 'richiesta' |  |
| `campi_contratto` | tinyint(1) |  | 0 |  |

Univoci: `(nome)`

## Altre tabelle



```mermaid
erDiagram
    aree ||--o{ attrezzature : "area_id"
    aree ||--o{ md_teste : "area_id"
    aree ||--o{ mezzi : "area_id"
    aree ||--o{ str_hr_richieste : "area_id"
    aree ||--o{ str_magazzini : "area_id"
    aree ||--o{ str_magazzino_aree : "area_id"
    aree ||--o{ str_prog_squadre : "area_id"
    aree ||--o{ str_risorsa_aree : "area_id"
    articoli ||--o{ articoli_divisioni : "articolo_id"
    articoli ||--o{ md_righe : "articolo_id"
    articoli ||--o{ str_bt_righe : "articolo_id"
    articoli ||--o{ str_movimenti : "articolo_id"
    articoli ||--o{ str_prog_materiali : "articolo_id"
    articoli ||--o{ str_rmag_righe : "articolo_id"
    attrezzature ||--o{ attrezzature_divisioni : "attrezzatura_id"
    aziende ||--o{ attrezzature : "azienda_id"
    aziende ||--o{ md_causali : "azienda_id"
    aziende ||--o{ md_teste : "azienda_id"
    aziende ||--o{ md_tipi : "azienda_id"
    aziende ||--o{ mezzi : "azienda_id"
    aziende ||--o{ storico_modifiche : "azienda_id (logica)"
    aziende ||--o{ str_anomalie : "azienda_id"
    aziende ||--o{ str_bt : "azienda_id"
    aziende ||--o{ str_eventi : "azienda_id"
    aziende ||--o{ str_forn_listino : "azienda_id"
    aziende ||--o{ str_gps : "azienda_id"
    aziende ||--o{ str_hr_lettere : "azienda_id"
    aziende ||--o{ str_hr_modelli : "azienda_id"
    aziende ||--o{ str_hr_richieste : "azienda_id"
    aziende ||--o{ str_magazzini : "azienda_id"
    aziende ||--o{ str_movimenti : "azienda_id"
    aziende ||--o{ str_ore_scelte : "azienda_id"
    aziende ||--o{ str_prog_log : "azienda_id (logica)"
    aziende ||--o{ str_prog_squadre : "azienda_id"
    aziende ||--o{ str_rmag : "azienda_id"
    aziende ||--o{ str_rp : "azienda_id"
    aziende ||--o{ str_segn_doc : "azienda_id"
    aziende ||--o{ str_sic_schede : "azienda_id"
    aziende ||--o{ str_timbrature : "azienda_id"
    clienti ||--o{ clienti_divisioni : "cliente_id"
    clienti ||--o{ md_teste : "cliente_id"
    clienti ||--o{ str_segn_doc : "cliente_id"
    dipendenti ||--o{ str_evento_avvisi : "dipendente_id (logica)"
    divisioni ||--o{ articoli_divisioni : "divisione_id"
    divisioni ||--o{ attrezzature_divisioni : "divisione_id"
    divisioni ||--o{ clienti_divisioni : "divisione_id"
    divisioni ||--o{ fornitori_divisioni : "divisione_id"
    divisioni ||--o{ mezzi_divisioni : "divisione_id"
    fornitori ||--o{ fornitori_divisioni : "fornitore_id"
    fornitori ||--o{ md_teste : "fornitore_id"
    fornitori ||--o{ str_eventi : "fornitore_id"
    fornitori ||--o{ str_forn_listino : "fornitore_id"
    fornitori ||--o{ str_rp : "fornitore_id"
    md_causali ||--o{ md_teste : "causale_id"
    md_teste ||--o{ md_righe : "testa_id"
    md_tipi ||--o{ md_teste : "tipo_id"
    mezzi ||--o{ mezzi_divisioni : "mezzo_id"
    mezzi ||--o{ str_anomalie : "mezzo_id"
    mezzi ||--o{ str_bt : "mezzo_id"
    mezzi ||--o{ str_gps : "mezzo_id"
    mezzi ||--o{ str_rmag : "mezzo_id"
    rda ||--o{ md_teste : "rda_id"
    rda_righe ||--o{ md_righe : "origine_rda_riga_id"
    str_autostrade ||--o{ str_autostrade_cippi : "autostrada_id"
    str_autostrade ||--o{ str_prog_squadre : "autostrada_id"
    str_bt ||--o{ str_bt_righe : "bt_id"
    str_bt ||--o{ str_rmag : "bt_id"
    str_cantieri ||--o{ md_righe : "cantiere_id"
    str_cantieri ||--o{ md_teste : "cantiere_id"
    str_cantieri ||--o{ str_anomalie : "cantiere_id"
    str_cantieri ||--o{ str_ore_scelte : "cantiere_id"
    str_cantieri ||--o{ str_prog_squadre : "cantiere_id"
    str_cantieri ||--o{ str_rmag : "cantiere_id"
    str_cantieri ||--o{ str_sic_schede : "cantiere_id"
    str_cantieri ||--o{ str_timbrature : "cantiere_id"
    str_ccnl ||--o{ str_hr_lettere : "ccnl_id"
    str_ccnl_livelli ||--o{ str_hr_lettere : "ccnl_livello_id"
    str_dip_doc ||--o{ str_dip_doc_rinnovi : "doc_id"
    str_dip_doc ||--o{ str_evento_part : "doc_id"
    str_dip_doc ||--o{ str_hr_lettere : "doc_id"
    str_dipendenti ||--o{ md_teste : "caposquadra_id"
    str_dipendenti ||--o{ str_anomalie : "dipendente_id"
    str_dipendenti ||--o{ str_bt : "caposquadra_id"
    str_dipendenti ||--o{ str_evento_part : "dipendente_id"
    str_dipendenti ||--o{ str_gps : "dipendente_id"
    str_dipendenti ||--o{ str_hr_candidati : "dipendente_id"
    str_dipendenti ||--o{ str_hr_lettere : "dipendente_id"
    str_dipendenti ||--o{ str_ore_scelte : "dipendente_id"
    str_dipendenti ||--o{ str_prog_log : "dipendente_id"
    str_dipendenti ||--o{ str_prog_membri : "dipendente_id"
    str_dipendenti ||--o{ str_prog_risorse : "dipendente_id"
    str_dipendenti ||--o{ str_prog_squadre : "presa_da"
    str_dipendenti ||--o{ str_rmag : "caposquadra_id"
    str_dipendenti ||--o{ str_sic_schede : "dipendente_id"
    str_dipendenti ||--o{ str_timbrature : "dipendente_id"
    str_doc_tipi ||--o{ str_eventi : "tipo_id"
    str_eventi ||--o{ str_evento_avvisi : "evento_id"
    str_eventi ||--o{ str_evento_costi : "evento_id"
    str_eventi ||--o{ str_evento_part : "evento_id"
    str_forn_listino ||--o{ str_evento_costi : "voce_id"
    str_hr_candidati ||--o{ str_hr_lettere : "candidato_id"
    str_hr_modelli ||--o{ str_hr_lettere : "modello_id"
    str_hr_richieste ||--o{ str_hr_candidati : "richiesta_id"
    str_hr_richieste ||--o{ str_hr_lettere : "richiesta_id"
    str_magazzini ||--o{ str_bt : "magazzino_id"
    str_magazzini ||--o{ str_magazzino_aree : "magazzino_id"
    str_magazzini ||--o{ str_magazzino_utenti : "magazzino_id"
    str_magazzini ||--o{ str_rmag : "magazzino_id"
    str_prestazioni ||--o{ md_teste : "prestazione_id"
    str_prestazioni ||--o{ str_sic_schede : "prestazione_id"
    str_prog_squadre ||--o{ md_teste : "squadra_id"
    str_prog_squadre ||--o{ str_prog_log : "squadra_id"
    str_prog_squadre ||--o{ str_prog_materiali : "squadra_id"
    str_prog_squadre ||--o{ str_prog_membri : "squadra_id"
    str_prog_squadre ||--o{ str_prog_risorse : "squadra_id"
    str_prog_squadre ||--o{ str_prog_segn : "squadra_id"
    str_prog_squadre ||--o{ str_rmag : "squadra_id"
    str_rmag ||--o{ str_rmag_righe : "rmag_id"
    str_rp ||--o{ str_eventi : "rp_id"
    str_segn_doc ||--o{ str_segn_righe : "doc_id"
    str_segn_righe ||--o{ str_prog_segn : "riga_id"
    str_sic_schede ||--o{ str_sic_risposte : "scheda_id"
    str_timbrature ||--o{ str_sic_schede : "timbratura_id"
    str_voci ||--o{ md_righe : "voce_id"
    utenti ||--o{ str_magazzino_utenti : "utente_id"
```

### `articoli_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `attrezzature`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(40) |  | \\N |  |
| `descrizione` | varchar(200) |  | \\N |  |
| `matricola` | varchar(60) |  | '' |  |
| `tipo` | varchar(80) |  | '' |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `costo_orario` | decimal(10,4) | sì | NULL |  |
| `codice_project` | varchar(20) | sì | NULL |  |
| `stato` | varchar(16) |  | 'in_forza' |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `ubicazione` | varchar(255) |  | '' |  |
| `cespite` | varchar(30) |  | '' |  |
| `accessori` | text | sì | NULL |  |
| `uso_manut` | varchar(20) |  | '' |  |
| `ce` | varchar(20) |  | '' |  |
| `data_acquisto` | date | sì | NULL |  |
| `costo_project` | decimal(10,4) | sì | NULL |  |
| `categoria_project` | varchar(10) |  | '' |  |
| `fine_utilizzo_project` | date | sì | NULL |  |

Univoci: `(azienda_id, codice)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `attrezzature_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `attrezzatura_id` | int(11) |  | \\N | **PK** → `attrezzature.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: cascade); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `clienti_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cliente_id` | int(11) |  | \\N | **PK** → `clienti.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |

Relazioni: `cliente_id` → `clienti` (vincolo FK, alla cancellazione: cascade); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `fornitori_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: cascade)

### `md_causali`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(120) |  | \\N |  |
| `da_tipo` | varchar(10) |  | '' |  |
| `a_tipo` | varchar(10) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `note` | varchar(255) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `md_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `ordine` | smallint(6) |  | 0 |  |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `descrizione` | varchar(255) |  | '' |  |
| `um` | varchar(12) |  | '' |  |
| `quantita` | decimal(12,3) |  | \\N |  |
| `qta_evasa` | decimal(12,3) |  | 0.000 |  |
| `chiusa` | tinyint(1) |  | 0 |  |
| `prezzo` | decimal(12,4) | sì | NULL |  |
| `sconto` | decimal(6,2) | sì | NULL |  |
| `iva` | decimal(5,2) | sì | NULL |  |
| `importo` | decimal(14,2) | sì | NULL |  |
| `cantiere_id` | int(11) | sì | NULL | → `str_cantieri.id` |
| `origine_riga_id` | int(11) | sì | NULL | → `md_righe.id` |
| `origine_rda_riga_id` | int(11) | sì | NULL | → `rda_righe.id` |
| `note` | varchar(255) |  | '' |  |
| `riservata` | tinyint(1) |  | 0 |  |
| `voce_id` | int(11) | sì | NULL | → `str_voci.id` |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: set null); `origine_rda_riga_id` → `rda_righe` (vincolo FK, alla cancellazione: set null); `origine_riga_id` → `md_righe` (vincolo FK, alla cancellazione: set null); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade); `voce_id` → `str_voci` (vincolo FK, alla cancellazione: set null)

### `md_teste`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `tipo_id` | int(11) |  | \\N | → `md_tipi.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `data` | date |  | \\N |  |
| `stato` | varchar(12) |  | 'bozza' |  |
| `causale_id` | int(11) | sì | NULL | → `md_causali.id` |
| `cliente_id` | int(11) | sì | NULL | → `clienti.id` |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `orig_tipo` | varchar(10) |  | '' |  |
| `orig_id` | int(11) | sì | NULL |  |
| `dest_tipo` | varchar(10) |  | '' |  |
| `dest_id` | int(11) | sì | NULL |  |
| `cantiere_id` | int(11) | sì | NULL | → `str_cantieri.id` |
| `caposquadra_id` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `squadra_id` | int(11) | sì | NULL | → `str_prog_squadre.id` |
| `rda_id` | int(11) | sì | NULL | → `rda.id` |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `riferimento` | varchar(80) |  | '' |  |
| `data_rif` | date | sì | NULL |  |
| `data_consegna` | date | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `totale` | decimal(14,2) | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `confermato_il` | datetime | sì | NULL |  |
| `confermato_da` | varchar(60) |  | '' |  |
| `prestazione_id` | int(11) | sì | NULL | → `str_prestazioni.id` |

Univoci: `(azienda_id, tipo_id, anno, numero)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: set null); `caposquadra_id` → `str_dipendenti` (vincolo FK, alla cancellazione: set null); `causale_id` → `md_causali` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: set null); `rda_id` → `rda` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: set null); `tipo_id` → `md_tipi` (vincolo FK, alla cancellazione: restrict)

### `md_tipi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(10) |  | \\N |  |
| `nome` | varchar(100) |  | \\N |  |
| `ciclo` | varchar(10) |  | \\N |  |
| `intestatario` | varchar(10) |  | '' |  |
| `causali` | varchar(200) |  | '' |  |
| `valorizzato` | tinyint(1) |  | 0 |  |
| `evadibile_da` | varchar(100) |  | '' |  |
| `destinazione` | varchar(10) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `ordine` | int(11) |  | 0 |  |
| `note` | varchar(255) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `mezzi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(40) |  | \\N |  |
| `descrizione` | varchar(200) |  | \\N |  |
| `targa` | varchar(20) |  | '' |  |
| `tipo` | varchar(80) |  | '' |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `costo_orario` | decimal(10,4) | sì | NULL |  |
| `furgone` | tinyint(1) |  | 0 |  |
| `caposquadra_id` | int(11) | sì | NULL |  |
| `codice_project` | varchar(20) | sì | NULL |  |
| `stato` | varchar(16) |  | 'in_forza' |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `ubicazione` | varchar(255) |  | '' |  |
| `uso` | varchar(120) |  | '' |  |
| `marca_modello` | varchar(150) |  | '' |  |
| `cespite` | varchar(30) |  | '' |  |
| `matricola_int` | varchar(30) |  | '' |  |
| `allegato` | varchar(255) |  | '' |  |
| `accessori` | text | sì | NULL |  |
| `portata` | varchar(60) |  | '' |  |
| `posti` | varchar(10) |  | '' |  |
| `euro` | varchar(10) |  | '' |  |
| `anno_imm` | smallint(6) | sì | NULL |  |
| `retrocamere` | varchar(60) |  | '' |  |
| `pmv` | varchar(60) |  | '' |  |
| `albo_rifiuti` | varchar(200) |  | '' |  |
| `scad_bollo` | date | sì | NULL |  |
| `scad_revisione` | date | sì | NULL |  |
| `scad_tachigrafo` | date | sì | NULL |  |
| `scad_leasing` | date | sì | NULL |  |
| `scad_assicurazione` | date | sì | NULL |  |
| `note_scadenze` | varchar(500) |  | '' |  |
| `collegamento` | varchar(500) |  | '' |  |
| `proprieta` | varchar(200) |  | '' |  |
| `valore_stimato` | decimal(12,2) | sì | NULL |  |
| `anno_acquisto` | smallint(6) | sì | NULL |  |
| `valore_acquisto` | decimal(12,2) | sì | NULL |  |
| `quota_amm` | decimal(12,2) | sì | NULL |  |
| `valore_comodato` | decimal(12,2) | sì | NULL |  |
| `telaio` | varchar(60) |  | '' |  |
| `matricola` | varchar(60) |  | '' |  |
| `immatricolazione` | varchar(40) |  | '' |  |
| `uso_manut` | varchar(20) |  | '' |  |
| `ce` | varchar(20) |  | '' |  |
| `data_acquisto` | date | sì | NULL |  |
| `classe` | varchar(80) |  | '' |  |
| `potenza` | varchar(80) |  | '' |  |
| `padre_id` | int(11) | sì | NULL | → `mezzi.id` |
| `portata_max` | varchar(20) |  | '' |  |
| `portate` | text | sì | NULL |  |
| `costo_project` | decimal(10,4) | sì | NULL |  |
| `categoria_project` | varchar(10) |  | '' |  |
| `fine_utilizzo_project` | date | sì | NULL |  |

Univoci: `(azienda_id, codice)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `padre_id` → `mezzi` (vincolo FK, alla cancellazione: set null)

### `mezzi_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `mezzo_id` | int(11) |  | \\N | **PK** → `mezzi.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: cascade)

### `storico_modifiche`

Storico delle modifiche alle anagrafiche: chi, quando, operazione e per ogni campo il valore prima e dopo (JSON).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `quando` | datetime |  | \\N |  |
| `utente` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |
| `tabella` | varchar(40) |  | \\N |  |
| `record_id` | int(11) |  | \\N |  |
| `azione` | enum('nuovo','modifica','eliminato') |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `modifiche` | mediumtext | sì | NULL |  |

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `str_anomalie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `targa` | varchar(20) |  | '' |  |
| `descrizione` | text |  | \\N |  |
| `fermo` | tinyint(1) |  | 0 |  |
| `cantiere_id` | int(11) | sì | NULL | → `str_cantieri.id` |
| `dipendente_id` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `segnalato_da` | varchar(60) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `stato` | varchar(12) |  | 'aperta' |  |
| `gestito_da` | varchar(60) |  | '' |  |
| `gestito_il` | datetime | sì | NULL |  |
| `note_gestione` | text | sì | NULL |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null)

### `str_autostrade`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `codice` | varchar(12) |  | \\N |  |
| `nome` | varchar(200) |  | '' |  |
| `gestore` | varchar(150) |  | '' |  |
| `km_inizio` | decimal(8,3) | sì | NULL |  |
| `km_fine` | decimal(8,3) | sì | NULL |  |
| `osm_id` | bigint(20) | sì | NULL |  |
| `cippi_n` | int(11) |  | 0 |  |
| `cippi_il` | datetime | sì | NULL |  |
| `cippi_esito` | varchar(255) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(codice)`

### `str_autostrade_cippi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `autostrada_id` | int(11) |  | \\N | → `str_autostrade.id` |
| `km` | decimal(8,3) |  | \\N |  |
| `lat` | decimal(10,7) |  | \\N |  |
| `lon` | decimal(10,7) |  | \\N |  |

Relazioni: `autostrada_id` → `str_autostrade` (vincolo FK, alla cancellazione: cascade)

### `str_bt`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `data` | date |  | \\N |  |
| `tipo` | varchar(12) |  | 'bt' |  |
| `magazzino_id` | int(11) | sì | NULL | → `str_magazzini.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `caposquadra_id` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `note` | text | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, tipo, anno, numero)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `caposquadra_id` → `str_dipendenti` (vincolo FK, alla cancellazione: set null); `magazzino_id` → `str_magazzini` (vincolo FK, alla cancellazione: restrict); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: restrict)

### `str_bt_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `bt_id` | int(11) |  | \\N | → `str_bt.id` |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `quantita` | decimal(12,3) |  | \\N |  |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `bt_id` → `str_bt` (vincolo FK, alla cancellazione: cascade)

### `str_dip_doc_rinnovi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `doc_id` | int(11) |  | \\N | → `str_dip_doc.id` |
| `data` | date | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `prevista` | date | sì | NULL |  |
| `numero` | varchar(60) |  | '' |  |
| `ore` | decimal(6,1) | sì | NULL |  |
| `livello` | varchar(40) |  | '' |  |
| `stato` | varchar(30) |  | '' |  |
| `registrato` | datetime |  | \\N |  |
| `registrato_da` | varchar(60) |  | '' |  |

Relazioni: `doc_id` → `str_dip_doc` (vincolo FK, alla cancellazione: cascade)

### `str_eventi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `tipo_id` | int(11) | sì | NULL | → `str_doc_tipi.id` |
| `titolo` | varchar(200) |  | \\N |  |
| `data` | date |  | \\N |  |
| `ora_inizio` | time | sì | NULL |  |
| `ora_fine` | time | sì | NULL |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `luogo` | varchar(255) |  | '' |  |
| `occorrente` | text | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `stato` | varchar(12) |  | 'programmato' |  |
| `svolto_il` | datetime | sì | NULL |  |
| `svolto_da` | varchar(60) |  | '' |  |
| `importo` | decimal(12,2) | sì | NULL |  |
| `pagamento` | varchar(12) |  | 'da_pagare' |  |
| `pag_richiesto` | datetime | sì | NULL |  |
| `pag_richiesto_da` | varchar(60) |  | '' |  |
| `pagato_il` | date | sì | NULL |  |
| `pagato_da` | varchar(60) |  | '' |  |
| `rp_id` | int(11) | sì | NULL | → `str_rp.id` |
| `creato` | datetime |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: set null); `rp_id` → `str_rp` (vincolo FK, alla cancellazione: set null); `tipo_id` → `str_doc_tipi` (vincolo FK, alla cancellazione: set null)

### `str_evento_avvisi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `evento_id` | int(11) |  | \\N | → `str_eventi.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti` (logica) |
| `momento` | varchar(12) |  | \\N |  |
| `canale` | varchar(10) |  | \\N |  |
| `destinatario` | varchar(160) |  | '' |  |
| `esito` | varchar(10) |  | \\N |  |
| `dettaglio` | varchar(255) |  | '' |  |
| `inviato` | datetime |  | \\N |  |

Relazioni: `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: cascade); `dipendente_id` → `dipendenti` (relazione logica (gestita dal programma))

### `str_evento_costi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `evento_id` | int(11) |  | \\N | → `str_eventi.id` |
| `voce_id` | int(11) | sì | NULL | → `str_forn_listino.id` |
| `descrizione` | varchar(255) |  | \\N |  |
| `um` | varchar(12) |  | 'cad' |  |
| `quantita` | decimal(10,2) |  | 1.00 |  |
| `prezzo` | decimal(12,2) |  | 0.00 |  |
| `ordine` | int(11) |  | 0 |  |

Relazioni: `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: cascade); `voce_id` → `str_forn_listino` (vincolo FK, alla cancellazione: set null)

### `str_evento_part`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `evento_id` | int(11) |  | \\N | → `str_eventi.id` |
| `dipendente_id` | int(11) |  | \\N | → `str_dipendenti.id` |
| `doc_id` | int(11) | sì | NULL | → `str_dip_doc.id` |
| `doc_creato` | tinyint(1) |  | 0 |  |
| `esito` | varchar(10) |  | '' |  |
| `aggiunto` | datetime |  | \\N |  |

Univoci: `(evento_id, dipendente_id)`

Relazioni: `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: cascade); `doc_id` → `str_dip_doc` (vincolo FK, alla cancellazione: set null); `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: cascade)

### `str_forn_listino`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `fornitore_id` | int(11) |  | \\N | → `fornitori.id` |
| `codice` | varchar(40) |  | '' |  |
| `descrizione` | varchar(255) |  | \\N |  |
| `um` | varchar(12) |  | 'cad' |  |
| `prezzo` | decimal(12,2) |  | 0.00 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `ordine` | int(11) |  | 0 |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: cascade)

### `str_gps`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `targa` | varchar(20) |  | '' |  |
| `data` | date |  | \\N |  |
| `inizio` | time | sì | NULL |  |
| `fine` | time | sì | NULL |  |
| `ore` | decimal(5,2) | sì | NULL |  |
| `km` | decimal(9,1) | sì | NULL |  |
| `autista` | varchar(120) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `importato` | datetime |  | \\N |  |
| `importato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null)

### `str_hr_candidati`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `richiesta_id` | int(11) |  | \\N | → `str_hr_richieste.id` |
| `dipendente_id` | int(11) |  | \\N | → `str_dipendenti.id` |
| `stato` | varchar(20) |  | 'da_valutare' |  |
| `data_colloquio` | datetime | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `aggiunto` | datetime |  | \\N |  |
| `aggiunto_da` | varchar(60) |  | '' |  |

Univoci: `(richiesta_id, dipendente_id)`

Relazioni: `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: cascade); `richiesta_id` → `str_hr_richieste` (vincolo FK, alla cancellazione: cascade)

### `str_hr_lettere`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `genere` | varchar(12) |  | \\N |  |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `richiesta_id` | int(11) | sì | NULL | → `str_hr_richieste.id` |
| `candidato_id` | int(11) | sì | NULL | → `str_hr_candidati.id` |
| `proposta_id` | int(11) | sì | NULL | → `str_hr_lettere.id` |
| `dipendente_id` | int(11) |  | \\N | → `str_dipendenti.id` |
| `ccnl_id` | int(11) | sì | NULL | → `str_ccnl.id` |
| `ccnl_livello_id` | int(11) | sì | NULL | → `str_ccnl_livelli.id` |
| `modello_id` | int(11) | sì | NULL | → `str_hr_modelli.id` |
| `dati` | text | sì | NULL |  |
| `contenuto` | mediumtext | sì | NULL |  |
| `moduli` | text | sì | NULL |  |
| `stato` | varchar(20) |  | 'bozza' |  |
| `autorizzata_da` | varchar(60) |  | '' |  |
| `autorizzata_il` | datetime | sì | NULL |  |
| `inviata_il` | datetime | sì | NULL |  |
| `inviata_a` | varchar(200) |  | '' |  |
| `inviata_da` | varchar(60) |  | '' |  |
| `esito_il` | datetime | sì | NULL |  |
| `token` | varchar(48) | sì | NULL |  |
| `token_scade` | datetime | sì | NULL |  |
| `doc_id` | int(11) | sì | NULL | → `str_dip_doc.id` |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, genere, anno, numero)`; `(token)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `candidato_id` → `str_hr_candidati` (vincolo FK, alla cancellazione: set null); `ccnl_id` → `str_ccnl` (vincolo FK, alla cancellazione: set null); `ccnl_livello_id` → `str_ccnl_livelli` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: restrict); `doc_id` → `str_dip_doc` (vincolo FK, alla cancellazione: set null); `modello_id` → `str_hr_modelli` (vincolo FK, alla cancellazione: set null); `proposta_id` → `str_hr_lettere` (vincolo FK, alla cancellazione: set null); `richiesta_id` → `str_hr_richieste` (vincolo FK, alla cancellazione: set null)

### `str_hr_modelli`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `genere` | varchar(12) |  | \\N |  |
| `nome` | varchar(150) |  | \\N |  |
| `ccnl` | varchar(500) |  | '' |  |
| `contenuto` | mediumtext | sì | NULL |  |
| `sempre` | tinyint(1) |  | 0 |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_hr_richieste`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `tipo` | varchar(10) |  | \\N |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `ruolo` | varchar(200) |  | '' |  |
| `descrizione` | text | sì | NULL |  |
| `posti` | smallint(6) |  | 1 |  |
| `note` | text | sì | NULL |  |
| `stato` | varchar(20) |  | 'inviata' |  |
| `data_colloquio` | datetime | sì | NULL |  |
| `assegnato_a` | varchar(60) |  | '' |  |
| `richiesto_da` | varchar(60) |  | \\N |  |
| `richiesto_il` | datetime |  | \\N |  |
| `origine` | varchar(12) |  | 'operativo' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_hr_storico`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `oggetto` | varchar(12) |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `stato` | varchar(20) |  | \\N |  |
| `nota` | varchar(500) |  | '' |  |
| `quando` | datetime |  | \\N |  |
| `utente` | varchar(60) |  | '' |  |

### `str_magazzini`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `nome` | varchar(100) |  | \\N |  |
| `indirizzo` | varchar(200) |  | '' |  |
| `latitudine` | decimal(9,6) | sì | NULL |  |
| `longitudine` | decimal(9,6) | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `centrale` | tinyint(1) |  | 0 |  |

Univoci: `(azienda_id, nome)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_magazzino_aree`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `magazzino_id` | int(11) |  | \\N | **PK** → `str_magazzini.id` |
| `area_id` | int(11) |  | \\N | **PK** → `aree.id` |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: cascade); `magazzino_id` → `str_magazzini` (vincolo FK, alla cancellazione: cascade)

### `str_magazzino_utenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `magazzino_id` | int(11) |  | \\N | **PK** → `str_magazzini.id` |
| `utente_id` | int(11) |  | \\N | **PK** → `utenti.id` |

Relazioni: `magazzino_id` → `str_magazzini` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

### `str_movimenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `data` | date |  | \\N |  |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `quantita` | decimal(12,3) |  | \\N |  |
| `da_tipo` | varchar(10) |  | \\N |  |
| `da_id` | int(11) |  | 0 |  |
| `a_tipo` | varchar(10) |  | \\N |  |
| `a_id` | int(11) |  | 0 |  |
| `doc_tipo` | varchar(12) |  | \\N |  |
| `doc_id` | int(11) |  | \\N |  |
| `note` | varchar(255) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_ore_scelte`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `dipendente_id` | int(11) |  | \\N | → `str_dipendenti.id` |
| `data` | date |  | \\N |  |
| `cantiere_id` | int(11) | sì | NULL | → `str_cantieri.id` |
| `ore` | decimal(5,2) |  | \\N |  |
| `inizio` | time | sì | NULL |  |
| `fine` | time | sì | NULL |  |
| `pausa` | decimal(4,2) |  | 0.00 |  |
| `fonte` | varchar(12) |  | \\N |  |
| `note` | varchar(255) |  | '' |  |
| `scelto_il` | datetime |  | \\N |  |
| `scelto_da` | varchar(60) |  | '' |  |

Univoci: `(dipendente_id, data, cantiere_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: cascade)

### `str_prog_log`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende` (logica) |
| `squadra_id` | int(11) | sì | NULL | → `str_prog_squadre.id` |
| `dipendente_id` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `utente` | varchar(60) |  | '' |  |
| `azione` | varchar(12) |  | \\N |  |
| `oggetto` | varchar(255) |  | '' |  |
| `ref_id` | int(11) | sì | NULL |  |
| `quando` | datetime |  | \\N |  |
| `ip` | varchar(45) |  | '' |  |
| `dispositivo` | varchar(255) |  | '' |  |

Relazioni: `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `str_prog_materiali`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `squadra_id` | int(11) |  | \\N | → `str_prog_squadre.id` |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `descrizione` | varchar(255) |  | '' |  |
| `um` | varchar(12) |  | '' |  |
| `quantita` | decimal(12,3) |  | \\N |  |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_membri`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `squadra_id` | int(11) |  | \\N | → `str_prog_squadre.id` |
| `dipendente_id` | int(11) |  | \\N | → `str_dipendenti.id` |
| `ruoli` | varchar(200) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(squadra_id, dipendente_id)`

Relazioni: `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: cascade); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_risorse`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `squadra_id` | int(11) |  | \\N | → `str_prog_squadre.id` |
| `genere` | enum('mezzo','attrezzatura') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `dipendente_id` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(squadra_id, genere, ref_id)`

Relazioni: `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_segn`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `squadra_id` | int(11) |  | \\N | **PK** → `str_prog_squadre.id` |
| `riga_id` | int(11) |  | \\N | **PK** → `str_segn_righe.id` |
| `ordine` | smallint(6) |  | 0 |  |
| `scelto_da` | varchar(60) |  | '' |  |
| `scelto_il` | datetime | sì | NULL |  |

Relazioni: `riga_id` → `str_segn_righe` (vincolo FK, alla cancellazione: cascade); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_squadre`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `data` | date |  | \\N |  |
| `inizio_data` | date | sì | NULL |  |
| `inizio_ora` | time | sì | NULL |  |
| `numero` | smallint(6) |  | 1 |  |
| `cantiere_id` | int(11) | sì | NULL | → `str_cantieri.id` |
| `autostrada_id` | int(11) | sì | NULL | → `str_autostrade.id` |
| `carreggiata` | varchar(12) |  | '' |  |
| `pkm_da` | decimal(8,3) | sì | NULL |  |
| `pkm_a` | decimal(8,3) | sì | NULL |  |
| `latitudine` | decimal(10,7) | sì | NULL |  |
| `longitudine` | decimal(10,7) | sì | NULL |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `descrizione` | text | sì | NULL |  |
| `turno` | varchar(20) |  | 'diurno' |  |
| `orario` | varchar(40) |  | '' |  |
| `note` | text | sì | NULL |  |
| `stato` | varchar(12) |  | 'bozza' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `validata_il` | datetime | sì | NULL |  |
| `validata_da` | varchar(60) |  | '' |  |
| `presa_il` | datetime | sì | NULL |  |
| `presa_da` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `verifica` | mediumtext | sì | NULL |  |
| `verifica_il` | datetime | sì | NULL |  |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `autostrada_id` → `str_autostrade` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: set null); `presa_da` → `str_dipendenti` (vincolo FK, alla cancellazione: set null)

### `str_risorsa_aree`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `genere` | enum('mezzo','attrezzatura') |  | \\N | **PK** |
| `ref_id` | int(11) |  | \\N | **PK** |
| `area_id` | int(11) |  | \\N | **PK** → `aree.id` |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: cascade)

### `str_rmag`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `data` | date |  | \\N |  |
| `squadra_id` | int(11) | sì | NULL | → `str_prog_squadre.id` |
| `cantiere_id` | int(11) | sì | NULL | → `str_cantieri.id` |
| `magazzino_id` | int(11) | sì | NULL | → `str_magazzini.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `caposquadra_id` | int(11) | sì | NULL | → `str_dipendenti.id` |
| `stato` | varchar(12) |  | 'richiesta' |  |
| `note` | text | sì | NULL |  |
| `bt_id` | int(11) | sì | NULL | → `str_bt.id` |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `prelievo_il` | datetime | sì | NULL |  |
| `prelievo_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, anno, numero)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `bt_id` → `str_bt` (vincolo FK, alla cancellazione: set null); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: set null); `caposquadra_id` → `str_dipendenti` (vincolo FK, alla cancellazione: set null); `magazzino_id` → `str_magazzini` (vincolo FK, alla cancellazione: restrict); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: set null)

### `str_rmag_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rmag_id` | int(11) |  | \\N | → `str_rmag.id` |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `descrizione` | varchar(255) |  | '' |  |
| `um` | varchar(12) |  | '' |  |
| `quantita` | decimal(12,3) |  | \\N |  |
| `qta_prelevata` | decimal(12,3) | sì | NULL |  |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `rmag_id` → `str_rmag` (vincolo FK, alla cancellazione: cascade)

### `str_rp`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `data` | date |  | \\N |  |
| `totale` | decimal(12,2) |  | 0.00 |  |
| `note` | text | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, anno, numero)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: set null)

### `str_segn_doc`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `cliente_id` | int(11) | sì | NULL | → `clienti.id` |
| `titolo` | varchar(200) |  | \\N |  |
| `codice` | varchar(80) |  | '' |  |
| `revisione` | varchar(40) |  | '' |  |
| `data_doc` | date | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: set null)

### `str_segn_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `doc_id` | int(11) |  | \\N | → `str_segn_doc.id` |
| `codice` | varchar(30) |  | \\N |  |
| `descrizione` | varchar(600) |  | '' |  |
| `pagina` | smallint(6) | sì | NULL |  |
| `tipologia` | varchar(20) |  | '' |  |
| `sede` | varchar(20) |  | '' |  |
| `corsie` | tinyint(4) | sì | NULL |  |
| `chiuse` | varchar(120) |  | '' |  |
| `intervento` | varchar(30) |  | '' |  |
| `durata` | varchar(6) |  | '' |  |
| `condizioni` | varchar(400) |  | '' |  |
| `gruppo` | varchar(100) |  | '' |  |
| `note` | text | sì | NULL |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |

Relazioni: `doc_id` → `str_segn_doc` (vincolo FK, alla cancellazione: cascade)

### `str_sic_risposte`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `scheda_id` | int(11) |  | \\N | → `str_sic_schede.id` |
| `codice` | varchar(20) |  | \\N |  |
| `domanda` | varchar(400) |  | '' |  |
| `valore` | varchar(20) |  | '' |  |
| `testo` | text | sì | NULL |  |

Relazioni: `scheda_id` → `str_sic_schede` (vincolo FK, alla cancellazione: cascade)

### `str_sic_schede`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `modulo` | varchar(12) |  | \\N |  |
| `dipendente_id` | int(11) |  | \\N | → `str_dipendenti.id` |
| `cantiere_id` | int(11) | sì | NULL | → `str_cantieri.id` |
| `data` | date |  | \\N |  |
| `ora` | time |  | \\N |  |
| `timbratura_id` | int(11) | sì | NULL | → `str_timbrature.id` |
| `prestazione_id` | int(11) | sì | NULL | → `str_prestazioni.id` |
| `firma` | varchar(150) |  | '' |  |
| `esito` | varchar(12) |  | 'ok' |  |
| `creato` | datetime |  | \\N |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: cascade); `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: set null); `timbratura_id` → `str_timbrature` (vincolo FK, alla cancellazione: set null)

### `str_timbrature`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `dipendente_id` | int(11) |  | \\N | → `str_dipendenti.id` |
| `cantiere_id` | int(11) | sì | NULL | → `str_cantieri.id` |
| `tipo` | varchar(6) |  | \\N |  |
| `quando` | datetime |  | \\N |  |
| `lat` | decimal(9,6) | sì | NULL |  |
| `lon` | decimal(9,6) | sì | NULL |  |
| `precisione` | int(11) | sì | NULL |  |
| `rif_lat` | decimal(9,6) | sì | NULL |  |
| `rif_lon` | decimal(9,6) | sì | NULL |  |
| `rif_luogo` | varchar(150) |  | '' |  |
| `distanza` | int(11) | sì | NULL |  |
| `esito` | varchar(12) |  | \\N |  |
| `origine` | varchar(10) |  | 'link' |  |
| `note` | varchar(255) |  | '' |  |
| `annullata` | tinyint(1) |  | 0 |  |
| `registrata` | datetime |  | \\N |  |
| `registrata_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `str_cantieri` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `str_dipendenti` (vincolo FK, alla cancellazione: cascade)

