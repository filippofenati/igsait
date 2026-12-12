# Database IgsaFacility

Documentazione generata dalla struttura reale del database, **schema 227** (383 tabelle). Si rigenera a ogni versione che cambia il database.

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

1. [Organizzazione, utenti e permessi](#organizzazione-utenti-e-permessi) — `aziende`, `divisioni`, `utenti`, `utenti_aziende`, `utenti_accessi`, `ruoli_div`, `permessi_div`, `aree`, `flussi`, `dispositivi_fidati`, `login_tentativi`, `impostazioni`, `registro`, `notifiche`
2. [Anagrafiche](#anagrafiche) — `clienti`, `destinazioni`, `contatti`, `dipendenti`, `servizi`, `fornitori`, `tipi_fornitore`, `articoli`, `articoli_fornitori`
3. [Contratti, canoni, budget ore e assunzioni](#contratti-canoni-budget-ore-e-assunzioni) — `contratti`, `contratti_stati`, `contratti_modelli`, `cantieri`, `canoni`, `frequenze_fatturazione`, `budget_ore`, `assunzioni`, `assunzioni_sommati`, `budget_mat`
4. [Rilevazione ore e paghe](#rilevazione-ore-e-paghe) — `stato_mese`, `righe_mese`, `assenze_giornata`, `giustificativi`, `festivi`, `paghe_mese`
5. [Extra, segnalazioni e commerciale](#extra-segnalazioni-e-commerciale) — `richieste_extra`, `posta_arrivo`, `richiesta_righe`, `rapportini`, `collegamenti_extra`, `segnalazioni`, `segnalazioni_stati`, `tipi_segnalazione`, `preventivi`, `preventivi_stati`, `preventivi_modelli`, `listini`, `listino_righe`
6. [Fatturazione e contabilità analitica](#fatturazione-e-contabilit-analitica) — `rate_fatturazione`, `movimenti_analitici`, `mesi_analitica`, `piano_conti`, `prj_analitica`, `prj_import_excel`, `prj_vds_map`
7. [Acquisti (RdA)](#acquisti-rda) — `rda`, `rda_fornitori`, `rda_offerte`, `rda_eventi`, `rda_messaggi`
8. [Strade e autostrade](#strade-e-autostrade) — `str_accordi_quadro`, `str_attuativi`, `str_odl`, `str_prestazioni`, `str_prest_righe`, `str_contabilita`
9. [Personale Strade](#personale-strade) — `str_dip_aree`, `str_tabelle`, `str_alloggi`, `str_ccnl`, `str_ccnl_livelli`, `str_risorsa_abilitazioni`
10. [Documenti e allegati](#documenti-e-allegati) — `allegati`, `doc_categorie`
11. Altre tabelle — `aliquote_iva`, `allegati_link`, `al_assegnazioni`, `anac_aggiudicatari`, `anac_categorie`, `anac_cig`, `anac_file`, `an_cdc`, `an_cdc_tipi`, `an_conti_vds`, `an_mesi`, `an_prj_cdc`, `an_prj_mov`, `an_prj_vds`, `an_quote`, `an_righe`, `an_teste`, `an_vds`, `an_vds_tipi`, `app_dispositivi`, `app_invii`, `app_letture`, `app_posizioni`, `arc_cartelle`, `arc_estratti`, `arc_file`, `arc_giri`, `arc_posizioni`, `arc_sezioni`, `arc_testi`, `arc_zip`, `articoli_amm`, `articoli_barriera`, `articoli_classi`, `articoli_codici`, `articoli_divisioni`, `articoli_tipi`, `articoli_ultimo_acquisto`, `art_indizi`, `art_simili_esclusi`, `art_sinonimi`, `art_sostituzioni`, `art_sostituzioni_righe`, `art_web`, `art_web_classe`, `art_web_proposte`, `ass_comandi`, `ass_sessioni`, `attrezzature`, `attrezzature_amm`, `attrezzature_divisioni`, `azioni_correttive`, `banche`, `cantieri_facility`, `cantieri_strade`, `cd_ccnl`, `cd_eventi`, `cd_infrazioni`, `cd_lettere`, `cd_messaggi`, `cd_pratiche`, `cd_richieste`, `cel_righe`, `centri_costo`, `cittadinanze_lingue`, `clienti_amm`, `clienti_divisioni`, `coll_avvisi`, `col_assegnazioni`, `col_esiti`, `col_segnalazioni`, `col_voci`, `contratto_qualifiche`, `conv_gas_titolo`, `conv_proprieta`, `costi`, `cpv`, `cv_banche`, `cv_clienti`, `cv_conti`, `cv_dipendenti`, `cv_dip_conti`, `cv_fornitori`, `cv_iva`, `cv_pagamenti`, `cv_tipi`, `dafare`, `dbs_query`, `dbs_tabelle`, `dipendenti_amm`, `dipendenti_divisioni`, `divisioni_funzioni`, `docaz_revisioni`, `docaz_testi`, `documenti`, `documenti_clienti`, `documenti_mezzi`, `documenti_personale`, `doc_tipi_mezzi`, `doc_tipi_personale`, `fi_domande`, `fi_refresh`, `fi_refresh_part`, `fi_test`, `flu_eventi`, `flu_invii`, `flu_modelli`, `flu_passi`, `flu_regole`, `fornitori_amm`, `fornitori_divisioni`, `fornitori_tipi`, `forn_catalogo`, `forn_portale_prezzi`, `forn_portali`, `forn_portali_chiamate`, `forn_prezzi_portale`, `forn_prezzi_project`, `forn_qualifiche`, `gas_alias`, `gas_badge`, `gas_cisterne`, `gas_dichiarazioni`, `gas_misure`, `gas_movimenti`, `gas_titano`, `ia_chiamate`, `import_file`, `lingue`, `mag_arrivi`, `mag_chiusure`, `mag_cmp`, `mag_doc_richiesti`, `mag_inventari`, `mag_inventario_righe`, `mag_lotti`, `man_coinvolti`, `man_finestre`, `md_approvazioni`, `md_causali`, `md_evasioni`, `md_righe`, `md_righe_eventi`, `md_teste`, `md_tipi`, `menu_cfg`, `mezzi`, `mezzi_amm`, `mezzi_classi`, `mezzi_divisioni`, `mezzi_gasolio`, `mezzi_modelli`, `nc_fornitori`, `nomine`, `nomine_aree`, `nomine_tipi`, `ns_categorie`, `ns_righe`, `odoo_mig_mappa`, `odoo_mig_rif`, `off_cause`, `off_controlli`, `off_interventi`, `off_int_lavorazioni`, `off_lavorazioni`, `off_lav_categorie`, `off_letture`, `off_mezzi`, `off_motivi`, `off_odl`, `off_odl_eventi`, `off_odl_lavorazioni`, `off_odl_ritiro`, `off_odl_scostamenti`, `off_officine`, `off_passaggi`, `off_pass_dotazioni`, `off_pass_foto`, `off_rda_righe`, `off_solleciti`, `off_solleciti_invii`, `off_sollecito_ruoli`, `ol_attribuzioni`, `ol_doc`, `ol_movimenti`, `ol_orfani`, `ol_pagamenti`, `ol_pn_righe`, `ol_prima_nota`, `ol_righe`, `ol_scadenze`, `ore_registro`, `org_esterni`, `org_nodi`, `org_nodi_persone`, `org_schemi`, `pagamenti`, `pdc`, `pec_caselle`, `pec_collegamenti`, `pec_destinatari`, `pec_eventi`, `pec_messaggi`, `pec_richieste`, `pers_ferie`, `pers_ferie_eventi`, `pers_ferie_giorni`, `prj_corse`, `prj_corse_righe`, `prj_rec`, `prj_sync_anomalie`, `prj_sync_det`, `prj_sync_log`, `prj_sync_tab`, `rda_modifiche`, `rec_autisti`, `rec_mezzi`, `rec_presenze`, `ris_categorie`, `ris_iscrizioni`, `ris_riserve`, `ris_scarti`, `sessioni_web`, `soa_attestazioni`, `soa_att_categorie`, `soa_categorie`, `soa_classifiche`, `sol_accessori`, `sol_controlli`, `sol_tipi`, `storico_modifiche`, `sto_cont_giornate`, `sto_cont_giornate_voci`, `sto_cont_importazioni`, `sto_cont_odl`, `sto_cont_rapportini`, `sto_cont_righe`, `sto_cont_risorse`, `str_anomalie`, `str_appalto`, `str_autostrade`, `str_autostrade_cippi`, `str_centri`, `str_committenti_cfg`, `str_cont_costi`, `str_cont_giorni`, `str_dip_doc_rinnovi`, `str_eventi`, `str_evento_avvisi`, `str_evento_mezzi`, `str_evento_part`, `str_gps`, `str_hr_candidati`, `str_hr_lettere`, `str_hr_modelli`, `str_hr_richieste`, `str_hr_storico`, `str_magazzini`, `str_magazzino_aree`, `str_magazzino_utenti`, `str_movimenti`, `str_ore_scelte`, `str_prest_lavorazioni`, `str_prest_prj`, `str_prest_spostamenti`, `str_prest_strade`, `str_prog_age`, `str_prog_log`, `str_prog_materiali`, `str_prog_membri`, `str_prog_note`, `str_prog_obiettivi`, `str_prog_risorse`, `str_prog_segn`, `str_prog_segn_var`, `str_prog_squadre`, `str_prog_versioni`, `str_risorsa_aree`, `str_segn_distinta`, `str_segn_doc`, `str_segn_elem_art`, `str_segn_righe`, `str_segn_voci`, `str_sic_risposte`, `str_sic_schede`, `str_soste_poi`, `str_squadre_tipo`, `str_squadre_tipo_membri`, `str_squadre_tipo_risorse`, `str_squadre_tipo_sostituti`, `str_strade_committenti`, `str_timbrature`, `str_tipi_lavorazione`, `str_tipi_lav_age`, `utenti_codici_emergenza`, `ver_accettazioni`, `ver_controlli`, `ver_esecuzioni`, `viste`, `viste_ruoli`, `voci_spesa`, `vs_persone`, `vs_righe`, `vs_visite`, `vs_voci`

## Organizzazione, utenti e permessi

Aziende, divisioni (Facility, Strade), utenti con accessi per divisione, ruoli e permessi, aree di visibilità, flussi autorizzativi, sicurezza e registro.

```mermaid
erDiagram
    aree ||--o{ utenti : "area_id"
    aree ||--o{ utenti_accessi : "area_id"
    aziende ||--o{ divisioni : "azienda_id"
    aziende ||--o{ notifiche : "azienda_id"
    aziende ||--o{ utenti_aziende : "azienda_id"
    divisioni ||--o{ aree : "divisione_id"
    divisioni ||--o{ flussi : "divisione_id"
    divisioni ||--o{ notifiche : "divisione_id"
    divisioni ||--o{ permessi_div : "divisione_id"
    divisioni ||--o{ ruoli_div : "divisione_id"
    divisioni ||--o{ utenti_accessi : "divisione_id"
    rda ||--o{ notifiche : "rda_id"
    utenti ||--o{ dispositivi_fidati : "utente_id"
    utenti ||--o{ notifiche : "utente_id"
    utenti ||--o{ utenti_accessi : "utente_id"
    utenti ||--o{ utenti_aziende : "utente_id"
```

### `aziende`

Aziende del gruppo (es. IGSA, IGSA FM). Quasi tutti i dati sono separati per azienda (colonna azienda_id).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(100) |  | \\N |  |
| `codice_paghe` | varchar(20) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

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
| `creato_da` | varchar(60) |  | '' |  |
| `totp_segreto` | varchar(255) | sì | NULL |  |
| `totp_attivo_dal` | datetime | sì | NULL |  |
| `totp_passo` | bigint(20) | sì | NULL |  |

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
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `sola_lettura` | tinyint(1) |  | 0 |  |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

### `ruoli_div`

Ruoli di ogni divisione (direttore, gestore, amministrazione, …).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(60) |  | \\N |  |
| `ordine` | smallint(6) |  | 50 |  |
| `solo_app` | tinyint(1) |  | 0 |  |

Univoci: `(divisione_id, codice)`

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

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
| `divisione_id` | int(11) | sì | NULL | → `divisioni.id` |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(divisione_id, nome)`

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict)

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
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `divisione_id` | int(11) | sì | NULL | → `divisioni.id` |
| `rda_id` | int(11) | sì | NULL | → `rda.id` |
| `link` | varchar(80) |  | '' |  |
| `testo` | varchar(500) |  | \\N |  |
| `letta` | tinyint(1) |  | 0 |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict); `rda_id` → `rda` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

## Anagrafiche

Clienti (anche committenti delle Strade), destinazioni, contatti, dipendenti, servizi, fornitori e articoli.

```mermaid
erDiagram
    articoli ||--o{ articoli_fornitori : "articolo_id"
    articoli_tipi ||--o{ articoli : "tipo_id"
    aziende ||--o{ articoli : "azienda_id"
    aziende ||--o{ clienti : "azienda_id"
    aziende ||--o{ destinazioni : "azienda_id"
    aziende ||--o{ dipendenti : "azienda_id"
    aziende ||--o{ fornitori : "azienda_id"
    clienti ||--o{ destinazioni : "cliente_id"
    fornitori ||--o{ articoli_fornitori : "fornitore_id"
    piano_conti ||--o{ articoli : "conto_id"
    str_tabelle ||--o{ dipendenti : "cittadinanza_id"
    str_tabelle ||--o{ dipendenti : "luogo_nascita_id"
    str_tabelle ||--o{ dipendenti : "mansione_id"
    str_tabelle ||--o{ dipendenti : "taglia_giubbotto_id"
    str_tabelle ||--o{ dipendenti : "taglia_maglia_id"
    str_tabelle ||--o{ dipendenti : "taglia_pantaloni_id"
    str_tabelle ||--o{ dipendenti : "taglia_scarpe_id"
    utenti ||--o{ dipendenti : "utente_id"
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
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(id, azienda_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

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
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, nome)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict)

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
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice_project` | varchar(20) | sì | NULL |  |
| `cognome` | varchar(80) |  | \\N |  |
| `nome` | varchar(80) |  | '' |  |
| `nominativo` | varchar(161) | sì | NULL |  |
| `nominativo_norm` | varchar(160) | sì | NULL |  |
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
| `taglia_scarpe_id` | int(11) | sì | NULL | → `str_tabelle.id` |
| `taglia_giubbotto_id` | int(11) | sì | NULL | → `str_tabelle.id` |
| `taglia_maglia_id` | int(11) | sì | NULL | → `str_tabelle.id` |
| `taglia_pantaloni_id` | int(11) | sì | NULL | → `str_tabelle.id` |
| `stato` | enum('in_forza','cessato','potenziale','assunzione_programmata') |  | 'in_forza' |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `versione` | int(11) |  | 1 |  |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `timbra_fisso` | tinyint(1) |  | 0 |  |
| `timbra_luogo` | varchar(150) |  | '' |  |
| `timbra_lat` | decimal(9,6) | sì | NULL |  |
| `timbra_lon` | decimal(9,6) | sì | NULL |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, utente_id)`; `(azienda_id, codice_project)`; `(id, azienda_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cittadinanza_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `luogo_nascita_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `mansione_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `taglia_giubbotto_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `taglia_maglia_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `taglia_pantaloni_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `taglia_scarpe_id` → `str_tabelle` (vincolo FK, alla cancellazione: restrict); `utente_id` → `utenti` (vincolo FK, alla cancellazione: set null)

### `servizi`

Tipi di servizio (pulizie, facchinaggio, …).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(100) |  | \\N |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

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
| `lat` | decimal(10,7) | sì | NULL |  |
| `lon` | decimal(10,7) | sì | NULL |  |
| `email` | varchar(160) |  | '' |  |
| `pec` | varchar(160) |  | '' |  |
| `telefono` | varchar(40) |  | '' |  |
| `iban` | varchar(34) |  | '' |  |
| `categorie` | varchar(255) |  | '' |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(id, azienda_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `tipi_fornitore`

Tipologie dei fornitori.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(80) |  | \\N |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(nome)`

### `articoli`

Articoli (materiali, DPI, prestazioni) con codici.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `codice` | varchar(40) |  | \\N |  |
| `descrizione` | varchar(200) |  | '' |  |
| `descrizione_estesa` | text | sì | NULL |  |
| `um` | varchar(10) |  | '' |  |
| `tipo_id` | int(11) |  | \\N | → `articoli_tipi.id` |
| `movimenta` | tinyint(1) |  | 1 |  |
| `a_misura` | tinyint(1) | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `note` | text | sì | NULL |  |
| `conto_id` | int(11) | sì | NULL | → `piano_conti.id` |
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `segnaletica` | tinyint(1) |  | 0 |  |
| `tracciato` | tinyint(1) |  | 0 |  |
| `inventario` | tinyint(1) |  | 1 |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `conto_id` → `piano_conti` (vincolo FK, alla cancellazione: restrict); `tipo_id` → `articoli_tipi` (vincolo FK, alla cancellazione: restrict)

### `articoli_fornitori`

Codici e prezzi degli articoli presso i fornitori.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `fornitore_id` | int(11) |  | \\N | → `fornitori.id` |
| `codice` | varchar(60) |  | '' |  |
| `descrizione` | varchar(200) |  | '' |  |
| `preferito` | tinyint(1) |  | 0 |  |
| `note` | varchar(255) |  | '' |  |

Univoci: `(articolo_id, fornitore_id)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict)

## Contratti, canoni, budget ore e assunzioni

Il contratto è la testata: sotto ci sono i canoni (con importo e fatturazione), sotto ogni canone i budget ore (mese teorico di 28 giorni) e sotto ogni budget i dipendenti previsti (assunzioni). Il cantiere è l'anagrafica del luogo di lavoro.

```mermaid
erDiagram
    aree ||--o{ cantieri : "area_id"
    articoli ||--o{ budget_mat : "articolo_id"
    assunzioni ||--o{ assunzioni_sommati : "assunzione_id"
    aziende ||--o{ cantieri : "azienda_id"
    aziende ||--o{ contratti_modelli : "azienda_id"
    budget_ore ||--o{ assunzioni : "budget_id"
    budget_ore ||--o{ assunzioni_sommati : "budget_id"
    canoni ||--o{ budget_ore : "canone_id"
    cantieri ||--o{ assunzioni : "cantiere_id"
    cantieri ||--o{ budget_mat : "cantiere_id"
    cantieri ||--o{ budget_ore : "cantiere_id"
    cantieri ||--o{ canoni : "cantiere_id"
    clienti ||--o{ cantieri : "cliente_fatt_id"
    clienti ||--o{ cantieri : "cliente_id"
    clienti ||--o{ contratti : "cliente_fatt_id"
    contratti ||--o{ canoni : "contratto_id"
    contratti ||--o{ contratti_stati : "contratto_id"
    contratti_modelli ||--o{ contratti : "modello_id"
    destinazioni ||--o{ cantieri : "destinazione_id"
    dipendenti ||--o{ assunzioni : "dipendente_id"
    divisioni ||--o{ cantieri : "divisione_id"
    frequenze_fatturazione ||--o{ canoni : "frequenza_id"
    md_teste ||--o{ contratti : "testa_id"
    piano_conti ||--o{ canoni : "conto_ricavo_id"
    str_autostrade ||--o{ cantieri : "autostrada_id"
```

### `contratti`

Contratti: testata di canoni, budget e assunzioni; numero/anno, cliente, cliente di fatturazione, durata, stato, testo e allegati scritti, maggiorazione rate non piene.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `decorrenza` | date | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `preavviso_gg` | smallint(6) |  | 60 |  |
| `valore_annuo` | decimal(14,2) | sì | NULL |  |
| `valore_totale` | decimal(14,2) | sì | NULL |  |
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
| `modello_id` | int(11) | sì | NULL | → `contratti_modelli.id` |
| `versione` | int(11) |  | 1 |  |
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti.id` |
| `magg_parziale` | decimal(5,2) | sì | NULL |  |

Univoci: `(testa_id)`

Relazioni: `cliente_fatt_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `modello_id` → `contratti_modelli` (vincolo FK, alla cancellazione: set null); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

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
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `valido_dal` | date |  | \\N |  |
| `nota` | varchar(200) |  | '' |  |
| `modello` | mediumtext |  | \\N |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, valido_dal)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `cantieri`

Anagrafica del cantiere (luogo di lavoro): cliente, destinazione, area, servizio, date, regola dei festivi, codice project.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `codice` | varchar(40) |  | \\N |  |
| `codice_project` | varchar(40) | sì | NULL |  |
| `codice_committente` | varchar(80) |  | '' |  |
| `descrizione` | varchar(255) |  | \\N |  |
| `descrizione_lunga` | text | sì | NULL |  |
| `latitudine` | decimal(10,7) | sì | NULL |  |
| `longitudine` | decimal(10,7) | sì | NULL |  |
| `latitudine_fine` | decimal(10,7) | sì | NULL |  |
| `longitudine_fine` | decimal(10,7) | sì | NULL |  |
| `autostrada_id` | int(11) | sì | NULL | → `str_autostrade.id` |
| `carreggiata` | varchar(12) |  | '' |  |
| `corsia` | varchar(30) |  | '' |  |
| `pkm_da` | decimal(8,3) | sì | NULL |  |
| `pkm_a` | decimal(8,3) | sì | NULL |  |
| `cliente_id` | int(11) |  | \\N | → `clienti.id` |
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti.id` |
| `destinazione_id` | int(11) | sì | NULL | → `destinazioni.id` |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `prev_inizio` | date | sì | NULL |  |
| `prev_fine` | date | sì | NULL |  |
| `prog_inizio` | date | sì | NULL |  |
| `prog_fine` | date | sì | NULL |  |
| `eff_inizio` | date | sì | NULL |  |
| `eff_fine` | date | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `versione` | int(11) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `pkm_lavoro` | decimal(8,3) | sì | NULL |  |
| `lat_lavoro` | decimal(10,7) | sì | NULL |  |
| `lon_lavoro` | decimal(10,7) | sì | NULL |  |
| `pkm_lavori` | decimal(8,3) | sì | NULL |  |
| `lat_lavori` | decimal(10,7) | sì | NULL |  |
| `lon_lavori` | decimal(10,7) | sì | NULL |  |
| `pkm_rientro` | decimal(8,3) | sì | NULL |  |
| `lat_rientro` | decimal(10,7) | sì | NULL |  |
| `lon_rientro` | decimal(10,7) | sì | NULL |  |
| `pkm_integrativo` | decimal(8,3) | sì | NULL |  |
| `lat_integrativo` | decimal(10,7) | sì | NULL |  |
| `lon_integrativo` | decimal(10,7) | sì | NULL |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, divisione_id, codice)`; `(azienda_id, codice_project)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `autostrada_id` → `str_autostrade` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cliente_fatt_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `destinazione_id` → `destinazioni` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict)

### `canoni`

Canoni mensili del cantiere dentro un contratto: importo, frequenza e modalità di fatturazione, conto di ricavo, periodo.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `descrizione` | varchar(150) |  | '' |  |
| `importo` | decimal(12,2) | sì | NULL |  |
| `frequenza_id` | int(11) | sì | NULL | → `frequenze_fatturazione.id` |
| `fatturazione` | enum('anticipata','posticipata') |  | 'posticipata' |  |
| `conto_ricavo_id` | int(11) | sì | NULL | → `piano_conti.id` |
| `inizio` | date | sì | NULL |  |
| `fine` | date | sì | NULL |  |
| `note` | varchar(500) |  | '' |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `contratto_id` | int(11) | sì | NULL | → `contratti.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `conto_ricavo_id` → `piano_conti` (vincolo FK, alla cancellazione: restrict); `contratto_id` → `contratti` (vincolo FK, alla cancellazione: restrict); `frequenza_id` → `frequenze_fatturazione` (vincolo FK, alla cancellazione: restrict)

### `frequenze_fatturazione`

Frequenze di fatturazione (mensile, bimestrale, …) in mesi.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(60) |  | \\N |  |
| `mesi` | tinyint(4) |  | \\N |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `canone_id` → `canoni` (vincolo FK, alla cancellazione: cascade); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade); `insieme_a` → `budget_ore` (relazione logica (gestita dal programma))

### `assunzioni`

Dipendenti previsti sul budget (ore del mese teorico, periodo).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `id_riga` | int(11) |  | \\N |  |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `cantiere_testo` | varchar(200) |  | '' |  |
| `inizio` | date | sì | NULL |  |
| `fine` | date | sì | NULL |  |
| `ore` | text |  | \\N |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `budget_id` | int(11) | sì | NULL | → `budget_ore.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(id_riga)`

Relazioni: `budget_id` → `budget_ore` (vincolo FK, alla cancellazione: set null); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: no action)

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(cantiere_id, articolo_id, anno)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict)

## Rilevazione ore e paghe

Stato mensile di ogni cantiere (con la fotografia del mese quando è inserito), righe aggiunte nel mese, ore scritte a mano, assenze, giustificativi, festivi, costi del personale e paghe.

```mermaid
erDiagram
    aziende ||--o{ assenze_giornata : "azienda_id"
    aziende ||--o{ paghe_mese : "azienda_id"
    budget_ore ||--o{ righe_mese : "budget_id"
    cantieri ||--o{ righe_mese : "cantiere_id"
    cantieri ||--o{ stato_mese : "cantiere_id"
    dipendenti ||--o{ assenze_giornata : "dipendente_id"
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
| `note` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `budget_id` | int(11) | sì | NULL | → `budget_ore.id` |

Relazioni: `budget_id` → `budget_ore` (vincolo FK, alla cancellazione: set null); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: no action)

### `assenze_giornata`

Assenze di giornata intera (ferie, malattia, …) valide su tutti i cantieri del dipendente.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `data` | date |  | \\N |  |
| `codice` | varchar(8) |  | \\N |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |

Univoci: `(azienda_id, dipendente_id, data)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict)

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(codice)`

### `festivi`

Festivi aggiuntivi (generali o per cantiere).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `data` | date |  | \\N |  |
| `descrizione` | varchar(160) |  | '' |  |
| `chiave_cantiere` | varchar(120) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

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
    aziende ||--o{ listini : "azienda_id"
    aziende ||--o{ posta_arrivo : "azienda_id"
    aziende ||--o{ preventivi_modelli : "azienda_id"
    cantieri ||--o{ collegamenti_extra : "cantiere_id"
    cantieri ||--o{ listini : "cantiere_id"
    clienti ||--o{ listini : "cliente_id"
    clienti ||--o{ richieste_extra : "cliente_fatt_id"
    contratti ||--o{ preventivi : "contratto_id"
    destinazioni ||--o{ richieste_extra : "destinazione_id"
    destinazioni ||--o{ segnalazioni : "destinazione_id"
    divisioni ||--o{ listini : "divisione_id"
    listini ||--o{ listino_righe : "listino_id"
    listini ||--o{ richiesta_righe : "listino_id"
    md_righe ||--o{ rapportini : "md_riga_id"
    md_teste ||--o{ preventivi : "testa_id"
    md_teste ||--o{ rapportini : "testa_id"
    md_teste ||--o{ richieste_extra : "testa_id"
    md_teste ||--o{ segnalazioni : "testa_id"
    preventivi ||--o{ preventivi_stati : "preventivo_id"
    preventivi_modelli ||--o{ preventivi : "modello_id"
    rapportini ||--o{ collegamenti_extra : "rapportino_id"
    richieste_extra ||--o{ posta_arrivo : "richiesta_id"
    richieste_extra ||--o{ preventivi : "richiesta_id"
    richieste_extra ||--o{ rapportini : "richiesta_id"
    richieste_extra ||--o{ richiesta_righe : "richiesta_id"
    richieste_extra ||--o{ segnalazioni : "richiesta_id"
    segnalazioni ||--o{ posta_arrivo : "segnalazione_id"
    segnalazioni ||--o{ rapportini : "segnalazione_id"
    segnalazioni ||--o{ segnalazioni_stati : "segnalazione_id"
    servizi ||--o{ richieste_extra : "servizio_id"
    tipi_segnalazione ||--o{ segnalazioni : "tipo_id"
    utenti ||--o{ segnalazioni : "responsabile_id"
```

### `richieste_extra`

Richieste di lavori extra del cliente (con preventivo, importo, budget ore, stato). Stato "da_controllare" per quelle arrivate per email (origine = email, email_mittente, email_id per non importarle due volte, riconoscimento = come sono stati ricavati cliente e cantiere).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `destinazione_id` | int(11) | sì | NULL | → `destinazioni.id` |
| `servizio_id` | int(11) | sì | NULL | → `servizi.id` |
| `descrizione` | text | sì | NULL |  |
| `categoria` | enum('preventivo','consuntivo') |  | 'preventivo' |  |
| `importo` | decimal(12,2) | sì | NULL |  |
| `budget_ore` | decimal(8,2) | sì | NULL |  |
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti.id` |
| `origine` | varchar(20) |  | '' |  |
| `email_mittente` | varchar(200) |  | '' |  |
| `email_id` | varchar(250) | sì | NULL |  |
| `riconoscimento` | text | sì | NULL |  |

Univoci: `(testa_id)`

Relazioni: `cliente_fatt_id` → `clienti` (vincolo FK, alla cancellazione: set null); `destinazione_id` → `destinazioni` (vincolo FK, alla cancellazione: set null); `servizio_id` → `servizi` (vincolo FK, alla cancellazione: set null); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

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
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `richiesta_id` | int(11) | sì | NULL | → `richieste_extra.id` |
| `creata_come` | varchar(12) |  | '' |  |
| `segnalazione_id` | int(11) | sì | NULL | → `segnalazioni.id` |
| `smistata_da` | varchar(60) |  | '' |  |
| `smistata_il` | datetime | sì | NULL |  |

Univoci: `(message_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `richiesta_id` → `richieste_extra` (vincolo FK, alla cancellazione: set null); `segnalazione_id` → `segnalazioni` (vincolo FK, alla cancellazione: set null)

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

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `listino_id` → `listini` (vincolo FK, alla cancellazione: restrict); `richiesta_id` → `richieste_extra` (vincolo FK, alla cancellazione: cascade)

### `rapportini`

Rapportini di intervento delle richieste extra o segnalazioni.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `richiesta_id` | int(11) | sì | NULL | → `richieste_extra.id` |
| `eseguito_il` | datetime | sì | NULL |  |
| `eseguito_da` | varchar(60) |  | '' |  |
| `fatt_richiesta_il` | datetime | sì | NULL |  |
| `fatt_richiesta_da` | varchar(60) |  | '' |  |
| `fatt_richiesta_a` | varchar(255) |  | '' |  |
| `manuale` | tinyint(1) |  | 0 |  |
| `data_chiusura` | date | sì | NULL |  |
| `segnalazione_id` | int(11) | sì | NULL | → `segnalazioni.id` |
| `md_riga_id` | int(11) | sì | NULL | → `md_righe.id` |

Univoci: `(testa_id)`

Relazioni: `md_riga_id` → `md_righe` (vincolo FK, alla cancellazione: set null); `richiesta_id` → `richieste_extra` (vincolo FK, alla cancellazione: restrict); `segnalazione_id` → `segnalazioni` (vincolo FK, alla cancellazione: restrict); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

### `collegamenti_extra`

Ore della rilevazione (cantiere, riga, giorno) collegate a un rapportino.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rapportino_id` | int(11) |  | \\N | → `rapportini.id` |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `riga` | varchar(20) |  | \\N |  |
| `giorno` | tinyint(4) |  | \\N |  |

Univoci: `(cantiere_id, anno, mese, riga, giorno)`

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `rapportino_id` → `rapportini` (vincolo FK, alla cancellazione: cascade)

### `segnalazioni`

Segnalazioni (reclami, non conformità, guasti).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `ora` | time | sì | NULL |  |
| `segnalato_da` | varchar(150) |  | '' |  |
| `canale` | varchar(30) |  | '' |  |
| `destinazione_id` | int(11) | sì | NULL | → `destinazioni.id` |
| `tipo_id` | int(11) | sì | NULL | → `tipi_segnalazione.id` |
| `priorita` | enum('bassa','media','alta','urgente') |  | 'media' |  |
| `descrizione` | text | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `responsabile_id` | int(11) | sì | NULL | → `utenti.id` |
| `a_carico_cliente` | tinyint(1) |  | 0 |  |
| `richiesta_id` | int(11) | sì | NULL | → `richieste_extra.id` |
| `causa` | text | sì | NULL |  |
| `azione` | text | sì | NULL |  |
| `risolta_il` | datetime | sì | NULL |  |
| `chiusa_il` | datetime | sì | NULL |  |
| `versione` | int(11) |  | 1 |  |

Univoci: `(testa_id)`

Relazioni: `destinazione_id` → `destinazioni` (vincolo FK, alla cancellazione: set null); `responsabile_id` → `utenti` (vincolo FK, alla cancellazione: restrict); `richiesta_id` → `richieste_extra` (vincolo FK, alla cancellazione: set null); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade); `tipo_id` → `tipi_segnalazione` (vincolo FK, alla cancellazione: set null)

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(nome)`

### `preventivi`

Preventivi (offerte) con revisioni, valori e stato; evasi con un contratto o una richiesta extra.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `destinatario` | text | sì | NULL |  |
| `attenzione` | varchar(200) |  | '' |  |
| `luogo` | varchar(100) |  | '' |  |
| `referente` | varchar(150) |  | '' |  |
| `sezioni` | mediumtext | sì | NULL |  |
| `importo` | decimal(14,2) | sì | NULL |  |
| `versione` | int(11) |  | 1 |  |
| `modello_id` | int(11) | sì | NULL | → `preventivi_modelli.id` |
| `contratto_id` | int(11) | sì | NULL | → `contratti.id` |
| `valore_annuo` | decimal(14,2) | sì | NULL |  |
| `valore_totale` | decimal(14,2) | sì | NULL |  |
| `richiesta_id` | int(11) | sì | NULL | → `richieste_extra.id` |

Univoci: `(testa_id)`

Relazioni: `contratto_id` → `contratti` (vincolo FK, alla cancellazione: restrict); `modello_id` → `preventivi_modelli` (vincolo FK, alla cancellazione: set null); `richiesta_id` → `richieste_extra` (vincolo FK, alla cancellazione: set null); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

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
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `valido_dal` | date |  | \\N |  |
| `nota` | varchar(200) |  | '' |  |
| `modello` | mediumtext |  | \\N |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, valido_dal)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `listini`

Listini prezzi (per cliente o cantiere).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `codice` | varchar(40) | sì | NULL |  |
| `nome` | varchar(200) |  | \\N |  |
| `cliente_id` | int(11) | sì | NULL | → `clienti.id` |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `ribasso` | decimal(7,4) |  | 0.0000 |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | current_timestamp() |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) | sì | NULL | → `divisioni.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict)

### `listino_righe`

Righe dei listini.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `listino_id` | int(11) |  | \\N | → `listini.id` |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `um` | varchar(10) |  | '' |  |
| `prezzo` | decimal(14,4) |  | 0.0000 |  |
| `note` | varchar(255) |  | '' |  |

Univoci: `(listino_id, articolo_id)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `listino_id` → `listini` (vincolo FK, alla cancellazione: cascade)

## Fatturazione e contabilità analitica

Rate dei canoni fatturate (con calcolo della quota parte), movimenti analitici per cantiere, mesi chiusi, piano dei conti, import dell'analitica di Project.

```mermaid
erDiagram
    aree ||--o{ movimenti_analitici : "area_id"
    aziende ||--o{ mesi_analitica : "azienda_id"
    aziende ||--o{ movimenti_analitici : "azienda_id"
    aziende ||--o{ piano_conti : "azienda_id"
    aziende ||--o{ prj_analitica : "azienda_id"
    aziende ||--o{ prj_import_excel : "azienda_id"
    aziende ||--o{ prj_vds_map : "azienda_id"
    aziende ||--o{ rate_fatturazione : "azienda_id"
    canoni ||--o{ movimenti_analitici : "canone_id"
    canoni ||--o{ rate_fatturazione : "canone_id"
    cantieri ||--o{ movimenti_analitici : "cantiere_id"
    cantieri ||--o{ rate_fatturazione : "cantiere_id"
    clienti ||--o{ movimenti_analitici : "cliente_fatt_id (logica)"
    clienti ||--o{ movimenti_analitici : "cliente_id"
    clienti ||--o{ rate_fatturazione : "cliente_fatt_id"
    contratti ||--o{ rate_fatturazione : "contratto_id"
    destinazioni ||--o{ movimenti_analitici : "destinazione_id"
    dipendenti ||--o{ movimenti_analitici : "dipendente_id"
    md_righe ||--o{ rate_fatturazione : "md_riga_id"
    piano_conti ||--o{ movimenti_analitici : "conto_id"
    piano_conti ||--o{ prj_vds_map : "conto_id"
    prj_import_excel ||--o{ prj_analitica : "import_id (logica)"
    servizi ||--o{ movimenti_analitici : "servizio_id"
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
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti.id` |
| `note` | varchar(255) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `canone_id` | int(11) | sì | NULL | → `canoni.id` |
| `calcolo` | text | sì | NULL |  |
| `contratto_id` | int(11) | sì | NULL | → `contratti.id` |
| `md_riga_id` | int(11) | sì | NULL | → `md_righe.id` |

Univoci: `(canone_id, periodo_dal)`; `(md_riga_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `canone_id` → `canoni` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: no action); `cliente_fatt_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `contratto_id` → `contratti` (vincolo FK, alla cancellazione: restrict); `md_riga_id` → `md_righe` (vincolo FK, alla cancellazione: cascade)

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
| `cliente_id` | int(11) | sì | NULL | → `clienti.id` |
| `cliente_fatt_id` | int(11) | sì | NULL | → `clienti` (logica) |
| `destinazione_id` | int(11) | sì | NULL | → `destinazioni.id` |
| `servizio_id` | int(11) | sì | NULL | → `servizi.id` |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `tipologia` | varchar(20) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `ore` | decimal(10,2) | sì | NULL |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `canone_id` | int(11) | sì | NULL | → `canoni.id` |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `canone_id` → `canoni` (vincolo FK, alla cancellazione: set null); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: no action); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `conto_id` → `piano_conti` (vincolo FK, alla cancellazione: restrict); `destinazione_id` → `destinazioni` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `servizio_id` → `servizi` (vincolo FK, alla cancellazione: restrict); `cliente_fatt_id` → `clienti` (relazione logica (gestita dal programma))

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
| `azienda_id` | int(11) |  | 1 | **PK** → `aziende.id` |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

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
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `prj_analitica`

Righe dell'analitica importate da Project (centri di costo, voci di spesa).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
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

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `import_id` → `prj_import_excel` (relazione logica (gestita dal programma))

### `prj_import_excel`

Importazioni dell'analitica di Project.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `file` | varchar(200) |  | '' |  |
| `stato` | enum('in_corso','completato','annullato') |  | 'in_corso' |  |
| `dal` | date | sì | NULL |  |
| `al` | date | sì | NULL |  |
| `rami` | varchar(200) |  | '' |  |
| `righe` | int(11) |  | 0 |  |
| `sostituite` | int(11) |  | 0 |  |
| `ricavi` | decimal(14,2) |  | 0.00 |  |
| `costi` | decimal(14,2) |  | 0.00 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `mesi` | varchar(500) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `prj_vds_map`

Corrispondenza tra voci di spesa di Project e conti del piano.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `azienda_id` | int(11) |  | \\N | **PK** → `aziende.id` |
| `vds` | varchar(150) |  | \\N | **PK** |
| `conto_id` | int(11) | sì | NULL | → `piano_conti.id` |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `conto_id` → `piano_conti` (vincolo FK, alla cancellazione: restrict)

## Acquisti (RdA)

Richieste d'acquisto con righe, fornitori interpellati, offerte, eventi del flusso autorizzativo e messaggi.

```mermaid
erDiagram
    fornitori ||--o{ rda : "fornitore_prop_id"
    fornitori ||--o{ rda_fornitori : "fornitore_id"
    fornitori ||--o{ rda_offerte : "fornitore_id"
    md_righe ||--o{ rda_offerte : "riga_id"
    md_teste ||--o{ rda : "testa_id"
    off_odl ||--o{ rda : "odl_id"
    rda ||--o{ rda_eventi : "rda_id"
    rda ||--o{ rda_fornitori : "rda_id"
    rda ||--o{ rda_messaggi : "rda_id"
    utenti ||--o{ rda : "richiedente_id"
    utenti ||--o{ rda_eventi : "utente_id"
    utenti ||--o{ rda_messaggi : "utente_id"
```

### `rda`

Richieste d'acquisto (RdA).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `richiedente_id` | int(11) |  | \\N | → `utenti.id` |
| `descrizione` | text | sì | NULL |  |
| `data_esecuzione` | date | sì | NULL |  |
| `fornitore_prop_id` | int(11) | sì | NULL | → `fornitori.id` |
| `fornitore_prop` | varchar(200) |  | '' |  |
| `parziale` | tinyint(1) |  | 0 |  |
| `data_pronto` | date | sì | NULL |  |
| `ritirato_il` | datetime | sì | NULL |  |
| `note_magazzino` | text | sì | NULL |  |
| `passo_aut` | tinyint(4) |  | 0 |  |
| `totale` | decimal(14,2) | sì | NULL |  |
| `odl_id` | int(11) | sì | NULL | → `off_odl.id` |

Univoci: `(testa_id)`

Relazioni: `fornitore_prop_id` → `fornitori` (vincolo FK, alla cancellazione: set null); `odl_id` → `off_odl` (vincolo FK, alla cancellazione: restrict); `richiedente_id` → `utenti` (vincolo FK, alla cancellazione: restrict); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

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
| `riga_id` | int(11) |  | \\N | **PK** → `md_righe.id` |
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `prezzo` | decimal(12,4) |  | \\N |  |
| `scelta` | tinyint(1) |  | 0 |  |
| `ore` | decimal(7,2) | sì | NULL |  |

Relazioni: `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `riga_id` → `md_righe` (vincolo FK, alla cancellazione: cascade)

### `rda_eventi`

Eventi del flusso autorizzativo dell'RdA.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rda_id` | int(11) |  | \\N | → `rda.id` |
| `ts` | datetime |  | \\N |  |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `utente` | varchar(120) |  | '' |  |
| `azione` | varchar(30) |  | \\N |  |
| `da_stato` | varchar(20) |  | '' |  |
| `a_stato` | varchar(20) |  | '' |  |
| `nota` | text | sì | NULL |  |
| `passo` | tinyint(4) | sì | NULL |  |

Relazioni: `rda_id` → `rda` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: restrict)

### `rda_messaggi`

Messaggi (chat) dell'RdA.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rda_id` | int(11) |  | \\N | → `rda.id` |
| `ts` | datetime |  | \\N |  |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `utente` | varchar(120) |  | '' |  |
| `testo` | text |  | \\N |  |

Relazioni: `rda_id` → `rda` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: restrict)

## Strade e autostrade

Accordi quadro, attuativi e ODL (tre tabelle separate, senza albero) e cantieri della divisione Strade, collegati con tre campi.

```mermaid
erDiagram
    articoli ||--o{ str_contabilita : "voce_id"
    articoli ||--o{ str_prest_righe : "articolo_id"
    attrezzature ||--o{ str_prest_righe : "attrezzatura_id"
    aziende ||--o{ str_accordi_quadro : "azienda_id"
    aziende ||--o{ str_attuativi : "azienda_id"
    aziende ||--o{ str_contabilita : "azienda_id"
    aziende ||--o{ str_odl : "azienda_id"
    cantieri ||--o{ str_contabilita : "cantiere_id"
    clienti ||--o{ str_accordi_quadro : "committente_id"
    clienti ||--o{ str_attuativi : "committente_id"
    clienti ||--o{ str_odl : "committente_id"
    dipendenti ||--o{ str_prest_righe : "dipendente_id"
    dipendenti ||--o{ str_prest_righe : "operatore_id"
    fornitori ||--o{ str_prest_righe : "fornitore_id"
    listini ||--o{ str_accordi_quadro : "listino_id"
    listini ||--o{ str_attuativi : "listino_id"
    listini ||--o{ str_contabilita : "listino_id"
    listini ||--o{ str_odl : "listino_id"
    mag_lotti ||--o{ str_prest_righe : "lotto_id"
    md_righe ||--o{ str_contabilita : "md_riga_id"
    md_teste ||--o{ str_prestazioni : "testa_id"
    mezzi ||--o{ str_prest_righe : "mezzo_id"
    str_accordi_quadro ||--o{ str_attuativi : "aq_id"
    str_attuativi ||--o{ str_odl : "att_id"
    str_prestazioni ||--o{ str_prest_righe : "prestazione_id"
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
| `listino_id` | int(11) | sì | NULL | → `listini.id` |
| `convalidatore` | varchar(100) |  | '' |  |
| `baw_cantiere` | varchar(40) |  | '' |  |
| `baw_cantiere_scad` | date | sì | NULL |  |
| `baw_mezzi_scad` | date | sì | NULL |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, committente_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `listino_id` → `listini` (vincolo FK, alla cancellazione: restrict)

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
| `tipologia` | enum('lavori','servizi') | sì | NULL |  |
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
| `listino_id` | int(11) | sì | NULL | → `listini.id` |
| `convalidatore` | varchar(100) |  | '' |  |
| `baw_cantiere` | varchar(40) |  | '' |  |
| `baw_cantiere_scad` | date | sì | NULL |  |
| `baw_mezzi_scad` | date | sì | NULL |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, committente_id, codice)`

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `listino_id` → `listini` (vincolo FK, alla cancellazione: restrict)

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
| `listino_id` | int(11) | sì | NULL | → `listini.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, committente_id, codice)`

Relazioni: `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `listino_id` → `listini` (vincolo FK, alla cancellazione: restrict)

### `str_prestazioni`

Strade: documenti prestazione (uno o più per giorno e cantiere, numero P anno/n): data di esecuzione, descrizione e meteo del giorno da Open-Meteo (min/max, condizioni, pioggia, vento, link, dati orari in meteo_dati; la scheda SVG è tra gli allegati str_prest).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `genere` | varchar(10) |  | 'strada' |  |
| `descrizione` | varchar(255) |  | '' |  |
| `versione` | int(11) |  | 1 |  |

Univoci: `(testa_id)`

Relazioni: `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

### `str_prest_righe`

Strade: righe del documento prestazione: personale (dipendente e ore), mezzo e attrezzatura (ore), materiale (da magazzino, da mezzo, da ordine o DDT del fornitore) e noleggio, con quantità, U.M., costo unitario, fornitore e documento.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `prestazione_id` | int(11) |  | \\N | → `str_prestazioni.id` |
| `tipo` | enum('personale','mezzo','attrezzatura','materiale','noleggio') |  | \\N |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `attrezzatura_id` | int(11) | sì | NULL | → `attrezzature.id` |
| `operatore_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `origine` | varchar(12) |  | '' |  |
| `descrizione` | varchar(255) |  | '' |  |
| `quantita` | decimal(12,3) | sì | NULL |  |
| `um` | varchar(12) |  | '' |  |
| `costo_unitario` | decimal(14,4) | sì | NULL |  |
| `documento` | varchar(80) |  | '' |  |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |
| `avvisi` | varchar(500) |  | '' |  |
| `ore_da_dip` | tinyint(1) |  | 0 |  |
| `km` | decimal(9,1) | sì | NULL |  |
| `km_gps` | tinyint(1) |  | 0 |  |
| `lotto_id` | int(11) | sì | NULL | → `mag_lotti.id` |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `lotto_id` → `mag_lotti` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: restrict); `operatore_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: cascade)

### `str_contabilita`

Strade: contabilità del cantiere per giorno sulle voci di elenco prezzi: quantità, prezzo e ribasso copiati dal listino del cantiere al salvataggio (origine manuale o ai).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `data` | date |  | \\N |  |
| `voce_id` | int(11) |  | \\N | → `articoli.id` |
| `quantita` | decimal(14,3) |  | \\N |  |
| `prezzo` | decimal(14,4) |  | \\N |  |
| `ribasso` | decimal(7,4) |  | 0.0000 |  |
| `listino_id` | int(11) | sì | NULL | → `listini.id` |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |
| `origine` | varchar(12) |  | 'manuale' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `md_riga_id` | int(11) | sì | NULL | → `md_righe.id` |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `listino_id` → `listini` (vincolo FK, alla cancellazione: set null); `md_riga_id` → `md_righe` (vincolo FK, alla cancellazione: set null); `voce_id` → `articoli` (vincolo FK, alla cancellazione: restrict)

## Personale Strade

Anagrafica del personale della divisione Strade (separata dai dipendenti Facility), documenti con storico, formazione, abilitazioni e permessi a manovre.

```mermaid
erDiagram
    aree ||--o{ str_alloggi : "area_id"
    aree ||--o{ str_dip_aree : "area_id"
    aziende ||--o{ str_alloggi : "azienda_id"
    aziende ||--o{ str_ccnl : "azienda_id"
    aziende ||--o{ str_tabelle : "azienda_id"
    dipendenti ||--o{ str_dip_aree : "dipendente_id"
    doc_tipi_personale ||--o{ str_risorsa_abilitazioni : "tipo_id"
    md_teste ||--o{ str_alloggi : "contratto_id"
    str_ccnl ||--o{ str_ccnl_livelli : "ccnl_id"
```

### `str_dip_aree`

Personale Strade: aree del dipendente (più di una): decidono quali capi cantiere lo vedono.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `dipendente_id` | int(11) |  | \\N | **PK** → `dipendenti.id` |
| `area_id` | int(11) |  | \\N | **PK** → `aree.id` |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: cascade); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade)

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, tipo, valore)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_alloggi`

Personale Strade: alloggi aziendali.

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `nome` | varchar(100) |  | \\N |  |
| `tipo` | enum('proprieta','affitto') |  | 'proprieta' |  |
| `contratto_id` | int(11) | sì | NULL | → `md_teste.id` |
| `indirizzo` | varchar(200) |  | '' |  |
| `comune` | varchar(100) |  | '' |  |
| `provincia` | char(2) |  | '' |  |
| `lat` | decimal(10,7) | sì | NULL |  |
| `lon` | decimal(10,7) | sì | NULL |  |
| `posti` | smallint(6) | sì | NULL |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `note` | text | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, nome)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `contratto_id` → `md_teste` (vincolo FK, alla cancellazione: set null)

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(ccnl_id, livello, qualifica)`

Relazioni: `ccnl_id` → `str_ccnl` (vincolo FK, alla cancellazione: cascade)

### `str_risorsa_abilitazioni`

Strade: abilitazioni documentali richieste per usare un mezzo o un attrezzatura (tipo di documento ed eventuale categoria di patente).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `genere` | enum('mezzo','attrezzatura') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `tipo_id` | int(11) |  | \\N | → `doc_tipi_personale.id` |
| `categoria` | varchar(10) |  | '' |  |

Univoci: `(genere, ref_id, tipo_id, categoria)`

Relazioni: `tipo_id` → `doc_tipi_personale` (vincolo FK, alla cancellazione: cascade)

## Documenti e allegati

Tutti i file caricati (allegati, con tipo e riferimento), archivio documentale con categorie a due livelli e collegamenti a più oggetti.

```mermaid
erDiagram
    aziende ||--o{ allegati : "azienda_id"
    divisioni ||--o{ allegati : "divisione_id"
    divisioni ||--o{ doc_categorie : "divisione_id"
    doc_categorie ||--o{ allegati : "categoria_id"
```

### `allegati`

Tutti i file caricati: tipo (contratto, richiesta, documento, …) + ref_id, nome, dimensione, azienda e divisione; categoria_id (archivio) e tipo_allegato_id (sottocategoria di doc_categorie per allegati di richieste e rapportini).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `tipo` | enum('richiesta','rapportino','cliente','prev_stampa','prev_corredo','prev_pdf','segnalazione','contr_stampa','contr_corredo','contr_pdf','documento','str_nodo','str_aq','str_att','str_odl','str_prest','str_dipdoc','str_ccnl','str_cantiere','str_fornitore','art_tecnica','art_sicurezza','rda','str_hr_rich','str_hr_modello','str_hr_firma','str_hr_lettera','str_prog','str_anomalia','str_mezzo','str_segn','str_segn_img','str_mezzodoc','mz_modello','nomina','fi_refresh','ns_spesa','sol_controllo','sol_doc','vs_visita','vs_foto','vs_firma','cd_richiesta','cd_pratica','mag_lotto','mag_arrivo','art_indizio','off_pass','off_firma','artf_tecnica','artf_sicurezza','aw_doc') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `nome` | varchar(200) |  | \\N |  |
| `file` | varchar(120) |  | \\N |  |
| `mime` | varchar(80) |  | \\N |  |
| `dimensione` | int(11) |  | \\N |  |
| `caricato` | datetime |  | current_timestamp() |  |
| `caricato_da` | varchar(60) |  | '' |  |
| `ordine` | int(11) |  | 0 |  |
| `gruppo` | varchar(5) |  | '' |  |
| `categoria_id` | int(11) | sì | NULL | → `doc_categorie.id` |
| `descrizione` | varchar(255) |  | '' |  |
| `lingua` | char(2) | sì | NULL |  |
| `data_doc` | date | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) | sì | NULL | → `divisioni.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `categoria_id` → `doc_categorie` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: set null)

### `doc_categorie`

Categorie e sottocategorie di tutti i documenti (due livelli). ambito: archivio, cliente (tipi dei documenti dei clienti, con campi_contratto) o richiesta (tipi degli allegati delle richieste extra, con in_fatturazione).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(120) |  | \\N |  |
| `padre_id` | int(11) | sì | NULL | → `doc_categorie.id` |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `in_app` | tinyint(1) |  | 0 |  |
| `divisione_id` | int(11) | sì | NULL | → `divisioni.id` |
| `ambito` | varchar(20) |  | 'archivio' |  |
| `in_fatturazione` | tinyint(1) |  | 0 |  |
| `campi_contratto` | tinyint(1) |  | 0 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict); `padre_id` → `doc_categorie` (vincolo FK, alla cancellazione: restrict)

## Altre tabelle



```mermaid
erDiagram
    aliquote_iva ||--o{ clienti_amm : "aliquota_iva_id"
    aliquote_iva ||--o{ cv_iva : "aliquota_iva_id"
    aliquote_iva ||--o{ cv_iva : "azienda_id"
    aliquote_iva ||--o{ fornitori_amm : "aliquota_iva_id"
    allegati ||--o{ allegati_link : "allegato_id"
    allegati ||--o{ app_letture : "allegato_id"
    allegati ||--o{ art_web_proposte : "allegato_id"
    allegati ||--o{ flu_eventi : "allegato_id"
    allegati ||--o{ import_file : "allegato_id"
    allegati ||--o{ off_pass_foto : "allegato_id"
    an_cdc ||--o{ an_prj_cdc : "cdc_id"
    an_cdc ||--o{ an_quote : "cdc_id"
    an_cdc ||--o{ an_quote : "dest_cdc_id"
    an_cdc ||--o{ an_righe : "cdc_id"
    an_cdc ||--o{ an_righe : "cdc_origine_id"
    an_cdc ||--o{ md_righe : "an_cdc_id"
    an_cdc ||--o{ ol_attribuzioni : "cdc_id"
    an_cdc_tipi ||--o{ an_cdc : "tipo_id"
    an_cdc_tipi ||--o{ an_teste : "cdc_tipo_id"
    an_cdc_tipi ||--o{ an_vds_tipi : "tipo_id"
    an_prj_mov ||--o{ an_righe : "prj_mov_id"
    an_teste ||--o{ an_righe : "testa_id"
    an_vds ||--o{ an_conti_vds : "vds_id"
    an_vds ||--o{ an_prj_vds : "vds_id"
    an_vds ||--o{ an_righe : "vds_id"
    an_vds ||--o{ an_vds_tipi : "vds_id"
    an_vds ||--o{ articoli_divisioni : "an_vds_id"
    an_vds ||--o{ md_righe : "an_vds_id"
    an_vds ||--o{ ns_categorie : "an_vds_id"
    an_vds ||--o{ ol_attribuzioni : "vds_id"
    app_dispositivi ||--o{ app_letture : "dispositivo_id"
    app_dispositivi ||--o{ app_posizioni : "dispositivo_id"
    app_dispositivi ||--o{ str_timbrature : "dispositivo_id"
    arc_cartelle ||--o{ arc_posizioni : "cartella_id"
    arc_file ||--o{ arc_estratti : "file_id"
    arc_file ||--o{ arc_posizioni : "file_id"
    arc_file ||--o{ arc_testi : "file_id"
    arc_file ||--o{ arc_zip : "file_id"
    arc_posizioni ||--o{ arc_estratti : "posizione_id"
    arc_posizioni ||--o{ flu_eventi : "arc_posizione_id"
    arc_posizioni ||--o{ ris_iscrizioni : "arc_posizione_id"
    aree ||--o{ an_cdc : "area_id"
    aree ||--o{ attrezzature : "area_id"
    aree ||--o{ dipendenti_divisioni : "area_id"
    aree ||--o{ md_teste : "area_id"
    aree ||--o{ mezzi : "area_id"
    aree ||--o{ nomine_aree : "area_id"
    aree ||--o{ org_schemi : "area_id"
    aree ||--o{ str_hr_richieste : "area_id"
    aree ||--o{ str_magazzini : "area_id"
    aree ||--o{ str_magazzino_aree : "area_id"
    aree ||--o{ str_risorsa_aree : "area_id"
    aree ||--o{ str_squadre_tipo : "area_id"
    art_indizi ||--o{ art_web : "indizio_id"
    art_indizi ||--o{ mag_inventario_righe : "indizio_id"
    art_sostituzioni ||--o{ art_sostituzioni_righe : "sost_id"
    art_web ||--o{ art_web_proposte : "web_id"
    articoli ||--o{ art_indizi : "articolo_id"
    articoli ||--o{ art_simili_esclusi : "a_id"
    articoli ||--o{ art_simili_esclusi : "b_id"
    articoli ||--o{ art_sinonimi : "articolo_id"
    articoli ||--o{ art_sostituzioni : "nuovo_id"
    articoli ||--o{ art_sostituzioni : "vecchio_id"
    articoli ||--o{ art_web : "articolo_id"
    articoli ||--o{ art_web_classe : "articolo_id"
    articoli ||--o{ articoli_amm : "articolo_id"
    articoli ||--o{ articoli_barriera : "articolo_id"
    articoli ||--o{ articoli_codici : "articolo_id"
    articoli ||--o{ articoli_divisioni : "articolo_id"
    articoli ||--o{ articoli_ultimo_acquisto : "articolo_id"
    articoli ||--o{ forn_prezzi_portale : "articolo_id"
    articoli ||--o{ forn_prezzi_project : "articolo_id"
    articoli ||--o{ mag_cmp : "articolo_id"
    articoli ||--o{ mag_inventario_righe : "articolo_id"
    articoli ||--o{ mag_lotti : "articolo_id"
    articoli ||--o{ md_righe : "articolo_id"
    articoli ||--o{ md_righe : "voce_id"
    articoli ||--o{ sto_cont_giornate_voci : "articolo_id"
    articoli ||--o{ sto_cont_righe : "articolo_id"
    articoli ||--o{ str_movimenti : "articolo_id"
    articoli ||--o{ str_prest_lavorazioni : "voce_id"
    articoli ||--o{ str_prog_materiali : "articolo_id"
    articoli ||--o{ str_prog_obiettivi : "voce_id"
    articoli ||--o{ str_prog_segn_var : "articolo_id"
    articoli ||--o{ str_segn_distinta : "articolo_id"
    articoli ||--o{ str_segn_elem_art : "articolo_id"
    articoli ||--o{ str_segn_voci : "articolo_id"
    articoli_classi ||--o{ articoli_amm : "classe_id"
    articoli_classi ||--o{ articoli_amm : "sottoclasse_id"
    articoli_classi ||--o{ articoli_amm : "tipologia_id"
    articoli_tipi ||--o{ mag_doc_richiesti : "tipo_id"
    ass_sessioni ||--o{ ass_comandi : "sessione_id"
    attrezzature ||--o{ attrezzature_amm : "attrezzatura_id"
    attrezzature ||--o{ attrezzature_divisioni : "attrezzatura_id"
    attrezzature ||--o{ azioni_correttive : "attrezzatura_id"
    attrezzature ||--o{ documenti_mezzi : "attrezzatura_id"
    attrezzature ||--o{ gas_alias : "attrezzatura_id"
    attrezzature ||--o{ gas_movimenti : "attrezzatura_id"
    attrezzature ||--o{ sol_accessori : "attrezzatura_id"
    attrezzature ||--o{ sol_controlli : "attrezzatura_id"
    attrezzature ||--o{ str_anomalie : "attrezzatura_id"
    attrezzature ||--o{ str_evento_mezzi : "attrezzatura_id"
    aziende ||--o{ aliquote_iva : "azienda_id"
    aziende ||--o{ an_cdc : "azienda_id"
    aziende ||--o{ an_cdc_tipi : "azienda_id"
    aziende ||--o{ an_prj_cdc : "azienda_id"
    aziende ||--o{ an_prj_mov : "azienda_id"
    aziende ||--o{ an_prj_vds : "azienda_id"
    aziende ||--o{ an_teste : "azienda_id"
    aziende ||--o{ an_vds : "azienda_id"
    aziende ||--o{ app_dispositivi : "azienda_id"
    aziende ||--o{ app_posizioni : "azienda_id"
    aziende ||--o{ art_indizi : "azienda_id"
    aziende ||--o{ art_sinonimi : "azienda_id"
    aziende ||--o{ art_sostituzioni : "azienda_id"
    aziende ||--o{ art_web : "azienda_id"
    aziende ||--o{ articoli_classi : "azienda_id"
    aziende ||--o{ articoli_codici : "azienda_id"
    aziende ||--o{ articoli_tipi : "azienda_id"
    aziende ||--o{ attrezzature : "azienda_id"
    aziende ||--o{ azioni_correttive : "azienda_id"
    aziende ||--o{ banche : "azienda_id"
    aziende ||--o{ cd_richieste : "azienda_id"
    aziende ||--o{ centri_costo : "azienda_id"
    aziende ||--o{ clienti_amm : "azienda_id"
    aziende ||--o{ costi : "azienda_id"
    aziende ||--o{ cv_banche : "azienda_id"
    aziende ||--o{ cv_clienti : "azienda_id"
    aziende ||--o{ cv_conti : "azienda_id"
    aziende ||--o{ cv_dip_conti : "azienda_id"
    aziende ||--o{ cv_dipendenti : "azienda_id"
    aziende ||--o{ cv_fornitori : "azienda_id"
    aziende ||--o{ cv_iva : "azienda_id"
    aziende ||--o{ cv_pagamenti : "azienda_id"
    aziende ||--o{ cv_tipi : "azienda_id"
    aziende ||--o{ doc_tipi_mezzi : "azienda_id"
    aziende ||--o{ doc_tipi_personale : "azienda_id"
    aziende ||--o{ docaz_revisioni : "azienda_id"
    aziende ||--o{ docaz_testi : "azienda_id"
    aziende ||--o{ documenti : "azienda_id"
    aziende ||--o{ fi_test : "azienda_id"
    aziende ||--o{ flu_modelli : "azienda_id"
    aziende ||--o{ forn_portali : "azienda_id"
    aziende ||--o{ forn_qualifiche : "azienda_id"
    aziende ||--o{ fornitori_amm : "azienda_id"
    aziende ||--o{ gas_alias : "azienda_id"
    aziende ||--o{ gas_badge : "azienda_id"
    aziende ||--o{ gas_cisterne : "azienda_id"
    aziende ||--o{ gas_dichiarazioni : "azienda_id"
    aziende ||--o{ gas_movimenti : "azienda_id"
    aziende ||--o{ gas_titano : "azienda_id"
    aziende ||--o{ ia_chiamate : "azienda_id"
    aziende ||--o{ import_file : "azienda_id"
    aziende ||--o{ mag_arrivi : "azienda_id"
    aziende ||--o{ mag_chiusure : "azienda_id"
    aziende ||--o{ mag_cmp : "azienda_id"
    aziende ||--o{ mag_doc_richiesti : "azienda_id"
    aziende ||--o{ mag_inventari : "azienda_id"
    aziende ||--o{ mag_lotti : "azienda_id"
    aziende ||--o{ md_causali : "azienda_id"
    aziende ||--o{ md_teste : "azienda_id"
    aziende ||--o{ md_tipi : "azienda_id"
    aziende ||--o{ menu_cfg : "azienda_id"
    aziende ||--o{ mezzi : "azienda_id"
    aziende ||--o{ mezzi_classi : "azienda_id"
    aziende ||--o{ mezzi_classi : "proprietario_azienda_id"
    aziende ||--o{ mezzi_modelli : "azienda_id"
    aziende ||--o{ nc_fornitori : "azienda_id"
    aziende ||--o{ nomine : "azienda_id"
    aziende ||--o{ nomine_tipi : "azienda_id"
    aziende ||--o{ ns_categorie : "azienda_id"
    aziende ||--o{ odoo_mig_mappa : "azienda_id"
    aziende ||--o{ off_cause : "azienda_id"
    aziende ||--o{ off_controlli : "azienda_id"
    aziende ||--o{ off_lavorazioni : "azienda_id"
    aziende ||--o{ off_letture : "azienda_id"
    aziende ||--o{ off_motivi : "azienda_id"
    aziende ||--o{ off_officine : "azienda_id"
    aziende ||--o{ off_solleciti : "azienda_id"
    aziende ||--o{ ol_movimenti : "azienda_id"
    aziende ||--o{ ol_orfani : "azienda_id (logica)"
    aziende ||--o{ ol_prima_nota : "azienda_id"
    aziende ||--o{ ore_registro : "azienda_id"
    aziende ||--o{ org_esterni : "azienda_id"
    aziende ||--o{ org_schemi : "azienda_id"
    aziende ||--o{ pagamenti : "azienda_id"
    aziende ||--o{ pdc : "azienda_id"
    aziende ||--o{ pec_caselle : "azienda_id"
    aziende ||--o{ pec_messaggi : "azienda_id"
    aziende ||--o{ prj_corse : "azienda_id"
    aziende ||--o{ rec_autisti : "azienda_id"
    aziende ||--o{ rec_mezzi : "azienda_id"
    aziende ||--o{ ris_riserve : "azienda_id"
    aziende ||--o{ soa_attestazioni : "azienda_id"
    aziende ||--o{ sol_controlli : "azienda_id"
    aziende ||--o{ sol_tipi : "azienda_id"
    aziende ||--o{ sto_cont_importazioni : "azienda_id"
    aziende ||--o{ sto_cont_odl : "azienda_id"
    aziende ||--o{ sto_cont_rapportini : "azienda_id"
    aziende ||--o{ storico_modifiche : "azienda_id"
    aziende ||--o{ str_anomalie : "azienda_id"
    aziende ||--o{ str_centri : "azienda_id"
    aziende ||--o{ str_cont_costi : "azienda_id"
    aziende ||--o{ str_cont_giorni : "azienda_id"
    aziende ||--o{ str_eventi : "azienda_id"
    aziende ||--o{ str_gps : "azienda_id"
    aziende ||--o{ str_hr_lettere : "azienda_id"
    aziende ||--o{ str_hr_modelli : "azienda_id"
    aziende ||--o{ str_hr_richieste : "azienda_id"
    aziende ||--o{ str_magazzini : "azienda_id"
    aziende ||--o{ str_movimenti : "azienda_id"
    aziende ||--o{ str_ore_scelte : "azienda_id"
    aziende ||--o{ str_prest_prj : "azienda_id"
    aziende ||--o{ str_prest_spostamenti : "azienda_id"
    aziende ||--o{ str_prog_log : "azienda_id"
    aziende ||--o{ str_segn_doc : "azienda_id"
    aziende ||--o{ str_segn_elem_art : "azienda_id"
    aziende ||--o{ str_sic_schede : "azienda_id"
    aziende ||--o{ str_squadre_tipo : "azienda_id"
    aziende ||--o{ str_timbrature : "azienda_id"
    aziende ||--o{ str_tipi_lavorazione : "azienda_id"
    aziende ||--o{ ver_esecuzioni : "azienda_id"
    aziende ||--o{ viste : "azienda_id"
    aziende ||--o{ voci_spesa : "azienda_id"
    aziende ||--o{ vs_visite : "azienda_id"
    aziende ||--o{ vs_voci : "azienda_id"
    banche ||--o{ cv_banche : "azienda_id"
    banche ||--o{ cv_banche : "banca_id"
    cantieri ||--o{ cantieri_facility : "cantiere_id"
    cantieri ||--o{ cantieri_strade : "cantiere_id"
    cantieri ||--o{ cd_richieste : "cantiere_id"
    cantieri ||--o{ mag_arrivi : "cantiere_id"
    cantieri ||--o{ md_righe : "cantiere_id"
    cantieri ||--o{ md_teste : "cantiere_id"
    cantieri ||--o{ off_officine : "cantiere_id"
    cantieri ||--o{ ore_registro : "cantiere_id"
    cantieri ||--o{ sto_cont_rapportini : "cantiere_id"
    cantieri ||--o{ str_anomalie : "cantiere_id"
    cantieri ||--o{ str_cont_costi : "cantiere_id"
    cantieri ||--o{ str_cont_giorni : "cantiere_id"
    cantieri ||--o{ str_ore_scelte : "cantiere_id"
    cantieri ||--o{ str_sic_schede : "cantiere_id"
    cantieri ||--o{ str_timbrature : "cantiere_id"
    cantieri ||--o{ vs_visite : "cantiere_id"
    cd_pratiche ||--o{ cd_eventi : "pratica_id"
    cd_pratiche ||--o{ cd_lettere : "pratica_id"
    cd_richieste ||--o{ cd_eventi : "richiesta_id"
    cd_richieste ||--o{ cd_messaggi : "richiesta_id"
    cd_richieste ||--o{ cd_pratiche : "richiesta_id"
    centri_costo ||--o{ attrezzature_amm : "centro_costo_id"
    centri_costo ||--o{ gas_cisterne : "centro_costo_id"
    centri_costo ||--o{ md_righe : "centro_costo_id"
    centri_costo ||--o{ mezzi_amm : "centro_costo_id"
    centri_costo ||--o{ off_officine : "centro_costo_id"
    clienti ||--o{ clienti_amm : "cliente_id"
    clienti ||--o{ clienti_divisioni : "cliente_id"
    clienti ||--o{ cv_clienti : "azienda_id"
    clienti ||--o{ cv_clienti : "cliente_id"
    clienti ||--o{ documenti_clienti : "cliente_id"
    clienti ||--o{ md_teste : "cliente_id"
    clienti ||--o{ ol_movimenti : "cliente_id"
    clienti ||--o{ sto_cont_importazioni : "committente_id"
    clienti ||--o{ sto_cont_odl : "committente_id"
    clienti ||--o{ sto_cont_rapportini : "committente_id"
    clienti ||--o{ str_centri : "committente_id"
    clienti ||--o{ str_committenti_cfg : "cliente_id"
    clienti ||--o{ str_segn_doc : "cliente_id"
    clienti ||--o{ str_strade_committenti : "cliente_id"
    col_voci ||--o{ col_assegnazioni : "voce_id"
    col_voci ||--o{ col_esiti : "voce_id"
    col_voci ||--o{ col_segnalazioni : "voce_id"
    cpv ||--o{ contratto_qualifiche : "cpv"
    dipendenti ||--o{ al_assegnazioni : "dipendente_id"
    dipendenti ||--o{ app_dispositivi : "dipendente_id"
    dipendenti ||--o{ app_invii : "dipendente_id"
    dipendenti ||--o{ app_letture : "dipendente_id"
    dipendenti ||--o{ app_posizioni : "dipendente_id"
    dipendenti ||--o{ ass_sessioni : "dipendente_id (logica)"
    dipendenti ||--o{ azioni_correttive : "dipendente_id"
    dipendenti ||--o{ cd_pratiche : "dipendente_id"
    dipendenti ||--o{ cv_dip_conti : "azienda_id"
    dipendenti ||--o{ cv_dip_conti : "dipendente_id"
    dipendenti ||--o{ cv_dipendenti : "azienda_id"
    dipendenti ||--o{ cv_dipendenti : "dipendente_id"
    dipendenti ||--o{ dipendenti_amm : "dipendente_id"
    dipendenti ||--o{ dipendenti_divisioni : "dipendente_id"
    dipendenti ||--o{ documenti_personale : "dipendente_id"
    dipendenti ||--o{ fi_refresh : "docente_id"
    dipendenti ||--o{ fi_refresh_part : "dipendente_id"
    dipendenti ||--o{ fi_test : "dipendente_id"
    dipendenti ||--o{ gas_badge : "dipendente_id"
    dipendenti ||--o{ gas_movimenti : "dipendente_id"
    dipendenti ||--o{ md_righe : "dipendente_id"
    dipendenti ||--o{ md_teste : "caposquadra_id"
    dipendenti ||--o{ md_teste : "dipendente_id"
    dipendenti ||--o{ mezzi : "caposquadra_id"
    dipendenti ||--o{ nomine : "dipendente_id"
    dipendenti ||--o{ off_passaggi : "autista_id"
    dipendenti ||--o{ ol_prima_nota : "dipendente_id"
    dipendenti ||--o{ ore_registro : "dipendente_id"
    dipendenti ||--o{ org_nodi_persone : "dipendente_id"
    dipendenti ||--o{ pers_ferie : "dipendente_id"
    dipendenti ||--o{ rec_autisti : "dipendente_id"
    dipendenti ||--o{ sol_controlli : "verificatore_id"
    dipendenti ||--o{ sto_cont_risorse : "dipendente_id"
    dipendenti ||--o{ str_anomalie : "dipendente_id"
    dipendenti ||--o{ str_appalto : "capo_cantiere_id"
    dipendenti ||--o{ str_evento_avvisi : "dipendente_id"
    dipendenti ||--o{ str_evento_part : "dipendente_id"
    dipendenti ||--o{ str_gps : "dipendente_id"
    dipendenti ||--o{ str_hr_candidati : "dipendente_id"
    dipendenti ||--o{ str_hr_lettere : "dipendente_id"
    dipendenti ||--o{ str_ore_scelte : "dipendente_id"
    dipendenti ||--o{ str_prog_log : "dipendente_id"
    dipendenti ||--o{ str_prog_membri : "dipendente_id"
    dipendenti ||--o{ str_prog_risorse : "dipendente_id"
    dipendenti ||--o{ str_prog_squadre : "obiettivo_ok_da"
    dipendenti ||--o{ str_prog_squadre : "presa_da"
    dipendenti ||--o{ str_prog_versioni : "dipendente_id"
    dipendenti ||--o{ str_sic_schede : "dipendente_id"
    dipendenti ||--o{ str_squadre_tipo_membri : "dipendente_id"
    dipendenti ||--o{ str_squadre_tipo_risorse : "dipendente_id"
    dipendenti ||--o{ str_squadre_tipo_sostituti : "dipendente_id"
    dipendenti ||--o{ str_timbrature : "dipendente_id"
    dipendenti ||--o{ vs_persone : "dipendente_id"
    dipendenti ||--o{ vs_visite : "ispettore_id"
    dipendenti ||--o{ vs_visite : "preposto_id"
    divisioni ||--o{ an_cdc : "divisione_id"
    divisioni ||--o{ an_cdc_tipi : "divisione_id"
    divisioni ||--o{ an_conti_vds : "divisione_id"
    divisioni ||--o{ an_mesi : "divisione_id"
    divisioni ||--o{ an_prj_cdc : "divisione_id"
    divisioni ||--o{ an_prj_mov : "divisione_id"
    divisioni ||--o{ an_prj_vds : "divisione_id"
    divisioni ||--o{ an_teste : "divisione_id"
    divisioni ||--o{ an_vds : "divisione_id"
    divisioni ||--o{ articoli_divisioni : "divisione_id"
    divisioni ||--o{ attrezzature_divisioni : "divisione_id"
    divisioni ||--o{ clienti_divisioni : "divisione_id"
    divisioni ||--o{ dipendenti_divisioni : "divisione_id"
    divisioni ||--o{ divisioni_funzioni : "divisione_id"
    divisioni ||--o{ documenti : "divisione_id"
    divisioni ||--o{ fornitori_divisioni : "divisione_id"
    divisioni ||--o{ md_teste : "divisione_id"
    divisioni ||--o{ menu_cfg : "divisione_id"
    divisioni ||--o{ mezzi_divisioni : "divisione_id"
    divisioni ||--o{ ns_categorie : "divisione_id"
    divisioni ||--o{ ol_attribuzioni : "divisione_id"
    divisioni ||--o{ ore_registro : "divisione_id"
    divisioni ||--o{ viste : "divisione_id"
    doc_categorie ||--o{ doc_tipi_mezzi : "categoria_id"
    doc_categorie ||--o{ doc_tipi_personale : "categoria_id"
    doc_categorie ||--o{ documenti : "categoria_id"
    doc_categorie ||--o{ import_file : "categoria_id"
    doc_tipi_mezzi ||--o{ documenti_mezzi : "tipo_id"
    doc_tipi_mezzi ||--o{ str_eventi : "mz_tipo_id"
    doc_tipi_personale ||--o{ documenti_personale : "tipo_id"
    doc_tipi_personale ||--o{ str_eventi : "tipo_id"
    documenti ||--o{ documenti_clienti : "documento_id"
    documenti ||--o{ documenti_mezzi : "documento_id"
    documenti ||--o{ documenti_personale : "documento_id"
    documenti ||--o{ documenti_personale : "padre_id"
    documenti ||--o{ str_dip_doc_rinnovi : "doc_id"
    documenti ||--o{ str_evento_mezzi : "doc_id"
    documenti ||--o{ str_evento_part : "doc_id"
    documenti ||--o{ str_hr_lettere : "doc_id"
    fi_refresh ||--o{ fi_refresh_part : "evento_id"
    fi_test ||--o{ azioni_correttive : "test_id"
    flu_eventi ||--o{ cel_righe : "evento_id"
    flu_eventi ||--o{ flu_invii : "evento_id"
    flu_eventi ||--o{ ris_iscrizioni : "evento_id"
    flu_eventi ||--o{ ris_riserve : "evento_id"
    flu_eventi ||--o{ ris_scarti : "evento_id"
    flu_modelli ||--o{ flu_invii : "modello_id"
    flu_passi ||--o{ flu_modelli : "passo"
    flu_passi ||--o{ flu_regole : "passo"
    flu_regole ||--o{ flu_invii : "regola_id"
    forn_portali ||--o{ forn_catalogo : "portale_id"
    forn_portali ||--o{ forn_portale_prezzi : "portale_id"
    forn_portali ||--o{ forn_portali_chiamate : "portale_id"
    fornitori ||--o{ art_indizi : "fornitore_id"
    fornitori ||--o{ art_web_proposte : "fornitore_id"
    fornitori ||--o{ articoli_codici : "fornitore_id"
    fornitori ||--o{ articoli_ultimo_acquisto : "fornitore_id"
    fornitori ||--o{ cv_fornitori : "azienda_id"
    fornitori ||--o{ cv_fornitori : "fornitore_id"
    fornitori ||--o{ forn_portali : "fornitore_id"
    fornitori ||--o{ forn_prezzi_portale : "fornitore_id"
    fornitori ||--o{ forn_prezzi_project : "fornitore_id"
    fornitori ||--o{ forn_qualifiche : "fornitore_id"
    fornitori ||--o{ fornitori_amm : "fornitore_id"
    fornitori ||--o{ fornitori_divisioni : "fornitore_id"
    fornitori ||--o{ fornitori_tipi : "fornitore_id"
    fornitori ||--o{ gas_movimenti : "fornitore_id"
    fornitori ||--o{ mag_arrivi : "fornitore_id"
    fornitori ||--o{ mag_lotti : "fornitore_id"
    fornitori ||--o{ md_teste : "fornitore_id"
    fornitori ||--o{ mezzi_classi : "azienda_id"
    fornitori ||--o{ mezzi_classi : "proprietario_fornitore_id"
    fornitori ||--o{ nc_fornitori : "fornitore_id"
    fornitori ||--o{ off_mezzi : "proprietario_fornitore_id"
    fornitori ||--o{ off_officine : "azienda_id"
    fornitori ||--o{ off_officine : "fornitore_id"
    fornitori ||--o{ ol_movimenti : "fornitore_id"
    fornitori ||--o{ org_esterni : "fornitore_id"
    fornitori ||--o{ sol_controlli : "fornitore_id"
    fornitori ||--o{ str_eventi : "fornitore_id"
    frequenze_fatturazione ||--o{ cantieri_facility : "frequenza_id"
    gas_badge ||--o{ gas_movimenti : "badge_id"
    gas_cisterne ||--o{ gas_alias : "cisterna_id"
    gas_cisterne ||--o{ gas_dichiarazioni : "cisterna_id"
    gas_cisterne ||--o{ gas_misure : "cisterna_id"
    gas_cisterne ||--o{ gas_movimenti : "cisterna_dest_id"
    gas_cisterne ||--o{ gas_movimenti : "cisterna_id"
    gas_movimenti ||--o{ gas_titano : "movimento_id"
    lingue ||--o{ app_dispositivi : "lingua"
    lingue ||--o{ cittadinanze_lingue : "lingua"
    listini ||--o{ str_segn_voci : "listino_id"
    mag_arrivi ||--o{ nc_fornitori : "arrivo_id"
    mag_inventari ||--o{ mag_inventario_righe : "inventario_id"
    mag_lotti ||--o{ md_righe : "lotto_id"
    mag_lotti ||--o{ str_movimenti : "lotto_id"
    man_finestre ||--o{ man_coinvolti : "finestra_id"
    md_causali ||--o{ md_teste : "causale_id"
    md_righe ||--o{ al_assegnazioni : "prenotazione_riga_id"
    md_righe ||--o{ an_righe : "md_riga_id"
    md_righe ||--o{ mag_lotti : "md_riga_id"
    md_righe ||--o{ md_evasioni : "origine_riga_id"
    md_righe ||--o{ md_evasioni : "riga_id"
    md_righe ||--o{ md_righe_eventi : "riga_id"
    md_righe ||--o{ ns_righe : "md_riga_id"
    md_righe ||--o{ off_rda_righe : "riga_id"
    md_righe ||--o{ ol_pn_righe : "md_riga_id"
    md_righe ||--o{ ol_righe : "riga_id"
    md_teste ||--o{ an_teste : "md_testa_id"
    md_teste ||--o{ azioni_correttive : "md_id"
    md_teste ||--o{ flu_eventi : "md_testa_id"
    md_teste ||--o{ mag_arrivi : "md_id"
    md_teste ||--o{ mag_arrivi : "of_id"
    md_teste ||--o{ mag_inventari : "rett_meno_id"
    md_teste ||--o{ mag_inventari : "rett_piu_id"
    md_teste ||--o{ md_approvazioni : "testa_id"
    md_teste ||--o{ md_righe : "testa_id"
    md_teste ||--o{ nc_fornitori : "md_id"
    md_teste ||--o{ off_letture : "testa_id"
    md_teste ||--o{ off_odl : "testa_id"
    md_teste ||--o{ off_passaggi : "testa_id"
    md_teste ||--o{ ol_doc : "testa_id"
    md_teste ||--o{ ol_pagamenti : "testa_id"
    md_teste ||--o{ ol_scadenze : "testa_id"
    md_teste ||--o{ pers_ferie : "testa_id"
    md_teste ||--o{ str_prog_squadre : "testa_id"
    md_tipi ||--o{ cv_tipi : "azienda_id"
    md_tipi ||--o{ cv_tipi : "tipo_id"
    md_tipi ||--o{ md_teste : "tipo_id"
    mezzi ||--o{ conv_gas_titolo : "mezzo_id"
    mezzi ||--o{ conv_proprieta : "mezzo_id"
    mezzi ||--o{ documenti_mezzi : "mezzo_id"
    mezzi ||--o{ gas_alias : "mezzo_id"
    mezzi ||--o{ gas_movimenti : "mezzo_id"
    mezzi ||--o{ mezzi_amm : "mezzo_id"
    mezzi ||--o{ mezzi_divisioni : "mezzo_id"
    mezzi ||--o{ mezzi_gasolio : "mezzo_id"
    mezzi ||--o{ ns_righe : "mezzo_id"
    mezzi ||--o{ off_letture : "azienda_id"
    mezzi ||--o{ off_letture : "mezzo_id"
    mezzi ||--o{ off_mezzi : "mezzo_id"
    mezzi ||--o{ off_odl : "mezzo_id"
    mezzi ||--o{ rec_mezzi : "mezzo_id"
    mezzi ||--o{ rec_presenze : "mezzo_id"
    mezzi ||--o{ sol_accessori : "mezzo_id"
    mezzi ||--o{ sol_controlli : "mezzo_id"
    mezzi ||--o{ sto_cont_risorse : "mezzo_id"
    mezzi ||--o{ str_anomalie : "mezzo_id"
    mezzi ||--o{ str_evento_mezzi : "mezzo_id"
    mezzi ||--o{ str_gps : "mezzo_id"
    mezzi ||--o{ str_prest_strade : "furgone_id"
    mezzi ||--o{ vs_righe : "mezzo_id"
    mezzi_classi ||--o{ attrezzature_amm : "categoria_id"
    mezzi_classi ||--o{ attrezzature_amm : "possesso_id"
    mezzi_classi ||--o{ conv_proprieta : "possesso_id"
    mezzi_classi ||--o{ mezzi_amm : "categoria_id"
    mezzi_classi ||--o{ mezzi_amm : "possesso_id"
    mezzi_classi ||--o{ off_lav_categorie : "categoria_id"
    mezzi_modelli ||--o{ attrezzature : "modello_id"
    mezzi_modelli ||--o{ mezzi : "modello_id"
    nc_fornitori ||--o{ azioni_correttive : "nc_id"
    nomine ||--o{ nomine_aree : "nomina_id"
    nomine_tipi ||--o{ nomine : "tipo_id"
    nomine_tipi ||--o{ org_nodi : "nomina_tipo_id"
    ns_categorie ||--o{ ns_righe : "categoria_id"
    off_cause ||--o{ off_odl : "causa_id"
    off_controlli ||--o{ off_pass_dotazioni : "controllo_id"
    off_controlli ||--o{ off_pass_foto : "controllo_id"
    off_lavorazioni ||--o{ off_int_lavorazioni : "lavorazione_id"
    off_lavorazioni ||--o{ off_lav_categorie : "lavorazione_id"
    off_lavorazioni ||--o{ off_odl_lavorazioni : "lavorazione_id"
    off_lavorazioni ||--o{ off_odl_scostamenti : "lavorazione_id"
    off_lavorazioni ||--o{ off_rda_righe : "lavorazione_id"
    off_motivi ||--o{ off_odl_scostamenti : "motivo_id"
    off_odl ||--o{ off_interventi : "odl_id"
    off_odl ||--o{ off_odl_eventi : "odl_id"
    off_odl ||--o{ off_odl_lavorazioni : "odl_id"
    off_odl ||--o{ off_odl_ritiro : "odl_id"
    off_odl ||--o{ off_odl_scostamenti : "odl_id"
    off_odl ||--o{ off_passaggi : "odl_id"
    off_odl ||--o{ off_solleciti_invii : "odl_id"
    off_odl ||--o{ str_anomalie : "odl_id"
    off_officine ||--o{ off_mezzi : "garanzia_officina_id"
    off_officine ||--o{ off_odl : "officina_id"
    off_passaggi ||--o{ off_pass_dotazioni : "passaggio_id"
    off_solleciti ||--o{ off_sollecito_ruoli : "sollecito_id"
    ol_movimenti ||--o{ an_teste : "ol_movimento_id"
    ol_movimenti ||--o{ ol_attribuzioni : "movimento_id"
    ol_prima_nota ||--o{ ol_pn_righe : "pn_id"
    org_esterni ||--o{ nomine : "esterno_id"
    org_esterni ||--o{ org_nodi_persone : "esterno_id"
    org_nodi ||--o{ org_nodi_persone : "nodo_id"
    org_nodi ||--o{ pec_messaggi : "ufficio_nodo_id"
    org_schemi ||--o{ org_nodi : "schema_id"
    pagamenti ||--o{ clienti_amm : "pagamento_id"
    pagamenti ||--o{ cv_pagamenti : "azienda_id"
    pagamenti ||--o{ cv_pagamenti : "pagamento_id"
    pagamenti ||--o{ fornitori_amm : "pagamento_id"
    pdc ||--o{ an_conti_vds : "pdc_id"
    pdc ||--o{ banche : "pdc_id"
    pdc ||--o{ clienti_amm : "pdc_id"
    pdc ||--o{ cv_conti : "azienda_id"
    pdc ||--o{ cv_conti : "pdc_id"
    pdc ||--o{ fornitori_amm : "pdc_id"
    pdc ||--o{ md_righe : "pdc_id"
    pdc ||--o{ ns_categorie : "pdc_id"
    pdc ||--o{ ol_movimenti : "pdc_id"
    pec_caselle ||--o{ pec_messaggi : "casella_id"
    pec_messaggi ||--o{ flu_invii : "pec_id"
    pec_messaggi ||--o{ pec_collegamenti : "pec_id"
    pec_messaggi ||--o{ pec_destinatari : "pec_id"
    pec_messaggi ||--o{ pec_eventi : "pec_id"
    pec_messaggi ||--o{ pec_richieste : "pec_id"
    pec_messaggi ||--o{ pec_richieste : "risposta_id"
    pers_ferie ||--o{ pers_ferie_eventi : "ferie_id"
    pers_ferie ||--o{ pers_ferie_giorni : "ferie_id"
    piano_conti ||--o{ cantieri_facility : "conto_ricavo_id"
    prj_corse ||--o{ prj_corse_righe : "corsa_id"
    prj_sync_log ||--o{ prj_sync_det : "run_id"
    rda ||--o{ md_teste : "rda_id"
    rda ||--o{ rda_modifiche : "rda_id"
    rda_eventi ||--o{ rda_modifiche : "evento_id"
    ris_categorie ||--o{ ris_riserve : "categoria"
    ris_riserve ||--o{ ris_iscrizioni : "riserva_id"
    servizi ||--o{ cantieri_facility : "servizio_id"
    soa_attestazioni ||--o{ soa_att_categorie : "attestazione_id"
    soa_categorie ||--o{ cel_righe : "soa"
    soa_categorie ||--o{ contratto_qualifiche : "soa"
    soa_categorie ||--o{ soa_att_categorie : "soa"
    soa_classifiche ||--o{ cel_righe : "classifica"
    soa_classifiche ||--o{ contratto_qualifiche : "classifica"
    soa_classifiche ||--o{ soa_att_categorie : "classifica"
    sol_controlli ||--o{ azioni_correttive : "controllo_id"
    sol_tipi ||--o{ sol_accessori : "tipo_id"
    sto_cont_giornate ||--o{ sto_cont_giornate_voci : "giornata_id"
    sto_cont_giornate ||--o{ sto_cont_risorse : "giornata_id"
    sto_cont_importazioni ||--o{ sto_cont_rapportini : "importazione_id"
    sto_cont_odl ||--o{ sto_cont_rapportini : "odl_id"
    sto_cont_odl ||--o{ sto_cont_righe : "odl_id"
    sto_cont_rapportini ||--o{ sto_cont_giornate : "rapportino_id"
    sto_cont_rapportini ||--o{ sto_cont_righe : "rapportino_id"
    str_accordi_quadro ||--o{ arc_cartelle : "aq_id"
    str_accordi_quadro ||--o{ arc_estratti : "aq_id"
    str_accordi_quadro ||--o{ cantieri_strade : "aq_id"
    str_accordi_quadro ||--o{ contratto_qualifiche : "aq_id"
    str_accordi_quadro ||--o{ documenti_personale : "aq_id"
    str_accordi_quadro ||--o{ flu_eventi : "aq_id"
    str_accordi_quadro ||--o{ flu_invii : "aq_id"
    str_accordi_quadro ||--o{ md_teste : "aq_id"
    str_accordi_quadro ||--o{ ris_riserve : "aq_id"
    str_accordi_quadro ||--o{ str_appalto : "aq_id"
    str_accordi_quadro ||--o{ str_cont_giorni : "aq_id"
    str_alloggi ||--o{ al_assegnazioni : "alloggio_id"
    str_alloggi ||--o{ md_teste : "alloggio_id"
    str_anomalie ||--o{ vs_righe : "anomalia_id"
    str_attuativi ||--o{ arc_cartelle : "att_id"
    str_attuativi ||--o{ arc_estratti : "att_id"
    str_attuativi ||--o{ cantieri_strade : "att_id"
    str_attuativi ||--o{ contratto_qualifiche : "att_id"
    str_attuativi ||--o{ documenti_personale : "att_id"
    str_attuativi ||--o{ flu_eventi : "att_id"
    str_attuativi ||--o{ flu_invii : "att_id"
    str_attuativi ||--o{ md_teste : "att_id"
    str_attuativi ||--o{ ris_riserve : "att_id"
    str_attuativi ||--o{ str_appalto : "att_id"
    str_attuativi ||--o{ str_cont_giorni : "att_id"
    str_autostrade ||--o{ str_autostrade_cippi : "autostrada_id"
    str_autostrade ||--o{ str_prest_strade : "autostrada_id"
    str_autostrade ||--o{ str_prog_squadre : "autostrada_id"
    str_autostrade ||--o{ str_strade_committenti : "strada_id"
    str_ccnl ||--o{ cd_ccnl : "ccnl_id"
    str_ccnl ||--o{ cd_infrazioni : "ccnl_id"
    str_ccnl ||--o{ cd_pratiche : "ccnl_id"
    str_ccnl ||--o{ str_hr_lettere : "ccnl_id"
    str_ccnl_livelli ||--o{ documenti_personale : "ccnl_livello_id"
    str_ccnl_livelli ||--o{ str_hr_lettere : "ccnl_livello_id"
    str_centri ||--o{ cantieri_strade : "centro_id"
    str_eventi ||--o{ azioni_correttive : "evento_id"
    str_eventi ||--o{ fi_refresh : "evento_id"
    str_eventi ||--o{ md_righe_eventi : "evento_id"
    str_eventi ||--o{ md_teste : "evento_id"
    str_eventi ||--o{ str_evento_avvisi : "evento_id"
    str_eventi ||--o{ str_evento_mezzi : "evento_id"
    str_eventi ||--o{ str_evento_part : "evento_id"
    str_evento_mezzi ||--o{ md_righe_eventi : "mzpart_id"
    str_evento_part ||--o{ md_righe_eventi : "part_id"
    str_hr_candidati ||--o{ str_hr_lettere : "candidato_id"
    str_hr_modelli ||--o{ str_hr_lettere : "modello_id"
    str_hr_richieste ||--o{ str_hr_candidati : "richiesta_id"
    str_hr_richieste ||--o{ str_hr_lettere : "richiesta_id"
    str_magazzini ||--o{ mag_arrivi : "magazzino_id"
    str_magazzini ||--o{ off_officine : "azienda_id"
    str_magazzini ||--o{ off_officine : "magazzino_id"
    str_magazzini ||--o{ sol_accessori : "magazzino_id"
    str_magazzini ||--o{ str_magazzino_aree : "magazzino_id"
    str_magazzini ||--o{ str_magazzino_utenti : "magazzino_id"
    str_odl ||--o{ cantieri_strade : "odl_id"
    str_odl ||--o{ md_teste : "odl_id"
    str_odl ||--o{ sto_cont_odl : "odl_id"
    str_prest_righe ||--o{ ore_registro : "prest_riga_id"
    str_prest_righe ||--o{ str_prest_prj : "prest_riga_id"
    str_prestazioni ||--o{ md_teste : "prestazione_id"
    str_prestazioni ||--o{ off_int_lavorazioni : "prestazione_id"
    str_prestazioni ||--o{ off_interventi : "prestazione_id"
    str_prestazioni ||--o{ str_prest_lavorazioni : "prestazione_id"
    str_prestazioni ||--o{ str_prest_spostamenti : "a_id"
    str_prestazioni ||--o{ str_prest_spostamenti : "da_id"
    str_prestazioni ||--o{ str_prest_strade : "prestazione_id"
    str_prestazioni ||--o{ str_sic_schede : "prestazione_id"
    str_prog_squadre ||--o{ md_teste : "squadra_id"
    str_prog_squadre ||--o{ rec_presenze : "squadra_id"
    str_prog_squadre ||--o{ str_prog_age : "squadra_id"
    str_prog_squadre ||--o{ str_prog_log : "squadra_id"
    str_prog_squadre ||--o{ str_prog_materiali : "squadra_id"
    str_prog_squadre ||--o{ str_prog_membri : "squadra_id"
    str_prog_squadre ||--o{ str_prog_note : "squadra_id"
    str_prog_squadre ||--o{ str_prog_obiettivi : "squadra_id"
    str_prog_squadre ||--o{ str_prog_risorse : "squadra_id"
    str_prog_squadre ||--o{ str_prog_segn : "squadra_id"
    str_prog_squadre ||--o{ str_prog_segn_var : "squadra_id"
    str_prog_squadre ||--o{ str_prog_versioni : "squadra_id"
    str_prog_squadre ||--o{ vs_visite : "squadra_id"
    str_segn_doc ||--o{ str_segn_righe : "doc_id"
    str_segn_righe ||--o{ str_prog_segn : "riga_id"
    str_segn_righe ||--o{ str_segn_distinta : "riga_id"
    str_segn_righe ||--o{ str_segn_voci : "riga_id"
    str_sic_schede ||--o{ str_sic_risposte : "scheda_id"
    str_squadre_tipo ||--o{ str_squadre_tipo_membri : "squadra_id"
    str_squadre_tipo ||--o{ str_squadre_tipo_risorse : "squadra_id"
    str_squadre_tipo_membri ||--o{ str_squadre_tipo_sostituti : "membro_id"
    str_tabelle ||--o{ cittadinanze_lingue : "cittadinanza_id"
    str_timbrature ||--o{ app_posizioni : "timbratura_id"
    str_timbrature ||--o{ str_sic_schede : "timbratura_id"
    str_tipi_lavorazione ||--o{ cantieri_strade : "tipo_lavorazione_id"
    str_tipi_lavorazione ||--o{ sto_cont_odl : "tipo_lavorazione_id"
    str_tipi_lavorazione ||--o{ str_squadre_tipo : "tipo_lavorazione_id"
    str_tipi_lavorazione ||--o{ str_tipi_lav_age : "tipo_lavorazione_id"
    tipi_fornitore ||--o{ fornitori_tipi : "tipo_id"
    utenti ||--o{ app_dispositivi : "utente_id"
    utenti ||--o{ ass_sessioni : "utente_id"
    utenti ||--o{ col_assegnazioni : "utente_id"
    utenti ||--o{ col_esiti : "utente_id"
    utenti ||--o{ col_segnalazioni : "utente_id"
    utenti ||--o{ man_coinvolti : "utente_id"
    utenti ||--o{ md_approvazioni : "utente_id"
    utenti ||--o{ pec_destinatari : "utente_id"
    utenti ||--o{ pec_richieste : "utente_id"
    utenti ||--o{ rda_modifiche : "utente_id"
    utenti ||--o{ rda_modifiche : "vista_da"
    utenti ||--o{ sessioni_web : "utente_id"
    utenti ||--o{ str_magazzino_utenti : "utente_id"
    utenti ||--o{ utenti_codici_emergenza : "utente_id"
    ver_controlli ||--o{ ver_accettazioni : "controllo_id"
    ver_esecuzioni ||--o{ ver_controlli : "esecuzione_id"
    viste ||--o{ viste_ruoli : "vista_id"
    voci_spesa ||--o{ articoli_amm : "voce_spesa_id"
    voci_spesa ||--o{ dipendenti_amm : "voce_spesa_id"
    voci_spesa ||--o{ md_righe : "voce_spesa_id"
    voci_spesa ||--o{ ns_categorie : "voce_spesa_id"
    voci_spesa ||--o{ pdc : "voce_spesa_id"
    vs_righe ||--o{ azioni_correttive : "vs_riga_id"
    vs_visite ||--o{ vs_persone : "visita_id"
    vs_visite ||--o{ vs_righe : "visita_id"
    vs_voci ||--o{ vs_righe : "voce_id"
```

### `aliquote_iva`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `aliquota` | decimal(5,2) |  | 0.00 |  |
| `natura` | varchar(5) |  | '' |  |
| `indetraibile` | decimal(5,2) |  | 0.00 |  |
| `esigibilita` | char(1) |  | 'I' |  |
| `split` | tinyint(1) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(id, azienda_id)`; `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `allegati_link`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `allegato_id` | int(11) |  | \\N | → `allegati.id` |
| `oggetto` | varchar(20) |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |

Univoci: `(allegato_id, oggetto, ref_id)`

Relazioni: `allegato_id` → `allegati` (vincolo FK, alla cancellazione: cascade)

### `al_assegnazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `alloggio_id` | int(11) |  | \\N | → `str_alloggi.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `dal` | date |  | \\N |  |
| `al` | date | sì | NULL |  |
| `prenotazione_riga_id` | int(11) | sì | NULL | → `md_righe.id` |
| `note` | varchar(255) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `alloggio_id` → `str_alloggi` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `prenotazione_riga_id` → `md_righe` (vincolo FK, alla cancellazione: cascade)

### `anac_aggiudicatari`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cig` | char(10) |  | \\N | **PK** |
| `codice_fiscale` | varchar(16) |  | \\N | **PK** |
| `denominazione` | varchar(255) |  | '' |  |
| `ruolo` | varchar(80) |  | '' |  |

### `anac_categorie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cig` | char(10) |  | \\N | **PK** |
| `categoria` | varchar(16) |  | \\N | **PK** |
| `tipo` | varchar(40) |  | '' | **PK** |

### `anac_cig`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cig` | char(10) |  | \\N | **PK** |
| `cpv` | varchar(12) | sì | NULL |  |
| `cpv_descrizione` | varchar(400) | sì | NULL |  |
| `oggetto` | varchar(1000) | sì | NULL |  |
| `importo` | decimal(15,2) | sì | NULL |  |
| `cig_aq` | varchar(12) | sì | NULL |  |
| `stazione` | varchar(255) | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |

### `anac_file`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(255) |  | \\N |  |
| `tipo` | varchar(16) |  | \\N |  |
| `righe_lette` | int(11) |  | 0 |  |
| `righe_nostre` | int(11) |  | 0 |  |
| `cig_trovati` | int(11) |  | 0 |  |
| `caricato` | datetime |  | \\N |  |
| `caricato_da` | varchar(60) |  | '' |  |

### `an_cdc`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `tipo_id` | int(11) |  | \\N | → `an_cdc_tipi.id` |
| `ref_id` | int(11) | sì | NULL |  |
| `codice` | varchar(40) | sì | NULL |  |
| `nome` | varchar(200) | sì | NULL |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `note` | varchar(500) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, divisione_id, codice)`; `(tipo_id, ref_id)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `tipo_id` → `an_cdc_tipi` (vincolo FK, alla cancellazione: restrict)

### `an_cdc_tipi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `codice` | varchar(10) |  | \\N |  |
| `nome` | varchar(100) |  | \\N |  |
| `gestione` | enum('diretto','ribalto','generale') |  | 'diretto' |  |
| `driver` | enum('','km','ore','manuale') |  | '' |  |
| `fonte` | enum('','cantiere','mezzo','attrezzatura','dipendente','cisterna','alloggio') |  | '' |  |
| `note` | varchar(500) |  | '' |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, divisione_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `an_conti_vds`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |
| `pdc_id` | int(11) |  | \\N | **PK** → `pdc.id` |
| `vds_id` | int(11) |  | \\N | → `an_vds.id` |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict); `pdc_id` → `pdc` (vincolo FK, alla cancellazione: restrict); `vds_id` → `an_vds` (vincolo FK, alla cancellazione: restrict)

### `an_mesi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |
| `anno` | smallint(6) |  | \\N | **PK** |
| `mese` | tinyint(4) |  | \\N | **PK** |
| `chiuso_il` | datetime |  | \\N |  |
| `chiuso_da` | varchar(60) |  | '' |  |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `an_prj_cdc`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `codice` | varchar(12) |  | \\N |  |
| `descrizione` | varchar(120) |  | '' |  |
| `cdc_id` | int(11) | sì | NULL | → `an_cdc.id` |
| `stato` | enum('sicura','proposta','confermata','nessuna','esclusa') |  | \\N |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, divisione_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cdc_id` → `an_cdc` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict)

### `an_prj_mov`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) | sì | NULL | → `divisioni.id` |
| `prj_id` | bigint(20) |  | \\N |  |
| `prj_testa` | bigint(20) | sì | NULL |  |
| `causale` | varchar(3) |  | '' |  |
| `data_reg` | date |  | \\N |  |
| `comp_ini` | date |  | \\N |  |
| `comp_fin` | date |  | \\N |  |
| `codvds` | varchar(11) |  | '' |  |
| `codcdc` | varchar(12) |  | '' |  |
| `natura` | enum('costo','ricavo') | sì | NULL |  |
| `importo` | decimal(14,2) |  | \\N |  |
| `quantita` | decimal(14,3) | sì | NULL |  |
| `esito` | enum('importata','da_confermare','fuori') |  | \\N |  |
| `motivo` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |

Univoci: `(azienda_id, prj_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict)

### `an_prj_vds`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `codice` | varchar(11) |  | \\N |  |
| `descrizione` | varchar(120) |  | '' |  |
| `vds_id` | int(11) | sì | NULL | → `an_vds.id` |
| `stato` | enum('sicura','proposta','confermata','nessuna','esclusa') |  | \\N |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, divisione_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict); `vds_id` → `an_vds` (vincolo FK, alla cancellazione: restrict)

### `an_quote`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cdc_id` | int(11) |  | \\N | **PK** → `an_cdc.id` |
| `dest_cdc_id` | int(11) |  | \\N | **PK** → `an_cdc.id` |
| `percentuale` | decimal(7,3) |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `cdc_id` → `an_cdc` (vincolo FK, alla cancellazione: cascade); `dest_cdc_id` → `an_cdc` (vincolo FK, alla cancellazione: cascade)

### `an_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `an_teste.id` |
| `md_riga_id` | int(11) | sì | NULL | → `md_righe.id` |
| `data_reg` | date |  | \\N |  |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `livello` | enum('impegno','provvisorio','definitivo') |  | \\N |  |
| `natura` | enum('costo','ricavo') |  | \\N |  |
| `vds_id` | int(11) | sì | NULL | → `an_vds.id` |
| `cdc_id` | int(11) | sì | NULL | → `an_cdc.id` |
| `quantita` | decimal(14,3) | sì | NULL |  |
| `um` | varchar(12) |  | '' |  |
| `importo` | decimal(14,2) |  | \\N |  |
| `giorni` | smallint(6) | sì | NULL |  |
| `rett_anno` | smallint(6) | sì | NULL |  |
| `rett_mese` | tinyint(4) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `cdc_origine_id` | int(11) | sì | NULL | → `an_cdc.id` |
| `prj_mov_id` | int(11) | sì | NULL | → `an_prj_mov.id` |

Relazioni: `cdc_id` → `an_cdc` (vincolo FK, alla cancellazione: restrict); `cdc_origine_id` → `an_cdc` (vincolo FK, alla cancellazione: restrict); `md_riga_id` → `md_righe` (vincolo FK, alla cancellazione: set null); `prj_mov_id` → `an_prj_mov` (vincolo FK, alla cancellazione: restrict); `testa_id` → `an_teste` (vincolo FK, alla cancellazione: cascade); `vds_id` → `an_vds` (vincolo FK, alla cancellazione: restrict)

### `an_teste`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `tipo` | enum('documento','manuale','ribalto','import','odoo','project') |  | 'documento' |  |
| `md_testa_id` | int(11) | sì | NULL | → `md_teste.id` |
| `data_reg` | date |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `anno` | smallint(6) | sì | NULL |  |
| `mese` | tinyint(4) | sì | NULL |  |
| `cdc_tipo_id` | int(11) | sì | NULL | → `an_cdc_tipi.id` |
| `ol_movimento_id` | int(11) | sì | NULL | → `ol_movimenti.id` |

Univoci: `(md_testa_id)`; `(ol_movimento_id, divisione_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cdc_tipo_id` → `an_cdc_tipi` (vincolo FK, alla cancellazione: set null); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `md_testa_id` → `md_teste` (vincolo FK, alla cancellazione: set null); `ol_movimento_id` → `ol_movimenti` (vincolo FK, alla cancellazione: restrict)

### `an_vds`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `padre_id` | int(11) | sì | NULL | → `an_vds.id` |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(200) |  | \\N |  |
| `natura` | enum('costo','ricavo') |  | \\N |  |
| `note` | varchar(500) |  | '' |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, divisione_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `padre_id` → `an_vds` (vincolo FK, alla cancellazione: restrict)

### `an_vds_tipi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `vds_id` | int(11) |  | \\N | **PK** → `an_vds.id` |
| `tipo_id` | int(11) |  | \\N | **PK** → `an_cdc_tipi.id` |

Relazioni: `tipo_id` → `an_cdc_tipi` (vincolo FK, alla cancellazione: cascade); `vds_id` → `an_vds` (vincolo FK, alla cancellazione: cascade)

### `app_dispositivi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `token_hash` | char(64) |  | \\N |  |
| `nome` | varchar(120) |  | '' |  |
| `piattaforma` | varchar(20) |  | '' |  |
| `versione` | varchar(20) |  | '' |  |
| `lingua` | varchar(8) | sì | NULL | → `lingue.codice` |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_ip` | varchar(45) |  | '' |  |
| `ultimo_accesso` | datetime | sì | NULL |  |
| `revocato` | datetime | sì | NULL |  |
| `revocato_da` | varchar(60) |  | '' |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(token_hash)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `lingua` → `lingue` (vincolo FK, alla cancellazione: set null); `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

### `app_invii`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `uuid` | char(36) |  | \\N | **PK** |
| `tipo` | varchar(20) |  | \\N |  |
| `ref_id` | int(11) | sì | NULL |  |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `ricevuto` | datetime |  | \\N |  |

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade)

### `app_letture`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `allegato_id` | int(11) |  | \\N | **PK** → `allegati.id` |
| `dipendente_id` | int(11) |  | \\N | **PK** → `dipendenti.id` |
| `letto` | datetime |  | \\N |  |
| `dispositivo_id` | int(11) | sì | NULL | → `app_dispositivi.id` |

Relazioni: `allegato_id` → `allegati` (vincolo FK, alla cancellazione: cascade); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `dispositivo_id` → `app_dispositivi` (vincolo FK, alla cancellazione: set null)

### `app_posizioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `dispositivo_id` | int(11) | sì | NULL | → `app_dispositivi.id` |
| `timbratura_id` | int(11) | sì | NULL | → `str_timbrature.id` |
| `uuid` | char(36) |  | \\N |  |
| `quando` | datetime |  | \\N |  |
| `lat` | decimal(9,6) |  | \\N |  |
| `lon` | decimal(9,6) |  | \\N |  |
| `precisione` | int(11) | sì | NULL |  |
| `ricevuta` | datetime |  | \\N |  |

Univoci: `(uuid)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `dispositivo_id` → `app_dispositivi` (vincolo FK, alla cancellazione: set null); `timbratura_id` → `str_timbrature` (vincolo FK, alla cancellazione: set null)

### `arc_cartelle`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `padre_id` | int(11) | sì | NULL | → `arc_cartelle.id` |
| `padre_k` | int(11) | sì | NULL |  |
| `nome` | varchar(255) |  | \\N |  |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `manuale` | tinyint(1) |  | 0 |  |

Univoci: `(padre_k, nome)`

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: set null); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: set null); `padre_id` → `arc_cartelle` (vincolo FK, alla cancellazione: restrict)

### `arc_estratti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `chiave` | varchar(150) |  | \\N |  |
| `file_id` | int(11) |  | \\N | → `arc_file.id` |
| `posizione_id` | int(11) | sì | NULL | → `arc_posizioni.id` |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `tipo` | varchar(16) |  | \\N |  |
| `valore` | varchar(300) |  | '' |  |
| `dati` | varchar(2000) |  | '{}' |  |
| `frase` | varchar(600) |  | '' |  |
| `origine` | varchar(6) |  | 'regole' |  |
| `stato` | varchar(10) |  | 'proposta' |  |
| `creato` | datetime |  | \\N |  |
| `deciso` | datetime | sì | NULL |  |
| `deciso_da` | varchar(60) |  | '' |  |

Univoci: `(chiave)`

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: cascade); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: cascade); `file_id` → `arc_file` (vincolo FK, alla cancellazione: cascade); `posizione_id` → `arc_posizioni` (vincolo FK, alla cancellazione: set null)

### `arc_file`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `impronta` | binary(32) |  | \\N |  |
| `dimensione` | bigint(20) |  | \\N |  |
| `voci_zip` | int(11) | sì | NULL |  |

Univoci: `(impronta)`

### `arc_giri`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `inizio` | datetime |  | \\N |  |
| `fine` | datetime | sì | NULL |  |
| `agente` | varchar(80) |  | '' |  |
| `versione` | varchar(20) |  | '' |  |
| `origine` | varchar(20) |  | '' |  |
| `tutto` | tinyint(1) |  | 0 |  |
| `ricevuti` | int(11) |  | 0 |  |
| `eliminati` | int(11) |  | 0 |  |
| `file` | int(11) |  | 0 |  |
| `da_leggere` | int(11) |  | 0 |  |
| `byte_letti` | bigint(20) |  | 0 |  |
| `esito` | varchar(20) |  | 'in corso' |  |
| `messaggio` | text | sì | NULL |  |

### `arc_posizioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cartella_id` | int(11) |  | \\N | → `arc_cartelle.id` |
| `nome` | varchar(255) |  | \\N |  |
| `file_id` | int(11) |  | \\N | → `arc_file.id` |
| `modificato` | datetime |  | \\N |  |
| `giro` | int(11) |  | 0 |  |

Univoci: `(cartella_id, nome)`

Relazioni: `cartella_id` → `arc_cartelle` (vincolo FK, alla cancellazione: cascade); `file_id` → `arc_file` (vincolo FK, alla cancellazione: restrict)

### `arc_sezioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `lettera` | char(1) |  | \\N | **PK** |
| `nome` | varchar(60) |  | \\N |  |
| `attesa_aq` | tinyint(1) |  | 0 |  |
| `attesa_att` | tinyint(1) |  | 0 |  |

### `arc_testi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `file_id` | int(11) |  | \\N | **PK** → `arc_file.id` |
| `stato` | varchar(14) |  | \\N |  |
| `metodo` | varchar(8) |  | '' |  |
| `pagine` | smallint(6) | sì | NULL |  |
| `caratteri` | int(11) |  | 0 |  |
| `testo` | mediumblob | sì | NULL |  |
| `letto` | datetime |  | \\N |  |
| `errore` | varchar(300) |  | '' |  |

Relazioni: `file_id` → `arc_file` (vincolo FK, alla cancellazione: cascade)

### `arc_zip`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `file_id` | int(11) |  | \\N | → `arc_file.id` |
| `percorso` | varchar(700) |  | \\N |  |
| `dimensione` | bigint(20) |  | 0 |  |

Relazioni: `file_id` → `arc_file` (vincolo FK, alla cancellazione: cascade)

### `articoli_amm`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `classe_id` | int(11) | sì | NULL | → `articoli_classi.id` |
| `sottoclasse_id` | int(11) | sì | NULL | → `articoli_classi.id` |
| `tipologia_id` | int(11) | sì | NULL | → `articoli_classi.id` |
| `voce_spesa_id` | int(11) | sì | NULL | → `voci_spesa.id` |
| `marca` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `classe_id` → `articoli_classi` (vincolo FK, alla cancellazione: set null); `sottoclasse_id` → `articoli_classi` (vincolo FK, alla cancellazione: set null); `tipologia_id` → `articoli_classi` (vincolo FK, alla cancellazione: set null); `voce_spesa_id` → `voci_spesa` (vincolo FK, alla cancellazione: set null)

### `articoli_barriera`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `elemento` | varchar(40) |  | '' |  |
| `sezione` | varchar(30) |  | '' |  |
| `spessore_mm` | decimal(6,2) | sì | NULL |  |
| `lunghezza_mm` | int(11) | sì | NULL |  |
| `interasse_mm` | int(11) | sì | NULL |  |
| `acciaio` | varchar(20) |  | '' |  |
| `peso_kg` | decimal(9,3) | sì | NULL |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade)

### `articoli_classi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(12) |  | \\N |  |
| `tipo` | enum('classe','sottoclasse','tipologia') |  | \\N |  |
| `descrizione` | varchar(120) |  | \\N |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `articoli_codici`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `codice` | varchar(80) |  | \\N |  |
| `formato` | varchar(20) |  | '' |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: set null)

### `articoli_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |
| `an_vds_id` | int(11) | sì | NULL | → `an_vds.id` |

Relazioni: `an_vds_id` → `an_vds` (vincolo FK, alla cancellazione: set null); `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `articoli_tipi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(12) |  | \\N |  |
| `nome` | varchar(80) |  | \\N |  |
| `categoria` | enum('materiale','attrezzatura','servizio','altro') |  | 'materiale' |  |
| `movimenta` | tinyint(1) |  | 1 |  |
| `ordine` | smallint(6) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `articoli_ultimo_acquisto`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `prezzo` | decimal(12,4) |  | \\N |  |
| `data` | date | sì | NULL |  |
| `origine` | varchar(20) |  | 'project' |  |
| `aggiornato` | datetime |  | current_timestamp() |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict)

### `art_indizi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `stato` | enum('ricerca','da_abbinare','da_validare','validato','scartato') |  | \\N |  |
| `fonte` | enum('ricerca','app','inventario','prestazione','ddt','articolo') |  | \\N |  |
| `testo` | varchar(300) |  | '' |  |
| `letto` | varchar(500) |  | '' |  |
| `codice` | varchar(80) |  | '' |  |
| `codice_formato` | varchar(20) |  | '' |  |
| `codice_imparato` | tinyint(1) |  | 0 |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `imparato` | varchar(200) |  | '' |  |
| `chiamata_id` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `rif` | varchar(80) |  | '' |  |
| `uuid` | char(36) | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `deciso_il` | datetime | sì | NULL |  |
| `deciso_da` | varchar(60) |  | '' |  |

Univoci: `(uuid)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: set null)

### `art_simili_esclusi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `a_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `b_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `a_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `b_id` → `articoli` (vincolo FK, alla cancellazione: cascade)

### `art_sinonimi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `testo` | varchar(200) |  | \\N |  |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `volte` | int(11) |  | 1 |  |
| `ultimo` | datetime |  | current_timestamp() |  |
| `ultimo_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, testo, articolo_id)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `art_sostituzioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `vecchio_id` | int(11) |  | \\N | → `articoli.id` |
| `nuovo_id` | int(11) |  | \\N | → `articoli.id` |
| `stato` | varchar(10) |  | 'attiva' |  |
| `attiva_k` | tinyint(4) | sì | NULL |  |
| `motivo` | varchar(255) |  | '' |  |
| `attivo_prima` | tinyint(4) |  | 1 |  |
| `giacenze` | text | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `annullato_il` | datetime | sì | NULL |  |
| `annullato_da` | varchar(60) |  | '' |  |

Univoci: `(vecchio_id, attiva_k)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `nuovo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `vecchio_id` → `articoli` (vincolo FK, alla cancellazione: restrict)

### `art_sostituzioni_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `sost_id` | int(11) |  | \\N | → `art_sostituzioni.id` |
| `tabella` | varchar(64) |  | \\N |  |
| `colonna` | varchar(64) |  | \\N |  |
| `chiave` | varchar(500) |  | \\N |  |
| `azione` | varchar(10) |  | \\N |  |
| `dettaglio` | varchar(255) |  | '' |  |

Relazioni: `sost_id` → `art_sostituzioni` (vincolo FK, alla cancellazione: restrict)

### `art_web`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `esito` | varchar(12) |  | \\N |  |
| `marca` | varchar(80) |  | '' |  |
| `codice` | varchar(80) |  | '' |  |
| `descrizione_trovata` | varchar(255) |  | '' |  |
| `pagina_url` | varchar(500) |  | '' |  |
| `foto_url` | varchar(500) |  | '' |  |
| `controlli` | varchar(255) |  | '' |  |
| `motivo` | varchar(500) |  | '' |  |
| `chiamata_id` | int(11) | sì | NULL |  |
| `costo` | decimal(10,4) | sì | NULL |  |
| `indizio_id` | int(11) | sì | NULL | → `art_indizi.id` |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `indizio_id` → `art_indizi` (vincolo FK, alla cancellazione: restrict)

### `art_web_classe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `classe` | varchar(14) |  | \\N |  |
| `fonte` | varchar(10) |  | \\N |  |
| `motivo` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade)

### `art_web_proposte`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `web_id` | int(11) |  | \\N | → `art_web.id` |
| `tipo` | varchar(18) |  | \\N |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `codice` | varchar(80) |  | '' |  |
| `url` | varchar(500) |  | '' |  |
| `revisione` | varchar(40) |  | '' |  |
| `allegato_id` | int(11) | sì | NULL | → `allegati.id` |
| `stato` | varchar(10) |  | 'proposta' |  |
| `deciso_il` | datetime | sì | NULL |  |
| `deciso_da` | varchar(60) |  | '' |  |

Relazioni: `allegato_id` → `allegati` (vincolo FK, alla cancellazione: set null); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `web_id` → `art_web` (vincolo FK, alla cancellazione: restrict)

### `ass_comandi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `sessione_id` | int(11) |  | \\N | → `ass_sessioni.id` |
| `tipo` | varchar(12) |  | \\N |  |
| `dati` | varchar(2000) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `eseguito` | datetime | sì | NULL |  |
| `esito` | mediumtext | sì | NULL |  |

Relazioni: `sessione_id` → `ass_sessioni` (vincolo FK, alla cancellazione: cascade)

### `ass_sessioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti` (logica) |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `nome` | varchar(120) |  | '' |  |
| `motivo` | varchar(500) |  | '' |  |
| `stato` | varchar(8) |  | 'attiva' |  |
| `creato` | datetime |  | \\N |  |
| `ultimo_frame` | datetime | sì | NULL |  |
| `schermata` | varchar(60) |  | '' |  |
| `info` | mediumtext | sì | NULL |  |
| `operatore` | varchar(60) |  | '' |  |
| `chiusa` | datetime | sì | NULL |  |
| `chiusa_da` | varchar(60) |  | '' |  |

Relazioni: `utente_id` → `utenti` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `dipendenti` (relazione logica (gestita dal programma))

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
| `modello_id` | int(11) | sì | NULL | → `mezzi_modelli.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `modello_id` → `mezzi_modelli` (vincolo FK, alla cancellazione: set null)

### `attrezzature_amm`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `attrezzatura_id` | int(11) |  | \\N | **PK** → `attrezzature.id` |
| `categoria_id` | int(11) | sì | NULL | → `mezzi_classi.id` |
| `possesso_id` | int(11) | sì | NULL | → `mezzi_classi.id` |
| `centro_costo_id` | int(11) | sì | NULL | → `centri_costo.id` |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: cascade); `categoria_id` → `mezzi_classi` (vincolo FK, alla cancellazione: set null); `centro_costo_id` → `centri_costo` (vincolo FK, alla cancellazione: set null); `possesso_id` → `mezzi_classi` (vincolo FK, alla cancellazione: set null)

### `attrezzature_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `attrezzatura_id` | int(11) |  | \\N | **PK** → `attrezzature.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: cascade); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `azioni_correttive`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `origine` | varchar(15) |  | 'formazione' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `attrezzatura_id` | int(11) | sì | NULL | → `attrezzature.id` |
| `controllo_id` | int(11) | sì | NULL | → `sol_controlli.id` |
| `vs_riga_id` | int(11) | sì | NULL | → `vs_righe.id` |
| `test_id` | int(11) | sì | NULL | → `fi_test.id` |
| `tipo` | varchar(14) |  | '' |  |
| `argomenti` | varchar(200) |  | '' |  |
| `descrizione` | text | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `stato` | varchar(10) |  | 'aperta' |  |
| `evento_id` | int(11) | sì | NULL | → `str_eventi.id` |
| `esito` | text | sì | NULL |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `chiuso` | datetime | sì | NULL |  |
| `chiuso_da` | varchar(60) |  | '' |  |
| `nc_id` | int(11) | sì | NULL | → `nc_fornitori.id` |
| `md_id` | int(11) | sì | NULL | → `md_teste.id` |

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: cascade); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `controllo_id` → `sol_controlli` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: set null); `md_id` → `md_teste` (vincolo FK, alla cancellazione: set null); `nc_id` → `nc_fornitori` (vincolo FK, alla cancellazione: cascade); `test_id` → `fi_test` (vincolo FK, alla cancellazione: set null); `vs_riga_id` → `vs_righe` (vincolo FK, alla cancellazione: cascade)

### `banche`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `iban` | varchar(34) |  | '' |  |
| `bic` | varchar(11) |  | '' |  |
| `pdc_id` | int(11) | sì | NULL | → `pdc.id` |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`; `(id, azienda_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `pdc_id` → `pdc` (vincolo FK, alla cancellazione: set null)

### `cantieri_facility`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cantiere_id` | int(11) |  | \\N | **PK** → `cantieri.id` |
| `id_riga` | int(11) |  | \\N |  |
| `tipologia` | enum('ordinario','extra','periodico','generale') |  | 'ordinario' |  |
| `servizio_id` | int(11) | sì | NULL | → `servizi.id` |
| `gestione_festivi` | varchar(40) |  | 'Previsto' |  |
| `ore` | text |  | \\N |  |
| `canone_mensile` | decimal(12,2) | sì | NULL |  |
| `frequenza_id` | int(11) | sì | NULL | → `frequenze_fatturazione.id` |
| `fatturazione` | enum('anticipata','posticipata') |  | 'posticipata' |  |
| `conto_ricavo_id` | int(11) | sì | NULL | → `piano_conti.id` |
| `cdc_project` | varchar(255) | sì | NULL |  |

Univoci: `(id_riga)`

Relazioni: `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade); `conto_ricavo_id` → `piano_conti` (vincolo FK, alla cancellazione: set null); `frequenza_id` → `frequenze_fatturazione` (vincolo FK, alla cancellazione: set null); `servizio_id` → `servizi` (vincolo FK, alla cancellazione: set null)

### `cantieri_strade`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cantiere_id` | int(11) |  | \\N | **PK** → `cantieri.id` |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `odl_id` | int(11) | sì | NULL | → `str_odl.id` |
| `importo_stimato` | decimal(14,2) | sì | NULL |  |
| `tipo_lavorazione_id` | int(11) | sì | NULL | → `str_tipi_lavorazione.id` |
| `centro_id` | int(11) | sì | NULL | → `str_centri.id` |

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: restrict); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade); `centro_id` → `str_centri` (vincolo FK, alla cancellazione: set null); `odl_id` → `str_odl` (vincolo FK, alla cancellazione: restrict); `tipo_lavorazione_id` → `str_tipi_lavorazione` (vincolo FK, alla cancellazione: set null)

### `cd_ccnl`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `ccnl_id` | int(11) |  | \\N | **PK** → `str_ccnl.id` |
| `giorni_giust` | tinyint(4) |  | 5 |  |
| `giorni_provv` | smallint(6) | sì | NULL |  |
| `decorrenza` | varchar(10) |  | 'scadenza' |  |
| `multa_ore_max` | decimal(4,1) | sì | NULL |  |
| `sosp_giorni_max` | tinyint(4) | sì | NULL |  |
| `articoli` | varchar(255) |  | '' |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `ccnl_id` → `str_ccnl` (vincolo FK, alla cancellazione: cascade)

### `cd_eventi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `richiesta_id` | int(11) |  | \\N | → `cd_richieste.id` |
| `pratica_id` | int(11) | sì | NULL | → `cd_pratiche.id` |
| `utente` | varchar(60) |  | '' |  |
| `evento` | varchar(40) |  | \\N |  |
| `dettaglio` | varchar(500) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |

Relazioni: `pratica_id` → `cd_pratiche` (vincolo FK, alla cancellazione: cascade); `richiesta_id` → `cd_richieste` (vincolo FK, alla cancellazione: cascade)

### `cd_infrazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `ccnl_id` | int(11) |  | \\N | → `str_ccnl.id` |
| `articolo` | varchar(60) |  | '' |  |
| `testo` | varchar(600) |  | \\N |  |
| `sanzione` | varchar(24) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Relazioni: `ccnl_id` → `str_ccnl` (vincolo FK, alla cancellazione: cascade)

### `cd_lettere`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `pratica_id` | int(11) |  | \\N | → `cd_pratiche.id` |
| `tipo` | varchar(14) |  | \\N |  |
| `stato` | varchar(12) |  | 'bozza' |  |
| `oggetto` | varchar(255) |  | '' |  |
| `testo` | mediumtext | sì | NULL |  |
| `parere` | mediumtext | sì | NULL |  |
| `fonti` | text | sì | NULL |  |
| `data_lettera` | date | sì | NULL |  |
| `approvata_da` | varchar(60) |  | '' |  |
| `approvata_il` | datetime | sì | NULL |  |
| `inviata_il` | datetime | sì | NULL |  |
| `canali` | varchar(60) |  | '' |  |
| `ricevuta_il` | date | sì | NULL |  |
| `ricevuta_modo` | varchar(12) |  | '' |  |
| `token` | char(40) | sì | NULL |  |
| `letta_il` | datetime | sì | NULL |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(token)`

Relazioni: `pratica_id` → `cd_pratiche` (vincolo FK, alla cancellazione: cascade)

### `cd_messaggi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `richiesta_id` | int(11) |  | \\N | → `cd_richieste.id` |
| `utente` | varchar(60) |  | \\N |  |
| `testo` | text |  | \\N |  |
| `creato` | datetime |  | current_timestamp() |  |

Relazioni: `richiesta_id` → `cd_richieste` (vincolo FK, alla cancellazione: cascade)

### `cd_pratiche`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `richiesta_id` | int(11) |  | \\N | → `cd_richieste.id` |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `nominativo` | varchar(120) |  | '' |  |
| `ccnl_id` | int(11) | sì | NULL | → `str_ccnl.id` |
| `fase` | varchar(16) |  | 'richiesta' |  |
| `sosp_cautelativa` | tinyint(1) |  | 0 |  |
| `giust_tipo` | varchar(10) |  | '' |  |
| `giust_data` | date | sì | NULL |  |
| `giust_testo` | text | sì | NULL |  |
| `audizione` | datetime | sì | NULL |  |
| `sanzione` | varchar(24) |  | '' |  |
| `multa_ore` | decimal(4,1) | sì | NULL |  |
| `sosp_giorni` | tinyint(4) | sì | NULL |  |
| `sosp_dal` | date | sì | NULL |  |
| `sosp_al` | date | sì | NULL |  |
| `paghe_mese` | char(7) | sì | NULL |  |
| `paghe_il` | datetime | sì | NULL |  |
| `paghe_da` | varchar(60) |  | '' |  |
| `impugnata_il` | date | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `storico` | tinyint(1) |  | 0 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `ccnl_id` → `str_ccnl` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `richiesta_id` → `cd_richieste` (vincolo FK, alla cancellazione: cascade)

### `cd_richieste`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `richiedente` | varchar(60) |  | '' |  |
| `data_evento` | date | sì | NULL |  |
| `ora_evento` | time | sì | NULL |  |
| `luogo` | varchar(200) |  | '' |  |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `fatto` | text | sì | NULL |  |
| `testimoni` | varchar(400) |  | '' |  |
| `prova_dati` | tinyint(1) |  | 0 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, anno, numero)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null)

### `cel_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `evento_id` | int(11) |  | \\N | → `flu_eventi.id` |
| `soa` | varchar(8) |  | \\N | → `soa_categorie.codice` |
| `classifica` | varchar(8) | sì | NULL | → `soa_classifiche.classifica` |
| `importo` | decimal(14,2) |  | \\N |  |
| `quota` | decimal(5,2) | sì | NULL |  |
| `inizio` | date | sì | NULL |  |
| `fine` | date | sì | NULL |  |
| `nota` | varchar(300) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `classifica` → `soa_classifiche` (vincolo FK, alla cancellazione: restrict); `evento_id` → `flu_eventi` (vincolo FK, alla cancellazione: cascade); `soa` → `soa_categorie` (vincolo FK, alla cancellazione: restrict)

### `centri_costo`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `livello` | tinyint(4) |  | 1 |  |
| `padre_id` | int(11) | sì | NULL | → `centri_costo.id` |
| `gruppo` | varchar(10) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `padre_id` → `centri_costo` (vincolo FK, alla cancellazione: set null)

### `cittadinanze_lingue`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cittadinanza_id` | int(11) |  | \\N | **PK** → `str_tabelle.id` |
| `lingua` | varchar(8) |  | \\N | → `lingue.codice` |

Relazioni: `cittadinanza_id` → `str_tabelle` (vincolo FK, alla cancellazione: cascade); `lingua` → `lingue` (vincolo FK, alla cancellazione: restrict)

### `clienti_amm`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cliente_id` | int(11) |  | \\N | **PK** → `clienti.id` |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice_project` | varchar(12) | sì | NULL |  |
| `nazione` | char(2) |  | 'IT' |  |
| `persona_fisica` | tinyint(1) |  | 0 |  |
| `pa` | tinyint(1) |  | 0 |  |
| `pagamento_id` | int(11) | sì | NULL | → `pagamenti.id` |
| `aliquota_iva_id` | int(11) | sì | NULL | → `aliquote_iva.id` |
| `pdc_id` | int(11) | sì | NULL | → `pdc.id` |
| `banca_appoggio` | varchar(120) |  | '' |  |
| `iban` | varchar(34) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice_project)`

Relazioni: `aliquota_iva_id` → `aliquote_iva` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: cascade); `pagamento_id` → `pagamenti` (vincolo FK, alla cancellazione: set null); `pdc_id` → `pdc` (vincolo FK, alla cancellazione: set null)

### `clienti_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cliente_id` | int(11) |  | \\N | **PK** → `clienti.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |

Relazioni: `cliente_id` → `clienti` (vincolo FK, alla cancellazione: cascade); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `coll_avvisi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `quando` | datetime |  | \\N |  |
| `collegamento` | varchar(20) |  | \\N |  |
| `titolo` | varchar(160) |  | \\N |  |
| `messaggio` | varchar(2000) |  | '' |  |
| `chiave` | varchar(190) |  | \\N |  |
| `email` | tinyint(1) |  | 0 |  |

Univoci: `(chiave)`

### `col_assegnazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `voce_id` | int(11) |  | \\N | **PK** → `col_voci.id` |
| `utente_id` | int(11) |  | \\N | **PK** → `utenti.id` |
| `assegnato_da` | varchar(60) |  | '' |  |
| `creato` | datetime |  | \\N |  |

Relazioni: `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade); `voce_id` → `col_voci` (vincolo FK, alla cancellazione: cascade)

### `col_esiti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `uuid` | char(36) |  | \\N |  |
| `voce_id` | int(11) |  | \\N | → `col_voci.id` |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `utente` | varchar(60) |  | '' |  |
| `ambiente` | varchar(10) |  | 'produzione' |  |
| `esito` | varchar(4) |  | \\N |  |
| `nota` | varchar(1000) |  | '' |  |
| `segnalazione_uuid` | char(36) | sì | NULL |  |
| `creato` | datetime |  | \\N |  |

Univoci: `(uuid)`

Relazioni: `utente_id` → `utenti` (vincolo FK, alla cancellazione: set null); `voce_id` → `col_voci` (vincolo FK, alla cancellazione: cascade)

### `col_segnalazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `uuid` | char(36) |  | \\N |  |
| `ambiente` | varchar(10) |  | 'produzione' |  |
| `origine` | varchar(10) |  | 'gestionale' |  |
| `tipo` | varchar(12) |  | 'errore' |  |
| `testo` | varchar(4000) |  | \\N |  |
| `pagina` | varchar(200) |  | '' |  |
| `titolo_pagina` | varchar(200) |  | '' |  |
| `utente` | varchar(60) |  | '' |  |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `versione` | varchar(20) |  | '' |  |
| `contesto` | mediumtext | sì | NULL |  |
| `foto` | varchar(120) |  | '' |  |
| `voce_id` | int(11) | sì | NULL | → `col_voci.id` |
| `stato` | varchar(14) |  | 'aperta' |  |
| `risposta` | varchar(2000) |  | '' |  |
| `risolta_in` | varchar(20) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(uuid)`

Relazioni: `utente_id` → `utenti` (vincolo FK, alla cancellazione: set null); `voce_id` → `col_voci` (vincolo FK, alla cancellazione: set null)

### `col_voci`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `modulo` | varchar(60) |  | \\N |  |
| `funzione` | varchar(120) |  | '' |  |
| `titolo` | varchar(200) |  | \\N |  |
| `passi` | text |  | \\N |  |
| `atteso` | text |  | \\N |  |
| `guida` | text | sì | NULL |  |
| `ruoli` | varchar(200) |  | '' |  |
| `link` | varchar(80) |  | '' |  |
| `ordine` | int(11) |  | 0 |  |
| `attiva` | tinyint(1) |  | 1 |  |
| `origine` | varchar(10) |  | 'manuale' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

### `contratto_qualifiche`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `soa` | varchar(8) | sì | NULL | → `soa_categorie.codice` |
| `cpv` | char(10) | sì | NULL | → `cpv.codice` |
| `ruolo` | varchar(16) |  | \\N |  |
| `importo` | decimal(14,2) | sì | NULL |  |
| `classifica` | varchar(8) | sì | NULL | → `soa_classifiche.classifica` |
| `ordine` | smallint(6) |  | 0 |  |

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: cascade); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: cascade); `classifica` → `soa_classifiche` (vincolo FK, alla cancellazione: restrict); `cpv` → `cpv` (vincolo FK, alla cancellazione: restrict); `soa` → `soa_categorie` (vincolo FK, alla cancellazione: restrict)

### `conv_gas_titolo`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `mezzo_id` | int(11) |  | \\N | **PK** → `mezzi.id` |
| `testo` | varchar(160) |  | \\N |  |
| `migrato_il` | datetime |  | \\N |  |

Relazioni: `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: restrict)

### `conv_proprieta`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `mezzo_id` | int(11) |  | \\N | **PK** → `mezzi.id` |
| `testo` | varchar(200) |  | \\N |  |
| `titolo_testo` | varchar(12) |  | '' |  |
| `possesso_id` | int(11) | sì | NULL | → `mezzi_classi.id` |
| `congruente` | tinyint(1) | sì | NULL |  |
| `ren` | tinyint(1) |  | 0 |  |
| `revisione` | varchar(255) |  | '' |  |
| `manutenzioni` | tinyint(1) |  | 0 |  |
| `nelle_note` | varchar(255) |  | '' |  |
| `migrato_il` | datetime |  | \\N |  |

Relazioni: `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: restrict); `possesso_id` → `mezzi_classi` (vincolo FK, alla cancellazione: restrict)

### `costi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `genere` | enum('dipendente','mezzo','attrezzatura') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `tipo` | enum('mensile','orario') |  | \\N |  |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `costo` | decimal(12,2) |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, genere, ref_id, tipo, anno, mese)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `cpv`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `codice` | char(10) |  | \\N | **PK** |
| `descrizione` | varchar(400) |  | \\N |  |

### `cv_banche`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `banche.azienda_id` |
| `banca_id` | int(11) |  | \\N | → `banche.id` |
| `sistema` | enum('project','odoo') |  | \\N |  |
| `db` | varchar(100) |  | '' |  |
| `codice` | varchar(64) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `aperto` | tinyint(4) | sì | NULL |  |
| `cod_prj` | varchar(64) | sì | NULL |  |
| `id_odoo` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(db, id_odoo, aperto)`; `(azienda_id, cod_prj, aperto)`; `(sistema, db, banca_id, aperto)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `banche` (vincolo FK, alla cancellazione: restrict); `banca_id` → `banche` (vincolo FK, alla cancellazione: restrict)

### `cv_clienti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `cliente_id` | int(11) |  | \\N | → `clienti.id` |
| `sistema` | enum('project','odoo') |  | \\N |  |
| `db` | varchar(100) |  | '' |  |
| `codice` | varchar(64) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `aperto` | tinyint(4) | sì | NULL |  |
| `cod_prj` | varchar(64) | sì | NULL |  |
| `id_odoo` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(db, id_odoo, aperto)`; `(azienda_id, cod_prj, aperto)`; `(sistema, db, cliente_id, aperto)`

Relazioni: `azienda_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict)

### `cv_conti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `pdc.azienda_id` |
| `pdc_id` | int(11) |  | \\N | → `pdc.id` |
| `sistema` | enum('project','odoo') |  | \\N |  |
| `db` | varchar(100) |  | '' |  |
| `codice` | varchar(64) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `aperto` | tinyint(4) | sì | NULL |  |
| `cod_prj` | varchar(64) | sì | NULL |  |
| `id_odoo` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(db, id_odoo, aperto)`; `(azienda_id, cod_prj, aperto)`; `(sistema, db, pdc_id, aperto)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `pdc` (vincolo FK, alla cancellazione: restrict); `pdc_id` → `pdc` (vincolo FK, alla cancellazione: restrict)

### `cv_dipendenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `sistema` | enum('project','odoo') |  | \\N |  |
| `db` | varchar(100) |  | '' |  |
| `codice` | varchar(64) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `aperto` | tinyint(4) | sì | NULL |  |
| `cod_prj` | varchar(64) | sì | NULL |  |
| `id_odoo` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(db, id_odoo, aperto)`; `(azienda_id, cod_prj, aperto)`; `(sistema, db, dipendente_id, aperto)`

Relazioni: `azienda_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict)

### `cv_dip_conti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `sistema` | enum('project','odoo') |  | \\N |  |
| `db` | varchar(100) |  | '' |  |
| `codice` | varchar(64) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `aperto` | tinyint(4) | sì | NULL |  |
| `cod_prj` | varchar(64) | sì | NULL |  |
| `id_odoo` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(db, id_odoo, aperto)`; `(azienda_id, cod_prj, aperto)`; `(sistema, db, dipendente_id, aperto)`

Relazioni: `azienda_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict)

### `cv_fornitori`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `fornitore_id` | int(11) |  | \\N | → `fornitori.id` |
| `sistema` | enum('project','odoo') |  | \\N |  |
| `db` | varchar(100) |  | '' |  |
| `codice` | varchar(64) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `aperto` | tinyint(4) | sì | NULL |  |
| `cod_prj` | varchar(64) | sì | NULL |  |
| `id_odoo` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(db, id_odoo, aperto)`; `(azienda_id, cod_prj, aperto)`; `(sistema, db, fornitore_id, aperto)`

Relazioni: `azienda_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict)

### `cv_iva`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `aliquota_iva_id` | int(11) |  | \\N | → `aliquote_iva.id` |
| `sistema` | enum('project','odoo') |  | \\N |  |
| `db` | varchar(100) |  | '' |  |
| `uso` | enum('','vendite','acquisti') |  | '' |  |
| `codice` | varchar(64) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `aperto` | tinyint(4) | sì | NULL |  |
| `cod_prj` | varchar(64) | sì | NULL |  |
| `id_odoo` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(db, uso, id_odoo, aperto)`; `(azienda_id, cod_prj, aperto)`; `(sistema, db, uso, aliquota_iva_id, aperto)`

Relazioni: `aliquota_iva_id` → `aliquote_iva` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aliquote_iva` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `cv_pagamenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `pagamento_id` | int(11) |  | \\N | → `pagamenti.id` |
| `sistema` | enum('project','odoo') |  | \\N |  |
| `db` | varchar(100) |  | '' |  |
| `codice` | varchar(64) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `aperto` | tinyint(4) | sì | NULL |  |
| `cod_prj` | varchar(64) | sì | NULL |  |
| `id_odoo` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(db, id_odoo, aperto)`; `(azienda_id, cod_prj, aperto)`; `(sistema, db, pagamento_id, aperto)`

Relazioni: `azienda_id` → `pagamenti` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `pagamento_id` → `pagamenti` (vincolo FK, alla cancellazione: restrict)

### `cv_tipi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `md_tipi.azienda_id` |
| `tipo_id` | int(11) |  | \\N | → `md_tipi.id` |
| `sistema` | enum('project','odoo') |  | \\N |  |
| `db` | varchar(100) |  | '' |  |
| `codice` | varchar(64) | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `aperto` | tinyint(4) | sì | NULL |  |
| `cod_prj` | varchar(64) | sì | NULL |  |
| `id_odoo` | int(11) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(azienda_id, cod_prj, aperto)`; `(sistema, db, tipo_id, aperto)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `md_tipi` (vincolo FK, alla cancellazione: restrict); `tipo_id` → `md_tipi` (vincolo FK, alla cancellazione: restrict)

### `dafare`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `area` | varchar(20) |  | 'altro' |  |
| `testo` | varchar(1000) |  | \\N |  |
| `link` | varchar(120) |  | '' |  |
| `ordine` | int(11) |  | 0 |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `fatto_il` | datetime | sì | NULL |  |
| `fatto_da` | varchar(60) |  | '' |  |
| `nota` | varchar(1000) |  | '' |  |

### `dbs_query`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nome` | varchar(120) |  | \\N |  |
| `testo` | text |  | \\N |  |
| `note` | varchar(500) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(nome)`

### `dbs_tabelle`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `nome` | varchar(64) |  | \\N | **PK** |
| `etichetta` | varchar(120) |  | '' |  |
| `descrizione` | varchar(1000) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

### `dipendenti_amm`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `dipendente_id` | int(11) |  | \\N | **PK** → `dipendenti.id` |
| `sede` | varchar(60) |  | '' |  |
| `costo_codice` | varchar(10) |  | '' |  |
| `costo_orario` | decimal(10,4) | sì | NULL |  |
| `costo_notturno_codice` | varchar(10) |  | '' |  |
| `costo_notturno` | decimal(10,4) | sì | NULL |  |
| `voce_spesa_id` | int(11) | sì | NULL | → `voci_spesa.id` |
| `assunzione` | date | sì | NULL |  |
| `cessazione` | date | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `voce_spesa_id` → `voci_spesa` (vincolo FK, alla cancellazione: set null)

### `dipendenti_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `dipendente_id` | int(11) |  | \\N | **PK** → `dipendenti.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |
| `area_id` | int(11) | sì | NULL | → `aree.id` |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `divisioni_funzioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |
| `funzione` | varchar(40) |  | \\N | **PK** |
| `attiva` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `docaz_revisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `documento` | varchar(10) |  | \\N |  |
| `numero` | smallint(6) |  | \\N |  |
| `data` | datetime |  | \\N |  |
| `impronta` | char(40) |  | \\N |  |
| `sezioni` | mediumtext |  | \\N |  |
| `descrizione` | varchar(2000) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, documento, numero)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: cascade)

### `docaz_testi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `azienda_id` | int(11) |  | \\N | **PK** → `aziende.id` |
| `chiave` | varchar(60) |  | \\N | **PK** |
| `testo` | mediumtext |  | \\N |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: cascade)

### `documenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) | sì | NULL | → `divisioni.id` |
| `genere` | varchar(20) |  | 'archivio' |  |
| `categoria_id` | int(11) | sì | NULL | → `doc_categorie.id` |
| `descrizione` | text | sì | NULL |  |
| `data_doc` | date | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `stato` | varchar(30) |  | '' |  |
| `numero` | varchar(60) |  | '' |  |
| `note` | text | sì | NULL |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `categoria_id` → `doc_categorie` (vincolo FK, alla cancellazione: set null); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: set null)

### `documenti_clienti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `documento_id` | int(11) |  | \\N | **PK** → `documenti.id` |
| `cliente_id` | int(11) |  | \\N | → `clienti.id` |
| `data_inizio` | date | sì | NULL |  |
| `data_fine` | date | sì | NULL |  |
| `data_rinnovo` | date | sì | NULL |  |
| `istat` | tinyint(1) |  | 0 |  |

Relazioni: `cliente_id` → `clienti` (vincolo FK, alla cancellazione: cascade); `documento_id` → `documenti` (vincolo FK, alla cancellazione: cascade)

### `documenti_mezzi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `documento_id` | int(11) |  | \\N | **PK** → `documenti.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `attrezzatura_id` | int(11) | sì | NULL | → `attrezzature.id` |
| `tipo_id` | int(11) |  | \\N | → `doc_tipi_mezzi.id` |
| `prevista` | date | sì | NULL |  |
| `origine` | varchar(12) |  | 'manuale' |  |

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: restrict); `documento_id` → `documenti` (vincolo FK, alla cancellazione: cascade); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: restrict); `tipo_id` → `doc_tipi_mezzi` (vincolo FK, alla cancellazione: restrict)

### `documenti_personale`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `documento_id` | int(11) |  | \\N | **PK** → `documenti.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `tipo_id` | int(11) |  | \\N | → `doc_tipi_personale.id` |
| `padre_id` | int(11) | sì | NULL | → `documenti.id` |
| `prevista` | date | sì | NULL |  |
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
| `origine` | varchar(12) |  | '' |  |
| `tag` | varchar(500) |  | '' |  |

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: restrict); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: restrict); `ccnl_livello_id` → `str_ccnl_livelli` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `documento_id` → `documenti` (vincolo FK, alla cancellazione: cascade); `padre_id` → `documenti` (vincolo FK, alla cancellazione: cascade); `tipo_id` → `doc_tipi_personale` (vincolo FK, alla cancellazione: restrict)

### `doc_tipi_mezzi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(40) |  | \\N |  |
| `campi` | varchar(255) |  | 'data,scadenza,numero,descrizione' |  |
| `validita_mesi` | int(11) | sì | NULL |  |
| `rinnovo` | varchar(10) |  | 'nuovo' |  |
| `campo_mezzo` | varchar(30) |  | '' |  |
| `in_riepilogo` | tinyint(1) |  | 0 |  |
| `categoria_id` | int(11) |  | \\N | → `doc_categorie.id` |
| `operai` | tinyint(1) |  | 0 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `calendario` | tinyint(1) |  | 0 |  |
| `costi` | tinyint(1) |  | 0 |  |

Univoci: `(categoria_id)`; `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `categoria_id` → `doc_categorie` (vincolo FK, alla cancellazione: restrict)

### `doc_tipi_personale`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(30) |  | \\N |  |
| `speciale` | varchar(20) |  | '' |  |
| `campi` | varchar(255) |  | 'scadenza,prevista' |  |
| `validita_mesi` | smallint(6) | sì | NULL |  |
| `rinnovo` | varchar(10) |  | 'nuovo' |  |
| `sensibile` | tinyint(1) |  | 0 |  |
| `in_riepilogo` | tinyint(1) |  | 1 |  |
| `categoria_id` | int(11) |  | \\N | → `doc_categorie.id` |
| `occorrente` | text | sì | NULL |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`; `(categoria_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `categoria_id` → `doc_categorie` (vincolo FK, alla cancellazione: restrict)

### `fi_domande`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | varchar(20) |  | \\N | **PK** |
| `argomento` | varchar(20) |  | \\N |  |
| `livello` | tinyint(4) |  | 2 |  |
| `img` | varchar(50) |  | '' |  |
| `attiva` | tinyint(1) |  | 1 |  |
| `testi` | mediumtext | sì | NULL |  |
| `modificato` | datetime |  | \\N |  |
| `modificato_da` | varchar(60) |  | '' |  |

### `fi_refresh`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `evento_id` | int(11) |  | \\N | **PK** → `str_eventi.id` |
| `docente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `argomenti` | varchar(200) |  | '' |  |
| `verbale` | text | sì | NULL |  |
| `compilato` | datetime | sì | NULL |  |
| `compilato_da` | varchar(60) |  | '' |  |

Relazioni: `docente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: cascade)

### `fi_refresh_part`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `evento_id` | int(11) |  | \\N | **PK** → `fi_refresh.evento_id` |
| `dipendente_id` | int(11) |  | \\N | **PK** → `dipendenti.id` |
| `esito` | varchar(12) |  | '' |  |
| `note` | varchar(255) |  | '' |  |

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `evento_id` → `fi_refresh` (vincolo FK, alla cancellazione: cascade)

### `fi_test`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `mese` | char(7) |  | \\N |  |
| `lingua` | char(2) |  | 'it' |  |
| `domande` | text |  | \\N |  |
| `assegnato` | datetime |  | \\N |  |
| `iniziato` | datetime | sì | NULL |  |
| `consegnato` | datetime | sì | NULL |  |
| `risposte` | text | sì | NULL |  |
| `corrette` | tinyint(4) | sì | NULL |  |
| `totale` | tinyint(4) |  | \\N |  |
| `punteggio` | tinyint(4) | sì | NULL |  |

Univoci: `(dipendente_id, mese)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade)

### `flu_eventi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `evento` | varchar(20) |  | \\N |  |
| `data` | date |  | \\N |  |
| `numero` | varchar(30) |  | '' |  |
| `importo` | decimal(14,2) | sì | NULL |  |
| `sal_id` | int(11) | sì | NULL | → `flu_eventi.id` |
| `allegato_id` | int(11) | sì | NULL | → `allegati.id` |
| `arc_posizione_id` | int(11) | sì | NULL | → `arc_posizioni.id` |
| `md_testa_id` | int(11) | sì | NULL | → `md_teste.id` |
| `nota` | varchar(500) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `allegato_id` → `allegati` (vincolo FK, alla cancellazione: set null); `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: cascade); `arc_posizione_id` → `arc_posizioni` (vincolo FK, alla cancellazione: set null); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: cascade); `md_testa_id` → `md_teste` (vincolo FK, alla cancellazione: set null); `sal_id` → `flu_eventi` (vincolo FK, alla cancellazione: set null)

### `flu_invii`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `chiave` | varchar(120) |  | \\N |  |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `passo` | varchar(20) |  | \\N |  |
| `livello` | tinyint(4) |  | \\N |  |
| `regola_id` | int(11) | sì | NULL | → `flu_regole.id` |
| `evento_id` | int(11) | sì | NULL | → `flu_eventi.id` |
| `scadenza` | date |  | \\N |  |
| `stato` | varchar(12) |  | \\N |  |
| `destinatari` | varchar(500) |  | '' |  |
| `modello_id` | int(11) | sì | NULL | → `flu_modelli.id` |
| `pec_id` | int(11) | sì | NULL | → `pec_messaggi.id` |
| `quando` | datetime |  | \\N |  |
| `chi` | varchar(60) |  | '' |  |

Univoci: `(chiave)`

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: cascade); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: cascade); `evento_id` → `flu_eventi` (vincolo FK, alla cancellazione: cascade); `modello_id` → `flu_modelli` (vincolo FK, alla cancellazione: set null); `pec_id` → `pec_messaggi` (vincolo FK, alla cancellazione: set null); `regola_id` → `flu_regole` (vincolo FK, alla cancellazione: set null)

### `flu_modelli`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `passo` | varchar(20) |  | \\N | → `flu_passi.codice` |
| `livello` | tinyint(4) |  | \\N |  |
| `nome` | varchar(160) |  | \\N |  |
| `oggetto` | varchar(300) |  | \\N |  |
| `testo` | text |  | \\N |  |
| `approvato_da` | varchar(60) |  | '' |  |
| `approvato_il` | datetime | sì | NULL |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: cascade); `passo` → `flu_passi` (vincolo FK, alla cancellazione: restrict)

### `flu_passi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `codice` | varchar(20) |  | \\N | **PK** |
| `nome` | varchar(120) |  | \\N |  |
| `ordine` | smallint(6) |  | \\N |  |
| `parte_da` | varchar(20) |  | \\N |  |
| `chiuso_da` | varchar(20) |  | \\N |  |
| `giorni` | smallint(6) |  | \\N |  |
| `campo_giorni` | varchar(40) |  | '' |  |
| `riferimento` | varchar(200) |  | '' |  |
| `per_sal` | tinyint(1) |  | 0 |  |
| `solo_autorizzazione` | tinyint(1) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |

### `flu_regole`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `passo` | varchar(20) |  | \\N | → `flu_passi.codice` |
| `livello` | tinyint(4) |  | \\N |  |
| `giorni` | smallint(6) |  | \\N |  |
| `destinatari` | varchar(120) |  | \\N |  |
| `attiva` | tinyint(1) |  | 1 |  |

Relazioni: `passo` → `flu_passi` (vincolo FK, alla cancellazione: cascade)

### `fornitori_amm`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice_project` | varchar(12) | sì | NULL |  |
| `nazione` | char(2) |  | 'IT' |  |
| `persona_fisica` | tinyint(1) |  | 0 |  |
| `regime_fiscale` | varchar(4) |  | '' |  |
| `ritenuta` | tinyint(1) |  | 0 |  |
| `pagamento_id` | int(11) | sì | NULL | → `pagamenti.id` |
| `aliquota_iva_id` | int(11) | sì | NULL | → `aliquote_iva.id` |
| `pdc_id` | int(11) | sì | NULL | → `pdc.id` |
| `banca_appoggio` | varchar(120) |  | '' |  |
| `rea` | varchar(20) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice_project)`

Relazioni: `aliquota_iva_id` → `aliquote_iva` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: cascade); `pagamento_id` → `pagamenti` (vincolo FK, alla cancellazione: set null); `pdc_id` → `pdc` (vincolo FK, alla cancellazione: set null)

### `fornitori_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: cascade)

### `fornitori_tipi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `tipo_id` | int(11) |  | \\N | **PK** → `tipi_fornitore.id` |

Relazioni: `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: cascade); `tipo_id` → `tipi_fornitore` (vincolo FK, alla cancellazione: restrict)

### `forn_catalogo`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `portale_id` | int(11) |  | \\N | → `forn_portali.id` |
| `codice` | varchar(40) |  | \\N |  |
| `marca` | varchar(10) |  | '' |  |
| `descrizione` | varchar(255) |  | '' |  |
| `um` | varchar(12) |  | '' |  |
| `prezzo_listino` | decimal(12,4) | sì | NULL |  |
| `famiglia_sconto` | varchar(20) |  | '' |  |
| `categoria_sconto` | varchar(20) |  | '' |  |
| `gerarchia` | varchar(40) |  | '' |  |
| `valido_dal` | date | sì | NULL |  |
| `valido_al` | date | sì | NULL |  |
| `caricato` | datetime |  | \\N |  |

Univoci: `(portale_id, codice)`

Relazioni: `portale_id` → `forn_portali` (vincolo FK, alla cancellazione: cascade)

### `forn_portale_prezzi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `portale_id` | int(11) |  | \\N | **PK** → `forn_portali.id` |
| `codice` | varchar(40) |  | \\N | **PK** |
| `prezzo_netto` | decimal(12,4) | sì | NULL |  |
| `prezzo_listino` | decimal(12,4) | sì | NULL |  |
| `disponibile` | decimal(14,3) | sì | NULL |  |
| `stato` | varchar(10) |  | '' |  |
| `um` | varchar(12) |  | '' |  |
| `descrizione` | varchar(255) |  | '' |  |
| `foto_url` | varchar(500) | sì | NULL |  |
| `letto` | datetime |  | \\N |  |

Relazioni: `portale_id` → `forn_portali` (vincolo FK, alla cancellazione: cascade)

### `forn_portali`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `fornitore_id` | int(11) |  | \\N | → `fornitori.id` |
| `nome` | varchar(120) |  | \\N |  |
| `tipo` | varchar(10) |  | \\N |  |
| `url` | varchar(255) |  | '' |  |
| `utente` | varchar(120) |  | '' |  |
| `password` | text | sì | NULL |  |
| `parametri` | text | sì | NULL |  |
| `limite_minuto` | smallint(6) |  | 20 |  |
| `cache_ore` | smallint(6) |  | 24 |  |
| `attivo` | tinyint(1) |  | 0 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, fornitore_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict)

### `forn_portali_chiamate`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `portale_id` | int(11) |  | \\N | → `forn_portali.id` |
| `quando` | datetime |  | \\N |  |
| `operazione` | varchar(20) |  | \\N |  |
| `esito` | varchar(10) |  | \\N |  |
| `ms` | int(11) | sì | NULL |  |
| `dettaglio` | varchar(255) |  | '' |  |
| `utente` | varchar(60) |  | '' |  |

Relazioni: `portale_id` → `forn_portali` (vincolo FK, alla cancellazione: cascade)

### `forn_prezzi_portale`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `data` | date |  | \\N | **PK** |
| `prezzo` | decimal(12,4) |  | \\N |  |
| `um` | varchar(12) | sì | NULL |  |
| `codice` | varchar(40) |  | \\N |  |
| `letto` | datetime |  | current_timestamp() |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict)

### `forn_prezzi_project`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `fornitore_id` | int(11) |  | \\N | **PK** → `fornitori.id` |
| `data` | date |  | \\N | **PK** |
| `prezzo` | decimal(12,4) |  | \\N | **PK** |
| `prj_id` | bigint(20) | sì | NULL |  |
| `rif` | varchar(40) | sì | NULL |  |
| `um` | varchar(12) | sì | NULL |  |
| `quantita` | decimal(14,3) | sì | NULL |  |
| `letto` | datetime |  | current_timestamp() |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: cascade)

### `forn_qualifiche`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `fornitore_id` | int(11) |  | \\N | → `fornitori.id` |
| `qualifica` | enum('qualificato','osservazione','non_qualificato') |  | \\N |  |
| `motivo` | varchar(1000) |  | '' |  |
| `punteggio` | decimal(5,1) | sì | NULL |  |
| `classe` | char(1) | sì | NULL |  |
| `periodo` | varchar(40) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict)

### `gas_alias`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `tipo` | enum('cisterna','mezzo') |  | \\N |  |
| `testo` | varchar(160) |  | \\N |  |
| `cisterna_id` | int(11) | sì | NULL | → `gas_cisterne.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `attrezzatura_id` | int(11) | sì | NULL | → `attrezzature.id` |

Univoci: `(azienda_id, tipo, testo)`

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: cascade); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cisterna_id` → `gas_cisterne` (vincolo FK, alla cancellazione: cascade); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: cascade)

### `gas_badge`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `badge` | varchar(20) |  | \\N |  |
| `nome` | varchar(120) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, badge)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null)

### `gas_cisterne`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(120) |  | \\N |  |
| `tipo` | enum('fissa','mobile','esterno') |  | 'fissa' |  |
| `capacita` | decimal(10,1) | sì | NULL |  |
| `codice_ditta` | varchar(20) |  | '' |  |
| `matricola` | varchar(40) |  | '' |  |
| `indirizzo` | varchar(200) |  | '' |  |
| `comune` | varchar(100) |  | '' |  |
| `provincia` | char(2) |  | '' |  |
| `lat` | decimal(10,7) | sì | NULL |  |
| `lon` | decimal(10,7) | sì | NULL |  |
| `raggio` | smallint(6) |  | 500 |  |
| `centro_costo_id` | int(11) | sì | NULL | → `centri_costo.id` |
| `dogane` | tinyint(1) |  | 0 |  |
| `toll_deficienza` | decimal(6,3) |  | 0.830 |  |
| `toll_eccedenza` | decimal(6,3) |  | 5.000 |  |
| `scad_verifica` | date | sì | NULL |  |
| `attiva` | tinyint(1) |  | 1 |  |
| `note` | text | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `centro_costo_id` → `centri_costo` (vincolo FK, alla cancellazione: set null)

### `gas_dichiarazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `tipo` | enum('accise','dogane','trento') |  | \\N |  |
| `anno` | smallint(6) |  | \\N |  |
| `periodo` | tinyint(4) |  | 0 |  |
| `cisterna_id` | int(11) | sì | NULL | → `gas_cisterne.id` |
| `stato` | enum('bozza','inviata') |  | 'bozza' |  |
| `dati` | mediumtext | sì | NULL |  |
| `protocollo` | varchar(60) |  | '' |  |
| `inviata` | date | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cisterna_id` → `gas_cisterne` (vincolo FK, alla cancellazione: set null)

### `gas_misure`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `cisterna_id` | int(11) |  | \\N | → `gas_cisterne.id` |
| `data` | date |  | \\N |  |
| `litri` | decimal(10,2) |  | \\N |  |
| `note` | varchar(255) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(cisterna_id, data)`

Relazioni: `cisterna_id` → `gas_cisterne` (vincolo FK, alla cancellazione: cascade)

### `gas_movimenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `cisterna_id` | int(11) |  | \\N | → `gas_cisterne.id` |
| `data` | date |  | \\N |  |
| `ora` | time | sì | NULL |  |
| `tipo` | enum('carico','erogazione','trasferimento','calo','rettifica') |  | \\N |  |
| `litri` | decimal(10,2) |  | \\N |  |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `attrezzatura_id` | int(11) | sì | NULL | → `attrezzature.id` |
| `cisterna_dest_id` | int(11) | sì | NULL | → `gas_cisterne.id` |
| `destinatario` | varchar(160) |  | '' |  |
| `badge_id` | int(11) | sì | NULL | → `gas_badge.id` |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `km` | int(10) unsigned | sì | NULL |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `fornitore` | varchar(160) |  | '' |  |
| `das` | varchar(40) |  | '' |  |
| `documento` | varchar(60) |  | '' |  |
| `ordine` | varchar(40) |  | '' |  |
| `prezzo` | decimal(9,4) | sì | NULL |  |
| `note` | varchar(500) |  | '' |  |
| `anomalie` | varchar(255) |  | '' |  |
| `origine` | enum('manuale','excel','software') |  | 'manuale' |  |
| `chiave` | char(40) | sì | NULL |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, chiave)`

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `badge_id` → `gas_badge` (vincolo FK, alla cancellazione: set null); `cisterna_dest_id` → `gas_cisterne` (vincolo FK, alla cancellazione: restrict); `cisterna_id` → `gas_cisterne` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null)

### `gas_titano`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `chiave` | char(40) |  | \\N |  |
| `punto` | varchar(4) |  | \\N |  |
| `data` | date |  | \\N |  |
| `ora` | time | sì | NULL |  |
| `tipo` | char(1) |  | \\N |  |
| `operatore` | varchar(12) |  | '' |  |
| `mezzo` | varchar(12) |  | '' |  |
| `km` | int(10) unsigned | sì | NULL |  |
| `litri` | decimal(10,2) |  | \\N |  |
| `erogatore` | varchar(40) |  | '' |  |
| `file` | varchar(60) |  | '' |  |
| `ricevuto` | datetime |  | \\N |  |
| `stato` | enum('nuova','gia','importata','scartata') |  | 'nuova' |  |
| `movimento_id` | int(11) | sì | NULL | → `gas_movimenti.id` |
| `rettificata` | tinyint(1) |  | 0 |  |
| `deciso` | datetime | sì | NULL |  |
| `deciso_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, chiave)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `movimento_id` → `gas_movimenti` (vincolo FK, alla cancellazione: set null)

### `ia_chiamate`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `punto` | varchar(20) |  | \\N |  |
| `rif` | varchar(40) |  | '' |  |
| `utente` | varchar(60) |  | \\N |  |
| `modello` | varchar(40) |  | '' |  |
| `token_in` | int(11) |  | 0 |  |
| `token_out` | int(11) |  | 0 |  |
| `ricerche` | smallint(6) |  | 0 |  |
| `costo` | decimal(8,4) |  | 0.0000 |  |
| `durata_ms` | int(11) |  | 0 |  |
| `esito` | varchar(10) |  | 'ok' |  |
| `errore` | varchar(255) |  | '' |  |
| `scelta` | varchar(160) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: set null)

### `import_file`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `k` | char(40) |  | \\N | **PK** |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `doc_id` | int(11) | sì | NULL |  |
| `nome` | varchar(200) |  | \\N |  |
| `dimensione` | bigint(20) |  | 0 |  |
| `data_doc` | date | sì | NULL |  |
| `percorso` | varchar(400) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `caricato` | datetime | sì | NULL |  |
| `allegato_id` | int(11) | sì | NULL | → `allegati.id` |
| `ricevuti` | bigint(20) |  | 0 |  |
| `all_tipo` | varchar(20) | sì | NULL |  |
| `all_ref` | int(11) | sì | NULL |  |
| `categoria_id` | int(11) | sì | NULL | → `doc_categorie.id` |
| `scadenza` | date | sì | NULL |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `allegato_id` → `allegati` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `categoria_id` → `doc_categorie` (vincolo FK, alla cancellazione: set null)

### `lingue`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `codice` | varchar(8) |  | \\N | **PK** |
| `nome` | varchar(60) |  | \\N |  |
| `nome_nativo` | varchar(60) |  | \\N |  |
| `rtl` | tinyint(1) |  | 0 |  |
| `ordine` | smallint(6) |  | 0 |  |

### `mag_arrivi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `stato` | enum('da_registrare','vistato','registrato','respinto','scartato') |  | 'da_registrare' |  |
| `luogo_tipo` | enum('magazzino','cantiere') |  | 'magazzino' |  |
| `magazzino_id` | int(11) | sì | NULL | → `str_magazzini.id` |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `numero` | varchar(40) |  | '' |  |
| `data` | date | sì | NULL |  |
| `of_id` | int(11) | sì | NULL | → `md_teste.id` |
| `md_id` | int(11) | sì | NULL | → `md_teste.id` |
| `righe` | mediumtext | sì | NULL |  |
| `letto` | mediumtext | sì | NULL |  |
| `ia_chiamata_id` | int(11) | sì | NULL |  |
| `hash` | char(40) |  | '' |  |
| `uuid` | char(36) | sì | NULL |  |
| `origine` | enum('gestionale','app') |  | 'gestionale' |  |
| `note` | varchar(1000) |  | '' |  |
| `controlli` | text | sì | NULL |  |
| `esito` | enum('accettata','parziale','riserva','respinta') | sì | NULL |  |
| `esito_nota` | varchar(1000) |  | '' |  |
| `caricato_il` | datetime |  | \\N |  |
| `caricato_da` | varchar(60) |  | '' |  |
| `visto_il` | datetime | sì | NULL |  |
| `visto_da` | varchar(60) |  | '' |  |
| `registrato_il` | datetime | sì | NULL |  |
| `registrato_da` | varchar(60) |  | '' |  |
| `riserva_chiusa_il` | datetime | sì | NULL |  |
| `riserva_chiusa_da` | varchar(60) |  | '' |  |
| `riserva_nota` | varchar(1000) |  | '' |  |

Univoci: `(uuid)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `magazzino_id` → `str_magazzini` (vincolo FK, alla cancellazione: restrict); `md_id` → `md_teste` (vincolo FK, alla cancellazione: set null); `of_id` → `md_teste` (vincolo FK, alla cancellazione: set null)

### `mag_chiusure`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `azienda_id` | int(11) |  | \\N | **PK** → `aziende.id` |
| `anno` | smallint(6) |  | \\N | **PK** |
| `chiuso_il` | datetime |  | \\N |  |
| `chiuso_da` | varchar(60) |  | '' |  |
| `note` | varchar(1000) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `mag_cmp`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `azienda_id` | int(11) |  | \\N | **PK** → `aziende.id` |
| `anno` | smallint(6) |  | \\N | **PK** |
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `qta_iniziale` | decimal(14,3) |  | \\N |  |
| `valore_iniziale` | decimal(14,2) |  | \\N |  |
| `qta_acquisti` | decimal(14,3) |  | \\N |  |
| `valore_acquisti` | decimal(14,2) |  | \\N |  |
| `cmp` | decimal(14,5) | sì | NULL |  |
| `qta_finale` | decimal(14,3) |  | \\N |  |
| `valore_finale` | decimal(14,2) |  | \\N |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `mag_doc_richiesti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `documento` | varchar(160) |  | \\N |  |
| `ambito` | enum('tutti','tipologia','tracciati','sds') |  | \\N |  |
| `tipo_id` | int(11) | sì | NULL | → `articoli_tipi.id` |
| `attivo` | tinyint(1) |  | 1 |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `tipo_id` → `articoli_tipi` (vincolo FK, alla cancellazione: restrict)

### `mag_inventari`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `data` | date |  | \\N |  |
| `luogo_tipo` | enum('magazzino','mezzo') |  | \\N |  |
| `luogo_id` | int(11) |  | \\N |  |
| `tipo` | enum('iniziale','periodico') |  | 'periodico' |  |
| `stato` | enum('aperto','confermato','annullato') |  | 'aperto' |  |
| `note` | varchar(1000) |  | '' |  |
| `rett_piu_id` | int(11) | sì | NULL | → `md_teste.id` |
| `rett_meno_id` | int(11) | sì | NULL | → `md_teste.id` |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `confermato_il` | datetime | sì | NULL |  |
| `confermato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `rett_meno_id` → `md_teste` (vincolo FK, alla cancellazione: set null); `rett_piu_id` → `md_teste` (vincolo FK, alla cancellazione: set null)

### `mag_inventario_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `inventario_id` | int(11) |  | \\N | → `mag_inventari.id` |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `lotto_codice` | varchar(60) |  | '' |  |
| `quantita` | decimal(12,3) |  | \\N |  |
| `costo_unitario` | decimal(14,5) | sì | NULL |  |
| `nota` | varchar(255) |  | '' |  |
| `origine` | enum('gestionale','app') |  | 'gestionale' |  |
| `uuid` | char(36) | sì | NULL |  |
| `contato_il` | datetime |  | \\N |  |
| `contato_da` | varchar(60) |  | '' |  |
| `indizio_id` | int(11) | sì | NULL | → `art_indizi.id` |

Univoci: `(uuid)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `indizio_id` → `art_indizi` (vincolo FK, alla cancellazione: restrict); `inventario_id` → `mag_inventari` (vincolo FK, alla cancellazione: cascade)

### `mag_lotti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `codice` | varchar(60) | sì | NULL |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `md_riga_id` | int(11) | sì | NULL | → `md_righe.id` |
| `origine` | enum('ddt','storico') |  | 'ddt' |  |
| `ddt_numero` | varchar(30) |  | '' |  |
| `ddt_data` | date | sì | NULL |  |
| `descrizione` | varchar(255) |  | '' |  |
| `quantita` | decimal(12,3) | sì | NULL |  |
| `percorso_doc` | varchar(500) |  | '' |  |
| `richiesta_doc_il` | datetime | sì | NULL |  |
| `note` | varchar(500) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: set null); `md_riga_id` → `md_righe` (vincolo FK, alla cancellazione: set null)

### `man_coinvolti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `finestra_id` | int(11) |  | \\N | **PK** → `man_finestre.id` |
| `utente_id` | int(11) |  | \\N | **PK** → `utenti.id` |
| `motivo` | varchar(10) |  | \\N |  |
| `quando` | datetime |  | \\N |  |
| `email_il` | datetime | sì | NULL |  |

Relazioni: `finestra_id` → `man_finestre` (vincolo FK, alla cancellazione: restrict); `utente_id` → `utenti` (vincolo FK, alla cancellazione: restrict)

### `man_finestre`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `avviso_dal` | datetime |  | \\N |  |
| `inizio` | datetime |  | \\N |  |
| `fine_prevista` | datetime | sì | NULL |  |
| `messaggio` | varchar(500) |  | '' |  |
| `stato` | varchar(12) |  | 'programmata' |  |
| `creata_da` | varchar(60) |  | \\N |  |
| `creata_il` | datetime |  | \\N |  |
| `chiusa_da` | varchar(60) | sì | NULL |  |
| `chiusa_il` | datetime | sì | NULL |  |
| `email_inviate` | int(11) |  | 0 |  |

### `md_approvazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `quando` | datetime |  | \\N |  |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `utente` | varchar(60) |  | \\N |  |
| `azione` | enum('proponi','approva','rifiuta') |  | \\N |  |
| `passo` | tinyint(4) | sì | NULL |  |
| `nota` | varchar(1000) |  | '' |  |

Relazioni: `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: set null)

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `md_evasioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `riga_id` | int(11) |  | \\N | → `md_righe.id` |
| `origine_riga_id` | int(11) |  | \\N | → `md_righe.id` |
| `gruppo` | smallint(6) |  | 1 |  |
| `quantita` | decimal(12,3) |  | 0.000 |  |
| `importo` | decimal(14,2) |  | 0.00 |  |

Relazioni: `origine_riga_id` → `md_righe` (vincolo FK, alla cancellazione: cascade); `riga_id` → `md_righe` (vincolo FK, alla cancellazione: cascade)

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
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `origine_riga_id` | int(11) | sì | NULL | → `md_righe.id` |
| `qta_disp` | decimal(12,3) | sì | NULL |  |
| `note` | varchar(255) |  | '' |  |
| `riservata` | tinyint(1) |  | 0 |  |
| `voce_id` | int(11) | sì | NULL | → `articoli.id` |
| `voce_spesa_id` | int(11) | sì | NULL | → `voci_spesa.id` |
| `centro_costo_id` | int(11) | sì | NULL | → `centri_costo.id` |
| `pdc_id` | int(11) | sì | NULL | → `pdc.id` |
| `data_inizio` | date | sì | NULL |  |
| `data_fine` | date | sì | NULL |  |
| `frequenza` | tinyint(4) | sì | NULL |  |
| `anticipata` | tinyint(1) | sì | NULL |  |
| `an_vds_id` | int(11) | sì | NULL | → `an_vds.id` |
| `an_cdc_id` | int(11) | sì | NULL | → `an_cdc.id` |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `lotto_id` | int(11) | sì | NULL | → `mag_lotti.id` |
| `storno_riga_id` | int(11) | sì | NULL | → `md_righe.id` |

Relazioni: `an_cdc_id` → `an_cdc` (vincolo FK, alla cancellazione: restrict); `an_vds_id` → `an_vds` (vincolo FK, alla cancellazione: restrict); `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `centro_costo_id` → `centri_costo` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `lotto_id` → `mag_lotti` (vincolo FK, alla cancellazione: set null); `origine_riga_id` → `md_righe` (vincolo FK, alla cancellazione: set null); `pdc_id` → `pdc` (vincolo FK, alla cancellazione: restrict); `storno_riga_id` → `md_righe` (vincolo FK, alla cancellazione: restrict); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade); `voce_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `voce_spesa_id` → `voci_spesa` (vincolo FK, alla cancellazione: restrict)

### `md_righe_eventi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `riga_id` | int(11) |  | \\N | **PK** → `md_righe.id` |
| `evento_id` | int(11) |  | \\N | → `str_eventi.id` |
| `part_id` | int(11) | sì | NULL | → `str_evento_part.id` |
| `mzpart_id` | int(11) | sì | NULL | → `str_evento_mezzi.id` |

Relazioni: `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: restrict); `mzpart_id` → `str_evento_mezzi` (vincolo FK, alla cancellazione: restrict); `part_id` → `str_evento_part` (vincolo FK, alla cancellazione: restrict); `riga_id` → `md_righe` (vincolo FK, alla cancellazione: cascade)

### `md_teste`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) | sì | NULL | → `divisioni.id` |
| `tipo_id` | int(11) |  | \\N | → `md_tipi.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `revisione` | smallint(6) |  | 0 |  |
| `data` | date |  | \\N |  |
| `data_fine` | date | sì | NULL |  |
| `stato` | varchar(30) |  | 'bozza' |  |
| `passo_aut` | tinyint(4) | sì | NULL |  |
| `causale_id` | int(11) | sì | NULL | → `md_causali.id` |
| `cliente_id` | int(11) | sì | NULL | → `clienti.id` |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `orig_tipo` | varchar(10) |  | '' |  |
| `orig_id` | int(11) | sì | NULL |  |
| `dest_tipo` | varchar(10) |  | '' |  |
| `dest_id` | int(11) | sì | NULL |  |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `caposquadra_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `squadra_id` | int(11) | sì | NULL | → `str_prog_squadre.id` |
| `rda_id` | int(11) | sì | NULL | → `rda.id` |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `riferimento` | varchar(80) |  | '' |  |
| `oggetto` | varchar(2000) |  | '' |  |
| `lat` | decimal(10,7) | sì | NULL |  |
| `lon` | decimal(10,7) | sì | NULL |  |
| `data_rif` | date | sì | NULL |  |
| `data_consegna` | date | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `totale` | decimal(14,2) | sì | NULL |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `confermato_il` | datetime | sì | NULL |  |
| `confermato_da` | varchar(60) |  | '' |  |
| `prestazione_id` | int(11) | sì | NULL | → `str_prestazioni.id` |
| `sal_numero` | int(11) | sì | NULL |  |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `pag_richiesto` | datetime | sì | NULL |  |
| `pag_richiesto_da` | varchar(60) |  | '' |  |
| `pagato_il` | date | sì | NULL |  |
| `pagato_da` | varchar(60) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `alloggio_id` | int(11) | sì | NULL | → `str_alloggi.id` |
| `odl_id` | int(11) | sì | NULL | → `str_odl.id` |
| `evento_id` | int(11) | sì | NULL | → `str_eventi.id` |
| `ora_conferma` | time | sì | NULL |  |
| `storno_di_id` | int(11) | sì | NULL | → `md_teste.id` |

Univoci: `(azienda_id, tipo_id, anno, numero, revisione)`

Relazioni: `alloggio_id` → `str_alloggi` (vincolo FK, alla cancellazione: restrict); `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: set null); `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `caposquadra_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `causale_id` → `md_causali` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: set null); `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: set null); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `odl_id` → `str_odl` (vincolo FK, alla cancellazione: set null); `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: set null); `rda_id` → `rda` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: set null); `storno_di_id` → `md_teste` (vincolo FK, alla cancellazione: restrict); `tipo_id` → `md_tipi` (vincolo FK, alla cancellazione: restrict)

### `md_tipi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(10) |  | \\N |  |
| `genere` | varchar(20) |  | 'motore' |  |
| `nome` | varchar(100) |  | \\N |  |
| `ciclo` | varchar(10) |  | \\N |  |
| `fiscale` | enum('','fattura','nota') |  | '' |  |
| `intestatario` | varchar(10) |  | '' |  |
| `causali` | varchar(200) |  | '' |  |
| `valorizzato` | tinyint(1) |  | 0 |  |
| `evadibile_da` | varchar(100) |  | '' |  |
| `evasione_libera` | varchar(100) |  | '' |  |
| `destinazione` | varchar(10) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `ordine` | int(11) |  | 0 |  |
| `note` | varchar(255) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`; `(id, azienda_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `menu_cfg`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `chiave` | varchar(60) |  | \\N |  |
| `etichetta` | varchar(120) |  | '' |  |
| `padre` | varchar(60) | sì | NULL |  |
| `ordine` | int(11) | sì | NULL |  |
| `nascosta` | tinyint(1) |  | 0 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(divisione_id, chiave)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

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
| `caposquadra_id` | int(11) | sì | NULL | → `dipendenti.id` |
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
| `gancio_traino` | tinyint(1) | sì | NULL |  |
| `massa_rimorchiabile` | decimal(10,0) | sì | NULL |  |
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
| `valore_stimato` | decimal(12,2) | sì | NULL |  |
| `valore_acquisto` | decimal(12,2) | sì | NULL |  |
| `quota_amm` | decimal(12,2) | sì | NULL |  |
| `valore_comodato` | decimal(12,2) | sì | NULL |  |
| `telaio` | varchar(60) |  | '' |  |
| `matricola` | varchar(60) |  | '' |  |
| `immatricolazione` | date | sì | NULL |  |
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
| `modello_id` | int(11) | sì | NULL | → `mezzi_modelli.id` |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `ren_noleggi` | tinyint(1) |  | 0 |  |
| `revisione_sospesa` | tinyint(1) |  | 0 |  |
| `revisione_sospesa_motivo` | varchar(255) |  | '' |  |

Univoci: `(id, azienda_id)`; `(azienda_id, codice)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `caposquadra_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `modello_id` → `mezzi_modelli` (vincolo FK, alla cancellazione: set null); `padre_id` → `mezzi` (vincolo FK, alla cancellazione: restrict)

### `mezzi_amm`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `mezzo_id` | int(11) |  | \\N | **PK** → `mezzi.id` |
| `categoria_id` | int(11) | sì | NULL | → `mezzi_classi.id` |
| `possesso_id` | int(11) | sì | NULL | → `mezzi_classi.id` |
| `centro_costo_id` | int(11) | sì | NULL | → `centri_costo.id` |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `categoria_id` → `mezzi_classi` (vincolo FK, alla cancellazione: set null); `centro_costo_id` → `centri_costo` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: cascade); `possesso_id` → `mezzi_classi` (vincolo FK, alla cancellazione: set null)

### `mezzi_classi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `fornitori.azienda_id` |
| `codice` | varchar(12) |  | \\N |  |
| `tipo` | enum('categoria','possesso') |  | \\N |  |
| `descrizione` | varchar(120) |  | \\N |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `proprietario_azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `proprietario_fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `proprietario_per_mezzo` | tinyint(1) |  | 0 |  |
| `manutenzioni_utilizzatore` | tinyint(1) |  | 0 |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `proprietario_azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `proprietario_fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict)

### `mezzi_divisioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `mezzo_id` | int(11) |  | \\N | **PK** → `mezzi.id` |
| `divisione_id` | int(11) |  | \\N | **PK** → `divisioni.id` |

Relazioni: `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: cascade)

### `mezzi_gasolio`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `mezzo_id` | int(11) |  | \\N | **PK** → `mezzi.id` |
| `serbatoio` | decimal(7,1) | sì | NULL |  |
| `unita` | enum('km','ore') |  | 'km' |  |
| `consumo_rif` | decimal(7,2) | sì | NULL |  |
| `accise` | tinyint(1) |  | 0 |  |
| `possesso_dal` | date | sì | NULL |  |
| `possesso_al` | date | sì | NULL |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: cascade)

### `mezzi_modelli`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `nome` | varchar(120) |  | \\N |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, nome)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `nc_fornitori`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) |  | \\N |  |
| `fornitore_id` | int(11) |  | \\N | → `fornitori.id` |
| `origine` | enum('ricevimento','manuale') |  | 'manuale' |  |
| `arrivo_id` | int(11) | sì | NULL | → `mag_arrivi.id` |
| `md_id` | int(11) | sì | NULL | → `md_teste.id` |
| `tipo` | enum('merce','servizio','ritardo','documenti','fattura','altro') |  | 'merce' |  |
| `data` | date |  | \\N |  |
| `descrizione` | text |  | \\N |  |
| `stato` | enum('aperta','comunicata','chiusa') |  | 'aperta' |  |
| `caso` | enum('non_sussiste','riconosciuta','contestata') | sì | NULL |  |
| `caso_nota` | text | sì | NULL |  |
| `caso_il` | datetime | sì | NULL |  |
| `caso_da` | varchar(60) |  | '' |  |
| `pec_id` | int(11) | sì | NULL |  |
| `comunicata_nota` | varchar(1000) |  | '' |  |
| `chiusa_il` | datetime | sì | NULL |  |
| `chiusa_da` | varchar(60) |  | '' |  |
| `chiusa_nota` | varchar(1000) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(arrivo_id)`; `(azienda_id, anno, numero)`

Relazioni: `arrivo_id` → `mag_arrivi` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `md_id` → `md_teste` (vincolo FK, alla cancellazione: set null)

### `nomine`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `tipo_id` | int(11) |  | \\N | → `nomine_tipi.id` |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `esterno_id` | int(11) | sì | NULL | → `org_esterni.id` |
| `ambito` | enum('azienda','area') |  | 'azienda' |  |
| `data_nomina` | date |  | \\N |  |
| `scadenza` | date | sì | NULL |  |
| `cessata_il` | date | sì | NULL |  |
| `note` | varchar(1000) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `esterno_id` → `org_esterni` (vincolo FK, alla cancellazione: restrict); `tipo_id` → `nomine_tipi` (vincolo FK, alla cancellazione: restrict)

### `nomine_aree`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `nomina_id` | int(11) |  | \\N | **PK** → `nomine.id` |
| `area_id` | int(11) |  | \\N | **PK** → `aree.id` |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: restrict); `nomina_id` → `nomine` (vincolo FK, alla cancellazione: cascade)

### `nomine_tipi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(10) |  | \\N |  |
| `nome` | varchar(160) |  | \\N |  |
| `ambito` | enum('azienda','area') |  | 'azienda' |  |
| `durata_mesi` | smallint(6) | sì | NULL |  |
| `ordine` | smallint(6) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `ns_categorie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `codice` | varchar(10) |  | \\N |  |
| `nome` | varchar(80) |  | \\N |  |
| `icona` | varchar(8) |  | '' |  |
| `limite` | decimal(10,2) | sì | NULL |  |
| `limite_per` | enum('spesa','persona','notte','giorno','mese') |  | 'spesa' |  |
| `campi` | set('commensali','ospiti','notti','mezzo','litri','km_mezzo','km_percorsi') |  | '' |  |
| `foto_pagamento` | tinyint(1) |  | 1 |  |
| `tariffa_km` | decimal(6,4) | sì | NULL |  |
| `pdc_id` | int(11) | sì | NULL | → `pdc.id` |
| `voce_spesa_id` | int(11) | sì | NULL | → `voci_spesa.id` |
| `an_vds_id` | int(11) | sì | NULL | → `an_vds.id` |
| `note` | varchar(500) |  | '' |  |
| `ordine` | int(11) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(divisione_id, codice)`

Relazioni: `an_vds_id` → `an_vds` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade); `pdc_id` → `pdc` (vincolo FK, alla cancellazione: set null); `voce_spesa_id` → `voci_spesa` (vincolo FK, alla cancellazione: set null)

### `ns_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `md_riga_id` | int(11) |  | \\N | **PK** → `md_righe.id` |
| `categoria_id` | int(11) |  | \\N | → `ns_categorie.id` |
| `data_spesa` | datetime |  | \\N |  |
| `registrata_il` | datetime |  | \\N |  |
| `origine` | enum('app','gestionale') |  | 'app' |  |
| `metodo` | enum('carta_personale','carta_aziendale','carta_carburante','telepass') |  | \\N |  |
| `documento` | enum('scontrino','fattura','ricevuta') |  | 'scontrino' |  |
| `esercente` | varchar(120) |  | '' |  |
| `piva` | varchar(16) |  | '' |  |
| `numero_doc` | varchar(40) |  | '' |  |
| `importo` | decimal(10,2) |  | \\N |  |
| `commensali` | smallint(6) | sì | NULL |  |
| `ospiti` | varchar(255) |  | '' |  |
| `notti` | smallint(6) | sì | NULL |  |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `litri` | decimal(8,2) | sì | NULL |  |
| `km_mezzo` | int(11) | sì | NULL |  |
| `km_percorsi` | decimal(8,1) | sì | NULL |  |
| `lat` | decimal(10,7) | sì | NULL |  |
| `lon` | decimal(10,7) | sì | NULL |  |
| `precisione` | int(11) | sì | NULL |  |
| `pos_esito` | enum('','coerente','distante','non_verificabile') |  | '' |  |
| `pos_nota` | varchar(255) |  | '' |  |
| `limite` | decimal(10,2) | sì | NULL |  |
| `eccedenza` | decimal(10,2) |  | 0.00 |  |
| `eccedenza_ok` | tinyint(1) |  | 0 |  |
| `avvisi` | varchar(1000) |  | '' |  |
| `esito` | enum('da_verificare','ok','chiarimento','rifiutata') |  | 'da_verificare' |  |
| `esito_nota` | varchar(500) |  | '' |  |
| `esito_il` | datetime | sì | NULL |  |
| `esito_da` | varchar(60) |  | '' |  |
| `risposta` | varchar(500) |  | '' |  |
| `imponibile` | tinyint(1) |  | 0 |  |
| `originale_il` | datetime | sì | NULL |  |
| `originale_da` | varchar(60) |  | '' |  |
| `uuid` | char(36) | sì | NULL |  |

Univoci: `(uuid)`

Relazioni: `categoria_id` → `ns_categorie` (vincolo FK, alla cancellazione: restrict); `md_riga_id` → `md_righe` (vincolo FK, alla cancellazione: cascade); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null)

### `odoo_mig_mappa`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `azienda_id` | int(11) |  | \\N | **PK** → `aziende.id` |
| `tipo` | varchar(12) |  | \\N | **PK** |
| `codice` | varchar(30) |  | \\N | **PK** |
| `decisione` | text | sì | NULL |  |
| `stato` | varchar(12) |  | 'confermata' |  |
| `nota` | varchar(500) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: cascade)

### `odoo_mig_rif`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `db` | varchar(100) |  | \\N | **PK** |
| `tipo` | varchar(16) |  | \\N | **PK** |
| `codice` | varchar(40) |  | \\N | **PK** |
| `odoo_id` | int(11) |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |

### `off_cause`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(120) |  | \\N |  |
| `fermo` | tinyint(1) |  | 0 |  |
| `ordine` | smallint(6) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `off_controlli`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `tipo` | varchar(10) |  | \\N |  |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(120) |  | \\N |  |
| `obbligatorio` | tinyint(1) |  | 0 |  |
| `ordine` | smallint(6) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, tipo, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `off_interventi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `prestazione_id` | int(11) |  | \\N | **PK** → `str_prestazioni.id` |
| `odl_id` | int(11) |  | \\N | → `off_odl.id` |

Relazioni: `odl_id` → `off_odl` (vincolo FK, alla cancellazione: restrict); `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: cascade)

### `off_int_lavorazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `prestazione_id` | int(11) |  | \\N | → `str_prestazioni.id` |
| `lavorazione_id` | int(11) |  | \\N | → `off_lavorazioni.id` |
| `ore` | decimal(6,2) | sì | NULL |  |
| `note` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(prestazione_id, lavorazione_id)`

Relazioni: `lavorazione_id` → `off_lavorazioni` (vincolo FK, alla cancellazione: restrict); `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: cascade)

### `off_lavorazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `gruppo` | varchar(80) |  | '' |  |
| `nome` | varchar(200) |  | \\N |  |
| `ore_standard` | decimal(6,2) | sì | NULL |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `off_lav_categorie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `lavorazione_id` | int(11) |  | \\N | **PK** → `off_lavorazioni.id` |
| `categoria_id` | int(11) |  | \\N | **PK** → `mezzi_classi.id` |

Relazioni: `categoria_id` → `mezzi_classi` (vincolo FK, alla cancellazione: restrict); `lavorazione_id` → `off_lavorazioni` (vincolo FK, alla cancellazione: cascade)

### `off_letture`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `mezzi.azienda_id` |
| `mezzo_id` | int(11) |  | \\N | → `mezzi.id` |
| `letto_il` | datetime |  | \\N |  |
| `km` | decimal(10,1) | sì | NULL |  |
| `ore` | decimal(9,1) | sì | NULL |  |
| `fonte` | varchar(16) |  | 'manuale' |  |
| `sostituzione` | tinyint(1) |  | 0 |  |
| `note` | varchar(500) |  | '' |  |
| `annullata_il` | datetime | sì | NULL |  |
| `annullata_da` | varchar(60) |  | '' |  |
| `motivo_annullo` | varchar(255) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `testa_id` | int(11) | sì | NULL | → `md_teste.id` |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `mezzi` (vincolo FK, alla cancellazione: restrict); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: restrict); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

### `off_mezzi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `mezzo_id` | int(11) |  | \\N | **PK** → `mezzi.id` |
| `garanzia_km` | int(11) | sì | NULL |  |
| `garanzia_ore` | int(11) | sì | NULL |  |
| `garanzia_officina_id` | int(11) | sì | NULL | → `off_officine.id` |
| `proprietario_fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `note` | varchar(500) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `garanzia_officina_id` → `off_officine` (vincolo FK, alla cancellazione: restrict); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: restrict); `proprietario_fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict)

### `off_motivi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(120) |  | \\N |  |
| `ordine` | smallint(6) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `off_odl`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `mezzo_id` | int(11) |  | \\N | → `mezzi.id` |
| `officina_id` | int(11) |  | \\N | → `off_officine.id` |
| `causa_id` | int(11) |  | \\N | → `off_cause.id` |
| `fermo` | tinyint(1) |  | 0 |  |
| `motivo_esterna` | varchar(255) |  | '' |  |

Univoci: `(testa_id)`

Relazioni: `causa_id` → `off_cause` (vincolo FK, alla cancellazione: restrict); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: restrict); `officina_id` → `off_officine` (vincolo FK, alla cancellazione: restrict); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

### `off_odl_eventi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `odl_id` | int(11) |  | \\N | → `off_odl.id` |
| `stato` | varchar(12) |  | \\N |  |
| `nota` | varchar(500) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `odl_id` → `off_odl` (vincolo FK, alla cancellazione: cascade)

### `off_odl_lavorazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `odl_id` | int(11) |  | \\N | → `off_odl.id` |
| `lavorazione_id` | int(11) |  | \\N | → `off_lavorazioni.id` |
| `ore_budget` | decimal(6,2) |  | \\N |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(odl_id, lavorazione_id)`

Relazioni: `lavorazione_id` → `off_lavorazioni` (vincolo FK, alla cancellazione: restrict); `odl_id` → `off_odl` (vincolo FK, alla cancellazione: cascade)

### `off_odl_ritiro`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `odl_id` | int(11) |  | \\N | → `off_odl.id` |
| `data` | date |  | \\N |  |
| `motivo` | varchar(255) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `odl_id` → `off_odl` (vincolo FK, alla cancellazione: cascade)

### `off_odl_scostamenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `odl_id` | int(11) |  | \\N | → `off_odl.id` |
| `lavorazione_id` | int(11) |  | \\N | → `off_lavorazioni.id` |
| `motivo_id` | int(11) |  | \\N | → `off_motivi.id` |
| `nota` | varchar(255) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(odl_id, lavorazione_id)`

Relazioni: `lavorazione_id` → `off_lavorazioni` (vincolo FK, alla cancellazione: restrict); `motivo_id` → `off_motivi` (vincolo FK, alla cancellazione: restrict); `odl_id` → `off_odl` (vincolo FK, alla cancellazione: cascade)

### `off_officine`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `str_magazzini.azienda_id` |
| `tipo` | varchar(10) |  | \\N |  |
| `nome` | varchar(120) |  | \\N |  |
| `magazzino_id` | int(11) | sì | NULL | → `str_magazzini.id` |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `indirizzo` | varchar(200) |  | '' |  |
| `latitudine` | decimal(9,6) | sì | NULL |  |
| `longitudine` | decimal(9,6) | sì | NULL |  |
| `raggio_m` | int(11) |  | \\N |  |
| `note` | varchar(500) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `centro_costo_id` | int(11) | sì | NULL | → `centri_costo.id` |

Univoci: `(cantiere_id)`; `(id, azienda_id)`; `(magazzino_id)`; `(azienda_id, nome)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `str_magazzini` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `centro_costo_id` → `centri_costo` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `magazzino_id` → `str_magazzini` (vincolo FK, alla cancellazione: restrict)

### `off_passaggi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `odl_id` | int(11) |  | \\N | → `off_odl.id` |
| `tipo` | varchar(10) |  | \\N |  |
| `ora` | time | sì | NULL |  |
| `autista_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `persona_officina` | varchar(120) |  | '' |  |
| `carburante` | tinyint(4) | sì | NULL |  |
| `esito` | varchar(6) |  | '' |  |
| `fonte` | varchar(10) |  | 'gestionale' |  |
| `tel_lat` | decimal(9,6) | sì | NULL |  |
| `tel_lon` | decimal(9,6) | sì | NULL |  |
| `tel_precisione` | int(11) | sì | NULL |  |
| `mz_lat` | decimal(9,6) | sì | NULL |  |
| `mz_lon` | decimal(9,6) | sì | NULL |  |
| `mz_fix` | datetime | sì | NULL |  |
| `motivo_annullo` | varchar(255) |  | '' |  |

Univoci: `(testa_id)`

Relazioni: `autista_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `odl_id` → `off_odl` (vincolo FK, alla cancellazione: restrict); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: restrict)

### `off_pass_dotazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `passaggio_id` | int(11) |  | \\N | **PK** → `off_passaggi.id` |
| `controllo_id` | int(11) |  | \\N | **PK** → `off_controlli.id` |
| `presente` | tinyint(1) |  | \\N |  |

Relazioni: `controllo_id` → `off_controlli` (vincolo FK, alla cancellazione: restrict); `passaggio_id` → `off_passaggi` (vincolo FK, alla cancellazione: restrict)

### `off_pass_foto`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `allegato_id` | int(11) |  | \\N | **PK** → `allegati.id` |
| `controllo_id` | int(11) |  | \\N | → `off_controlli.id` |

Relazioni: `allegato_id` → `allegati` (vincolo FK, alla cancellazione: cascade); `controllo_id` → `off_controlli` (vincolo FK, alla cancellazione: restrict)

### `off_rda_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `riga_id` | int(11) |  | \\N | **PK** → `md_righe.id` |
| `lavorazione_id` | int(11) |  | \\N | → `off_lavorazioni.id` |

Relazioni: `lavorazione_id` → `off_lavorazioni` (vincolo FK, alla cancellazione: restrict); `riga_id` → `md_righe` (vincolo FK, alla cancellazione: cascade)

### `off_solleciti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `passo` | varchar(24) |  | \\N |  |
| `livello` | tinyint(4) |  | \\N |  |
| `giorni` | smallint(6) |  | \\N |  |
| `canale` | varchar(10) |  | 'gestionale' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, passo, livello)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `off_solleciti_invii`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `odl_id` | int(11) |  | \\N | → `off_odl.id` |
| `passo` | varchar(24) |  | \\N |  |
| `livello` | tinyint(4) |  | \\N |  |
| `riferimento` | varchar(40) |  | \\N |  |
| `inviato` | datetime |  | \\N |  |
| `destinatari` | smallint(6) |  | 0 |  |

Univoci: `(odl_id, passo, livello, riferimento)`

Relazioni: `odl_id` → `off_odl` (vincolo FK, alla cancellazione: restrict)

### `off_sollecito_ruoli`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `sollecito_id` | int(11) |  | \\N | **PK** → `off_solleciti.id` |
| `ruolo` | varchar(30) |  | \\N | **PK** |

Relazioni: `sollecito_id` → `off_solleciti` (vincolo FK, alla cancellazione: cascade)

### `ol_attribuzioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `movimento_id` | int(11) |  | \\N | → `ol_movimenti.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `vds_id` | int(11) | sì | NULL | → `an_vds.id` |
| `cdc_id` | int(11) | sì | NULL | → `an_cdc.id` |
| `importo` | decimal(14,2) |  | \\N |  |
| `origine` | enum('manuale','conto','fornitore','testo') |  | 'manuale' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(120) |  | \\N |  |
| `sostituita_il` | datetime | sì | NULL |  |
| `sostituita_da` | varchar(120) |  | '' |  |

Relazioni: `cdc_id` → `an_cdc` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: restrict); `movimento_id` → `ol_movimenti` (vincolo FK, alla cancellazione: restrict); `vds_id` → `an_vds` (vincolo FK, alla cancellazione: restrict)

### `ol_doc`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `db` | varchar(100) |  | \\N |  |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `verso` | varchar(8) |  | \\N |  |
| `odoo_id` | int(11) | sì | NULL |  |
| `proforma_id` | int(11) | sì | NULL |  |
| `numero` | varchar(64) |  | '' |  |
| `data` | date | sì | NULL |  |
| `stato` | varchar(12) |  | '' |  |
| `pag_stato` | varchar(20) |  | '' |  |
| `sdi_stato` | varchar(40) |  | '' |  |
| `imponibile` | decimal(14,2) | sì | NULL |  |
| `totale` | decimal(14,2) | sì | NULL |  |
| `residuo` | decimal(14,2) | sì | NULL |  |
| `inviato` | datetime |  | \\N |  |
| `inviato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `errore` | varchar(500) |  | '' |  |

Univoci: `(db, testa_id)`

Relazioni: `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

### `ol_movimenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `db` | varchar(100) |  | \\N |  |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `odoo_line_id` | int(11) |  | \\N |  |
| `odoo_move_id` | int(11) |  | \\N |  |
| `registrazione` | varchar(80) |  | '' |  |
| `tipo_odoo` | varchar(20) |  | '' |  |
| `data` | date |  | \\N |  |
| `stato_odoo` | varchar(12) |  | 'posted' |  |
| `partner_odoo_id` | int(11) | sì | NULL |  |
| `partner` | varchar(200) |  | '' |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `cliente_id` | int(11) | sì | NULL | → `clienti.id` |
| `conto_odoo_id` | int(11) |  | \\N |  |
| `conto` | varchar(160) |  | '' |  |
| `pdc_id` | int(11) | sì | NULL | → `pdc.id` |
| `descrizione` | varchar(255) |  | '' |  |
| `riferimento` | varchar(120) |  | '' |  |
| `natura` | enum('costo','ricavo') |  | \\N |  |
| `importo` | decimal(14,2) |  | \\N |  |
| `stato` | enum('da_attribuire','attribuito','da_rivedere','escluso') |  | 'da_attribuire' |  |
| `nota` | varchar(500) |  | '' |  |
| `arrivato` | datetime |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(120) |  | '' |  |

Univoci: `(db, odoo_line_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: restrict); `pdc_id` → `pdc` (vincolo FK, alla cancellazione: restrict)

### `ol_orfani`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `db` | varchar(100) |  | \\N | **PK** |
| `odoo_id` | int(11) |  | \\N | **PK** |
| `azienda_id` | int(11) | sì | NULL | → `aziende` (logica) |
| `tipo` | varchar(12) |  | \\N |  |
| `numero` | varchar(64) |  | '' |  |
| `data` | date | sì | NULL |  |
| `partner` | varchar(200) |  | '' |  |
| `piva` | varchar(32) |  | '' |  |
| `totale` | decimal(14,2) | sì | NULL |  |
| `residuo` | decimal(14,2) | sì | NULL |  |
| `sdi_stato` | varchar(40) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |

Relazioni: `azienda_id` → `aziende` (relazione logica (gestita dal programma))

### `ol_pagamenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `db` | varchar(100) |  | \\N |  |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `odoo_partial_id` | int(11) |  | \\N |  |
| `data` | date | sì | NULL |  |
| `importo` | decimal(14,2) |  | \\N |  |
| `documento` | varchar(120) |  | '' |  |
| `giornale` | varchar(80) |  | '' |  |

Univoci: `(db, odoo_partial_id)`

Relazioni: `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

### `ol_pn_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `db` | varchar(100) |  | \\N |  |
| `md_riga_id` | int(11) |  | \\N | → `md_righe.id` |
| `pn_id` | int(11) |  | \\N | → `ol_prima_nota.id` |
| `odoo_line_id` | int(11) | sì | NULL |  |
| `valida` | tinyint(4) | sì | 1 |  |

Univoci: `(db, md_riga_id, valida)`

Relazioni: `md_riga_id` → `md_righe` (vincolo FK, alla cancellazione: restrict); `pn_id` → `ol_prima_nota` (vincolo FK, alla cancellazione: restrict)

### `ol_prima_nota`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `db` | varchar(100) |  | \\N |  |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `genere` | enum('note_spese') |  | \\N |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `anno` | smallint(6) |  | \\N |  |
| `mese` | tinyint(4) |  | \\N |  |
| `odoo_move_id` | int(11) | sì | NULL |  |
| `numero` | varchar(80) |  | '' |  |
| `stato` | varchar(12) |  | '' |  |
| `totale` | decimal(14,2) |  | \\N |  |
| `inviato` | datetime |  | \\N |  |
| `inviato_da` | varchar(120) |  | \\N |  |
| `aggiornato` | datetime | sì | NULL |  |
| `errore` | varchar(500) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict)

### `ol_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `db` | varchar(100) |  | \\N | **PK** |
| `riga_id` | int(11) |  | \\N | **PK** → `md_righe.id` |
| `odoo_line_id` | int(11) |  | \\N |  |

Relazioni: `riga_id` → `md_righe` (vincolo FK, alla cancellazione: cascade)

### `ol_scadenze`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `db` | varchar(100) |  | \\N |  |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `odoo_line_id` | int(11) |  | \\N |  |
| `scadenza` | date | sì | NULL |  |
| `importo` | decimal(14,2) |  | \\N |  |
| `residuo` | decimal(14,2) |  | \\N |  |

Univoci: `(db, odoo_line_id)`

Relazioni: `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

### `ore_registro`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) | sì | NULL | → `divisioni.id` |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `data` | date |  | \\N |  |
| `ore` | decimal(6,2) | sì | NULL |  |
| `codice` | varchar(10) |  | '' |  |
| `valore` | varchar(16) |  | '' |  |
| `origine` | enum('rilevazione','prestazione') |  | \\N |  |
| `riga` | varchar(12) | sì | NULL |  |
| `prest_riga_id` | int(11) | sì | NULL | → `str_prest_righe.id` |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(cantiere_id, riga, data)`; `(prest_riga_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: set null); `prest_riga_id` → `str_prest_righe` (vincolo FK, alla cancellazione: cascade)

### `org_esterni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `nominativo` | varchar(160) |  | \\N |  |
| `qualifica` | varchar(120) |  | '' |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `email` | varchar(160) |  | '' |  |
| `telefono` | varchar(40) |  | '' |  |
| `note` | varchar(500) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: set null)

### `org_nodi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `schema_id` | int(11) |  | \\N | → `org_schemi.id` |
| `padre_id` | int(11) | sì | NULL | → `org_nodi.id` |
| `tipo` | enum('ufficio','ruolo') |  | 'ufficio' |  |
| `nome` | varchar(160) |  | \\N |  |
| `descrizione` | varchar(500) |  | '' |  |
| `nomina_tipo_id` | int(11) | sì | NULL | → `nomine_tipi.id` |
| `ordine` | smallint(6) |  | 0 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `nomina_tipo_id` → `nomine_tipi` (vincolo FK, alla cancellazione: restrict); `padre_id` → `org_nodi` (vincolo FK, alla cancellazione: cascade); `schema_id` → `org_schemi` (vincolo FK, alla cancellazione: cascade)

### `org_nodi_persone`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `nodo_id` | int(11) |  | \\N | → `org_nodi.id` |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `esterno_id` | int(11) | sì | NULL | → `org_esterni.id` |
| `responsabile` | tinyint(1) |  | 0 |  |
| `mansione` | varchar(120) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(nodo_id, dipendente_id)`; `(nodo_id, esterno_id)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `esterno_id` → `org_esterni` (vincolo FK, alla cancellazione: restrict); `nodo_id` → `org_nodi` (vincolo FK, alla cancellazione: cascade)

### `org_schemi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `tipo` | enum('aziendale','sicurezza') |  | \\N |  |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `nome` | varchar(160) |  | \\N |  |
| `note` | varchar(1000) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, tipo, area_id)`

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `pagamenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `modalita` | varchar(4) |  | '' |  |
| `condizioni` | varchar(4) |  | '' |  |
| `decorrenza` | char(1) |  | 'D' |  |
| `rate` | tinyint(4) |  | 1 |  |
| `giorni_prima` | smallint(6) |  | 0 |  |
| `giorni_tra` | smallint(6) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`; `(id, azienda_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `pdc`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `natura` | char(1) |  | '' |  |
| `livello` | tinyint(4) |  | 1 |  |
| `padre_id` | int(11) | sì | NULL | → `pdc.id` |
| `voce_spesa_id` | int(11) | sì | NULL | → `voci_spesa.id` |
| `analitica` | tinyint(1) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`; `(id, azienda_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `padre_id` → `pdc` (vincolo FK, alla cancellazione: set null); `voce_spesa_id` → `voci_spesa` (vincolo FK, alla cancellazione: set null)

### `pec_caselle`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `indirizzo` | varchar(150) |  | '' |  |
| `utente` | varchar(150) |  | '' |  |
| `password` | text | sì | NULL |  |
| `imap_host` | varchar(120) |  | '' |  |
| `imap_porta` | smallint(6) |  | 993 |  |
| `smtp_host` | varchar(120) |  | '' |  |
| `smtp_porta` | smallint(6) |  | 465 |  |
| `smtp_sicurezza` | varchar(4) |  | 'ssl' |  |
| `cartella_in` | varchar(100) |  | 'INBOX' |  |
| `cartella_out` | varchar(100) |  | '' |  |
| `dal` | date | sì | NULL |  |
| `attiva` | tinyint(1) |  | 0 |  |
| `stato` | text | sì | NULL |  |
| `ultimo` | datetime | sì | NULL |  |
| `esito` | varchar(500) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `pec_collegamenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `pec_id` | int(11) |  | \\N | **PK** → `pec_messaggi.id` |
| `tipo` | varchar(15) |  | \\N | **PK** |
| `ref_id` | int(11) |  | \\N | **PK** |

Relazioni: `pec_id` → `pec_messaggi` (vincolo FK, alla cancellazione: cascade)

### `pec_destinatari`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `pec_id` | int(11) |  | \\N | **PK** → `pec_messaggi.id` |
| `utente_id` | int(11) |  | \\N | **PK** → `utenti.id` |
| `monitora` | tinyint(1) |  | 0 |  |
| `riscontro_entro` | date | sì | NULL |  |
| `letta_il` | datetime | sì | NULL |  |
| `riscontro_il` | datetime | sì | NULL |  |
| `riscontro_nota` | varchar(500) |  | '' |  |

Relazioni: `pec_id` → `pec_messaggi` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

### `pec_eventi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `pec_id` | int(11) |  | \\N | → `pec_messaggi.id` |
| `quando` | datetime |  | current_timestamp() |  |
| `utente` | varchar(60) |  | '' |  |
| `azione` | varchar(30) |  | \\N |  |
| `nota` | varchar(500) |  | '' |  |

Relazioni: `pec_id` → `pec_messaggi` (vincolo FK, alla cancellazione: cascade)

### `pec_messaggi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `casella_id` | int(11) |  | \\N | → `pec_caselle.id` |
| `verso` | char(1) |  | \\N |  |
| `tipo` | varchar(30) |  | 'pec' |  |
| `padre_id` | int(11) | sì | NULL | → `pec_messaggi.id` |
| `risposta_a_id` | int(11) | sì | NULL | → `pec_messaggi.id` |
| `anno` | smallint(6) | sì | NULL |  |
| `numero` | int(11) | sì | NULL |  |
| `message_id` | varchar(250) |  | '' |  |
| `rif_message_id` | varchar(250) |  | '' |  |
| `cartella` | varchar(100) |  | '' |  |
| `uidvalidity` | bigint(20) | sì | NULL |  |
| `uid` | bigint(20) | sì | NULL |  |
| `data` | datetime |  | \\N |  |
| `mittente` | varchar(250) |  | '' |  |
| `mittente_nome` | varchar(250) |  | '' |  |
| `destinatari` | text | sì | NULL |  |
| `cc` | text | sì | NULL |  |
| `oggetto` | varchar(500) |  | '' |  |
| `testo` | mediumtext | sì | NULL |  |
| `allegati` | text | sì | NULL |  |
| `dimensione` | int(11) |  | 0 |  |
| `impronta` | char(64) |  | '' |  |
| `stato` | varchar(15) |  | 'da_smistare' |  |
| `consegna` | varchar(15) |  | '' |  |
| `cons_stato` | varchar(15) |  | '' |  |
| `cons_id` | varchar(120) |  | '' |  |
| `cons_il` | datetime | sì | NULL |  |
| `cons_esito` | varchar(500) |  | '' |  |
| `ufficio_nodo_id` | int(11) | sì | NULL | → `org_nodi.id` |
| `note` | text | sì | NULL |  |
| `smistata_da` | varchar(60) |  | '' |  |
| `smistata_il` | datetime | sì | NULL |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, verso, anno, numero)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `casella_id` → `pec_caselle` (vincolo FK, alla cancellazione: restrict); `padre_id` → `pec_messaggi` (vincolo FK, alla cancellazione: set null); `risposta_a_id` → `pec_messaggi` (vincolo FK, alla cancellazione: set null); `ufficio_nodo_id` → `org_nodi` (vincolo FK, alla cancellazione: set null)

### `pec_richieste`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `pec_id` | int(11) |  | \\N | → `pec_messaggi.id` |
| `utente_id` | int(11) |  | \\N | → `utenti.id` |
| `testo` | text | sì | NULL |  |
| `stato` | varchar(10) |  | 'aperta' |  |
| `risposta_id` | int(11) | sì | NULL | → `pec_messaggi.id` |
| `creato` | datetime |  | current_timestamp() |  |
| `evasa_il` | datetime | sì | NULL |  |

Relazioni: `pec_id` → `pec_messaggi` (vincolo FK, alla cancellazione: cascade); `risposta_id` → `pec_messaggi` (vincolo FK, alla cancellazione: set null); `utente_id` → `utenti` (vincolo FK, alla cancellazione: restrict)

### `pers_ferie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `passo` | tinyint(4) |  | 1 |  |

Univoci: `(testa_id)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

### `pers_ferie_eventi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `ferie_id` | int(11) |  | \\N | → `pers_ferie.id` |
| `quando` | datetime |  | \\N |  |
| `utente` | varchar(60) |  | \\N |  |
| `azione` | enum('richiesta','rettifica','approva','rifiuta','annulla') |  | \\N |  |
| `passo` | tinyint(4) |  | 0 |  |
| `note` | varchar(500) |  | '' |  |
| `giorni` | mediumtext | sì | NULL |  |

Relazioni: `ferie_id` → `pers_ferie` (vincolo FK, alla cancellazione: cascade)

### `pers_ferie_giorni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `ferie_id` | int(11) |  | \\N | **PK** → `pers_ferie.id` |
| `data` | date |  | \\N | **PK** |
| `tipo` | enum('ferie','permesso') |  | \\N | **PK** |
| `ore` | decimal(4,2) | sì | NULL |  |

Relazioni: `ferie_id` → `pers_ferie` (vincolo FK, alla cancellazione: cascade)

### `prj_corse`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `archivio` | varchar(30) |  | \\N |  |
| `tipo` | varchar(12) |  | \\N |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `durata` | decimal(8,1) | sì | NULL |  |
| `riepilogo` | text | sì | NULL |  |
| `esito` | varchar(20) |  | 'ok' |  |
| `messaggio` | varchar(1000) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `prj_corse_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `corsa_id` | int(11) |  | \\N | → `prj_corse.id` |
| `oggetto` | varchar(20) |  | \\N |  |
| `codice` | varchar(40) |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `azione` | varchar(12) |  | \\N |  |
| `dettaglio` | text | sì | NULL |  |
| `motivo` | varchar(500) |  | '' |  |

Relazioni: `corsa_id` → `prj_corse` (vincolo FK, alla cancellazione: cascade)

### `prj_rec`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `tabella` | varchar(60) |  | \\N | **PK** |
| `chiave` | varchar(190) |  | \\N | **PK** |
| `hash` | char(40) |  | \\N |  |
| `dati` | mediumtext |  | \\N |  |
| `creato` | datetime |  | current_timestamp() |  |
| `aggiornato` | datetime |  | \\N |  |
| `eliminato` | datetime | sì | NULL |  |

### `prj_sync_anomalie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `quando` | datetime |  | \\N |  |
| `tipo` | varchar(30) |  | \\N |  |
| `livello` | varchar(10) |  | 'avviso' |  |
| `run_id` | int(11) | sì | NULL |  |
| `agente` | varchar(80) |  | '' |  |
| `tabella` | varchar(60) |  | '' |  |
| `messaggio` | varchar(1000) |  | '' |  |
| `chiave` | varchar(120) | sì | NULL |  |
| `vista_da` | varchar(60) |  | '' |  |
| `vista_il` | datetime | sì | NULL |  |

Univoci: `(chiave)`

### `prj_sync_det`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `run_id` | int(11) |  | \\N | → `prj_sync_log.id` |
| `tabella` | varchar(60) |  | \\N |  |
| `letti` | int(11) |  | 0 |  |
| `nuovi` | int(11) |  | 0 |  |
| `cambiati` | int(11) |  | 0 |  |
| `eliminati` | int(11) |  | 0 |  |
| `righe_copia` | int(11) |  | 0 |  |
| `durata` | decimal(9,1) | sì | NULL |  |
| `esito` | varchar(12) |  | 'ok' |  |
| `messaggio` | varchar(1000) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |

Relazioni: `run_id` → `prj_sync_log` (vincolo FK, alla cancellazione: cascade)

### `prj_sync_log`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `inizio` | datetime |  | \\N |  |
| `fine` | datetime | sì | NULL |  |
| `agente` | varchar(80) |  | '' |  |
| `versione` | varchar(20) |  | '' |  |
| `ip` | varchar(45) |  | '' |  |
| `tabelle` | int(11) |  | 0 |  |
| `nuovi` | int(11) |  | 0 |  |
| `cambiati` | int(11) |  | 0 |  |
| `eliminati` | int(11) |  | 0 |  |
| `esito` | varchar(20) |  | 'in corso' |  |
| `messaggio` | text | sì | NULL |  |
| `origine` | varchar(20) |  | '' |  |
| `richiesto_da` | varchar(60) |  | '' |  |
| `letti` | int(11) |  | 0 |  |
| `anomalie` | int(11) |  | 0 |  |
| `registro` | text | sì | NULL |  |

### `prj_sync_tab`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `tabella` | varchar(60) |  | \\N | **PK** |
| `file` | varchar(80) |  | '' |  |
| `attiva` | tinyint(1) |  | 0 |  |
| `chiave` | varchar(200) |  | '' |  |
| `chiave_usata` | varchar(200) |  | '' |  |
| `dimensione` | bigint(20) |  | 0 |  |
| `modificato` | datetime | sì | NULL |  |
| `righe_project` | int(11) |  | 0 |  |
| `righe` | int(11) |  | 0 |  |
| `campi` | text | sì | NULL |  |
| `visto` | datetime | sì | NULL |  |
| `sincronizzato` | datetime | sì | NULL |  |
| `errore` | varchar(500) |  | '' |  |
| `note` | varchar(255) |  | '' |  |

### `rda_modifiche`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rda_id` | int(11) |  | \\N | → `rda.id` |
| `evento_id` | int(11) | sì | NULL | → `rda_eventi.id` |
| `ts` | datetime |  | \\N |  |
| `utente_id` | int(11) | sì | NULL | → `utenti.id` |
| `tipo` | varchar(12) |  | \\N |  |
| `riga_id` | int(11) | sì | NULL |  |
| `oggetto` | varchar(255) |  | \\N |  |
| `dettaglio` | varchar(1000) |  | '' |  |
| `vista_il` | datetime | sì | NULL |  |
| `vista_da` | int(11) | sì | NULL | → `utenti.id` |

Relazioni: `evento_id` → `rda_eventi` (vincolo FK, alla cancellazione: set null); `rda_id` → `rda` (vincolo FK, alla cancellazione: cascade); `utente_id` → `utenti` (vincolo FK, alla cancellazione: set null); `vista_da` → `utenti` (vincolo FK, alla cancellazione: set null)

### `rec_autisti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `nome` | varchar(120) |  | '' |  |
| `unitcode` | varchar(40) |  | '' |  |
| `tipo` | varchar(20) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `manuale` | tinyint(1) |  | 0 |  |
| `visto` | datetime | sì | NULL |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null)

### `rec_mezzi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `servizio_id` | int(11) |  | \\N | **PK** |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `flotta_id` | int(11) | sì | NULL |  |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `abbinato_manuale` | tinyint(1) |  | 0 |  |
| `targa` | varchar(30) |  | '' |  |
| `nickname` | varchar(120) |  | '' |  |
| `tipologia` | varchar(60) |  | '' |  |
| `marca` | varchar(60) |  | '' |  |
| `modello` | varchar(80) |  | '' |  |
| `telaio` | varchar(40) |  | '' |  |
| `imei` | varchar(30) |  | '' |  |
| `km_totali` | decimal(12,2) | sì | NULL |  |
| `ore_totali` | int(11) | sì | NULL |  |
| `lat` | decimal(10,7) | sì | NULL |  |
| `lon` | decimal(10,7) | sì | NULL |  |
| `velocita` | smallint(6) | sì | NULL |  |
| `chiave` | varchar(5) |  | '' |  |
| `indirizzo` | varchar(255) |  | '' |  |
| `fix_gps` | datetime | sì | NULL |  |
| `messaggio` | varchar(80) |  | '' |  |
| `guasto` | tinyint(1) |  | 0 |  |
| `lista_guasti` | varchar(255) |  | '' |  |
| `tensione` | decimal(6,2) | sì | NULL |  |
| `batteria` | smallint(6) | sì | NULL |  |
| `autista_id` | int(11) | sì | NULL |  |
| `autista_nome` | varchar(120) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `elaborato_fino` | datetime | sì | NULL |  |
| `trip` | text | sì | NULL |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null)

### `rec_presenze`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `squadra_id` | int(11) |  | \\N | **PK** → `str_prog_squadre.id` |
| `mezzo_id` | int(11) |  | \\N | **PK** → `mezzi.id` |
| `data` | date |  | \\N |  |
| `arrivo` | datetime | sì | NULL |  |
| `partenza` | datetime | sì | NULL |  |
| `minuti` | int(11) |  | 0 |  |
| `dist_min` | int(11) |  | 999999 |  |
| `aggiornato` | datetime | sì | NULL |  |

Relazioni: `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: cascade); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `ris_categorie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `codice` | varchar(20) |  | \\N | **PK** |
| `nome` | varchar(120) |  | \\N |  |
| `ordine` | smallint(6) |  | 0 |  |
| `attiva` | tinyint(1) |  | 1 |  |

### `ris_iscrizioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `riserva_id` | int(11) |  | \\N | → `ris_riserve.id` |
| `data` | date |  | \\N |  |
| `atto` | varchar(16) |  | \\N |  |
| `evento_id` | int(11) | sì | NULL | → `flu_eventi.id` |
| `importo` | decimal(14,2) |  | \\N |  |
| `da_esplicare` | tinyint(1) |  | 0 |  |
| `esplicata_il` | date | sì | NULL |  |
| `arc_posizione_id` | int(11) | sì | NULL | → `arc_posizioni.id` |
| `nota` | varchar(500) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `arc_posizione_id` → `arc_posizioni` (vincolo FK, alla cancellazione: set null); `evento_id` → `flu_eventi` (vincolo FK, alla cancellazione: set null); `riserva_id` → `ris_riserve` (vincolo FK, alla cancellazione: cascade)

### `ris_riserve`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `numero` | smallint(6) |  | \\N |  |
| `categoria` | varchar(20) |  | \\N | → `ris_categorie.codice` |
| `fatto_data` | date |  | \\N |  |
| `fatto` | varchar(2000) |  | \\N |  |
| `evento_id` | int(11) | sì | NULL | → `flu_eventi.id` |
| `esito` | varchar(16) | sì | NULL |  |
| `esito_data` | date | sì | NULL |  |
| `importo_riconosciuto` | decimal(14,2) | sì | NULL |  |
| `note` | varchar(1000) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: cascade); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: cascade); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: cascade); `categoria` → `ris_categorie` (vincolo FK, alla cancellazione: restrict); `evento_id` → `flu_eventi` (vincolo FK, alla cancellazione: set null)

### `ris_scarti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `evento_id` | int(11) |  | \\N | **PK** → `flu_eventi.id` |
| `motivo` | varchar(300) |  | '' |  |
| `chi` | varchar(60) |  | '' |  |
| `quando` | datetime |  | \\N |  |

Relazioni: `evento_id` → `flu_eventi` (vincolo FK, alla cancellazione: cascade)

### `sessioni_web`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | char(32) |  | \\N | **PK** |
| `utente_id` | int(11) |  | \\N | → `utenti.id` |
| `ip` | varchar(45) |  | '' |  |
| `agente` | varchar(200) |  | '' |  |
| `inizio` | datetime |  | \\N |  |
| `ultimo` | datetime |  | \\N |  |

Relazioni: `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

### `soa_attestazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `numero` | varchar(30) |  | \\N |  |
| `sostituisce` | varchar(30) |  | '' |  |
| `societa_soa` | varchar(160) |  | '' |  |
| `rilascio_originaria` | date | sì | NULL |  |
| `rilascio` | date |  | \\N |  |
| `scadenza_triennale` | date | sì | NULL |  |
| `verifica_triennale` | date | sì | NULL |  |
| `scadenza_quinquennale` | date | sì | NULL |  |
| `certificazione` | varchar(255) |  | '' |  |
| `certificazione_scadenza` | date | sì | NULL |  |
| `consorzio` | varchar(255) |  | '' |  |
| `note` | varchar(1000) |  | '' |  |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, numero)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: cascade)

### `soa_att_categorie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `attestazione_id` | int(11) |  | \\N | **PK** → `soa_attestazioni.id` |
| `soa` | varchar(8) |  | \\N | **PK** → `soa_categorie.codice` |
| `classifica` | varchar(8) |  | \\N | → `soa_classifiche.classifica` |

Relazioni: `attestazione_id` → `soa_attestazioni` (vincolo FK, alla cancellazione: cascade); `classifica` → `soa_classifiche` (vincolo FK, alla cancellazione: restrict); `soa` → `soa_categorie` (vincolo FK, alla cancellazione: restrict)

### `soa_categorie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `codice` | varchar(8) |  | \\N | **PK** |
| `nome` | varchar(255) |  | \\N |  |

### `soa_classifiche`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `classifica` | varchar(8) |  | \\N | **PK** |
| `ordine` | tinyint(4) |  | \\N |  |
| `importo_max` | decimal(14,2) | sì | NULL |  |

### `sol_accessori`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `attrezzatura_id` | int(11) |  | \\N | **PK** → `attrezzature.id` |
| `tipo_id` | int(11) |  | \\N | → `sol_tipi.id` |
| `wll_kg` | int(11) | sì | NULL |  |
| `lunghezza_m` | decimal(6,2) | sì | NULL |  |
| `colore` | varchar(20) |  | '' |  |
| `grado` | varchar(20) |  | '' |  |
| `bracci` | tinyint(4) | sì | NULL |  |
| `fabbricante` | varchar(120) |  | '' |  |
| `norma` | varchar(80) |  | '' |  |
| `dn_mm` | decimal(7,2) | sì | NULL |  |
| `passo_mm` | decimal(7,2) | sì | NULL |  |
| `apertura_mm` | decimal(7,2) | sì | NULL |  |
| `sezione_mm` | decimal(7,2) | sì | NULL |  |
| `perno_mm` | decimal(7,2) | sì | NULL |  |
| `magazzino_id` | int(11) | sì | NULL | → `str_magazzini.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `messa_servizio` | date | sì | NULL |  |
| `stato` | varchar(15) |  | 'in_servizio' |  |
| `dismesso_il` | date | sì | NULL |  |
| `motivo` | varchar(255) |  | '' |  |
| `vecchio_id` | varchar(30) |  | '' |  |

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: cascade); `magazzino_id` → `str_magazzini` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null); `tipo_id` → `sol_tipi` (vincolo FK, alla cancellazione: restrict)

### `sol_controlli`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `attrezzatura_id` | int(11) |  | \\N | → `attrezzature.id` |
| `data` | date |  | \\N |  |
| `tipo` | varchar(15) |  | 'periodico' |  |
| `esito` | varchar(15) |  | \\N |  |
| `luogo` | varchar(120) |  | '' |  |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `verificatore_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `verificatore` | varchar(120) |  | '' |  |
| `fornitore_id` | int(11) | sì | NULL | → `fornitori.id` |
| `colore` | varchar(10) |  | '' |  |
| `risposte` | text | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `fonte` | varchar(10) |  | 'gestionale' |  |
| `uuid` | char(36) | sì | NULL |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(uuid)`

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: cascade); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null); `verificatore_id` → `dipendenti` (vincolo FK, alla cancellazione: set null)

### `sol_tipi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(10) |  | \\N |  |
| `nome` | varchar(80) |  | \\N |  |
| `famiglia` | varchar(10) |  | 'altro' |  |
| `norma` | varchar(80) |  | '' |  |
| `periodicita_mesi` | tinyint(4) |  | 3 |  |
| `domande` | text | sì | NULL |  |
| `ordine` | smallint(6) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `storico_modifiche`

Storico delle modifiche alle anagrafiche: chi, quando, operazione e per ogni campo il valore prima e dopo (JSON).

| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `quando` | datetime |  | \\N |  |
| `utente` | varchar(60) |  | '' |  |
| `azienda_id` | int(11) | sì | NULL | → `aziende.id` |
| `tabella` | varchar(40) |  | \\N |  |
| `record_id` | int(11) |  | \\N |  |
| `azione` | enum('nuovo','modifica','eliminato') |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `modifiche` | mediumtext | sì | NULL |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `sto_cont_giornate`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `rapportino_id` | int(11) |  | \\N | → `sto_cont_rapportini.id` |
| `data` | date | sì | NULL |  |
| `turno` | varchar(10) |  | '' |  |
| `squadra` | varchar(80) |  | '' |  |
| `descrizione` | varchar(1000) |  | '' |  |
| `fonte` | varchar(12) |  | \\N |  |
| `cantiere_project` | varchar(20) |  | '' |  |
| `percorso` | varchar(400) |  | '' |  |

Relazioni: `rapportino_id` → `sto_cont_rapportini` (vincolo FK, alla cancellazione: cascade)

### `sto_cont_giornate_voci`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `giornata_id` | int(11) |  | \\N | **PK** → `sto_cont_giornate.id` |
| `riga` | smallint(6) |  | \\N | **PK** |
| `codice` | varchar(30) |  | \\N |  |
| `articolo_id` | int(11) | sì | NULL | → `articoli.id` |
| `quantita` | decimal(14,3) |  | \\N |  |
| `prezzo` | decimal(14,4) | sì | NULL |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: set null); `giornata_id` → `sto_cont_giornate` (vincolo FK, alla cancellazione: cascade)

### `sto_cont_importazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `committente_id` | int(11) |  | \\N | → `clienti.id` |
| `file` | varchar(200) |  | '' |  |
| `impronta` | char(40) |  | '' |  |
| `quando` | datetime |  | \\N |  |
| `utente` | varchar(60) |  | '' |  |
| `righe` | int(11) |  | 0 |  |
| `nuovi` | int(11) |  | 0 |  |
| `aggiornati` | int(11) |  | 0 |  |
| `invariati` | int(11) |  | 0 |  |
| `articoli_nuovi` | int(11) |  | 0 |  |
| `chiusa` | datetime | sì | NULL |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict)

### `sto_cont_odl`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `committente_id` | int(11) |  | \\N | → `clienti.id` |
| `codice` | varchar(20) |  | \\N |  |
| `descrizione` | varchar(600) |  | '' |  |
| `contratto` | varchar(20) |  | '' |  |
| `autostrada` | varchar(6) |  | '' |  |
| `centro` | varchar(6) |  | '' |  |
| `odl_id` | int(11) | sì | NULL | → `str_odl.id` |
| `tipo_lavorazione_id` | int(11) | sì | NULL | → `str_tipi_lavorazione.id` |

Univoci: `(committente_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `odl_id` → `str_odl` (vincolo FK, alla cancellazione: set null); `tipo_lavorazione_id` → `str_tipi_lavorazione` (vincolo FK, alla cancellazione: set null)

### `sto_cont_rapportini`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `committente_id` | int(11) |  | \\N | → `clienti.id` |
| `codice` | varchar(20) |  | \\N |  |
| `odl_id` | int(11) |  | \\N | → `sto_cont_odl.id` |
| `impresa` | varchar(80) |  | '' |  |
| `stato` | varchar(30) |  | '' |  |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `collegamento` | enum('certo','quasi_certo','manuale') | sì | NULL |  |
| `impronta` | char(40) |  | \\N |  |
| `importazione_id` | int(11) |  | \\N | → `sto_cont_importazioni.id` |
| `aggiornato` | datetime |  | \\N |  |

Univoci: `(committente_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `committente_id` → `clienti` (vincolo FK, alla cancellazione: restrict); `importazione_id` → `sto_cont_importazioni` (vincolo FK, alla cancellazione: restrict); `odl_id` → `sto_cont_odl` (vincolo FK, alla cancellazione: restrict)

### `sto_cont_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `rapportino_id` | int(11) |  | \\N | **PK** → `sto_cont_rapportini.id` |
| `riga` | smallint(6) |  | \\N | **PK** |
| `odl_id` | int(11) |  | \\N | → `sto_cont_odl.id` |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `um` | varchar(12) |  | '' |  |
| `prezzo` | decimal(14,4) |  | 0.0000 |  |
| `quantita` | decimal(14,3) |  | 0.000 |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `odl_id` → `sto_cont_odl` (vincolo FK, alla cancellazione: restrict); `rapportino_id` → `sto_cont_rapportini` (vincolo FK, alla cancellazione: cascade)

### `sto_cont_risorse`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `giornata_id` | int(11) |  | \\N | **PK** → `sto_cont_giornate.id` |
| `riga` | smallint(6) |  | \\N | **PK** |
| `tipo` | varchar(10) |  | \\N |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `descrizione` | varchar(120) |  | '' |  |
| `ore` | decimal(10,3) |  | \\N |  |
| `importo` | decimal(12,2) | sì | NULL |  |

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `giornata_id` → `sto_cont_giornate` (vincolo FK, alla cancellazione: cascade); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null)

### `str_anomalie`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `attrezzatura_id` | int(11) | sì | NULL | → `attrezzature.id` |
| `targa` | varchar(20) |  | '' |  |
| `descrizione` | text |  | \\N |  |
| `fermo` | tinyint(1) |  | 0 |  |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `segnalato_da` | varchar(60) |  | '' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `stato` | varchar(12) |  | 'aperta' |  |
| `gestito_da` | varchar(60) |  | '' |  |
| `gestito_il` | datetime | sì | NULL |  |
| `note_gestione` | text | sì | NULL |  |
| `fonte` | varchar(10) |  | 'manuale' |  |
| `rif` | varchar(80) |  | '' |  |
| `uuid` | char(36) | sì | NULL |  |
| `creato_da` | varchar(60) |  | '' |  |
| `odl_id` | int(11) | sì | NULL | → `off_odl.id` |

Univoci: `(uuid)`

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null); `odl_id` → `off_odl` (vincolo FK, alla cancellazione: restrict)

### `str_appalto`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `repertorio` | varchar(60) | sì | NULL |  |
| `pec_sa` | varchar(190) | sì | NULL |  |
| `codice_ufficio` | char(6) | sì | NULL |  |
| `importo_base` | decimal(14,2) | sì | NULL |  |
| `ribasso` | decimal(7,4) | sì | NULL |  |
| `oneri_sicurezza` | decimal(14,2) | sì | NULL |  |
| `importo_max` | decimal(14,2) | sì | NULL |  |
| `anticipazione` | decimal(7,4) | sì | NULL |  |
| `pagamento_giorni` | smallint(6) | sì | NULL |  |
| `sal_importo` | decimal(14,2) | sì | NULL |  |
| `sal_mesi` | smallint(6) | sì | NULL |  |
| `split_payment` | tinyint(1) | sì | NULL |  |
| `autorizzazione_fatturare` | tinyint(1) | sì | NULL |  |
| `consegna_giorni` | smallint(6) | sì | NULL |  |
| `durata_giorni` | smallint(6) | sì | NULL |  |
| `penale_permille` | decimal(7,3) | sì | NULL |  |
| `penale_tetto` | decimal(7,4) | sì | NULL |  |
| `garanzia_importo` | decimal(14,2) | sì | NULL |  |
| `garanzia_scadenza` | date | sì | NULL |  |
| `garanzia_riduzioni` | varchar(255) | sì | NULL |  |
| `polizze` | varchar(500) | sì | NULL |  |
| `garanzia_saldo` | decimal(14,2) | sì | NULL |  |
| `garanzia_saldo_scadenza` | date | sì | NULL |  |
| `revisione` | tinyint(1) | sì | NULL |  |
| `revisione_indice` | varchar(160) | sì | NULL |  |
| `revisione_soglia` | decimal(7,4) | sì | NULL |  |
| `chiusura` | varchar(12) | sì | NULL |  |
| `capo_cantiere_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(aq_id)`; `(att_id)`

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: cascade); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: cascade); `capo_cantiere_id` → `dipendenti` (vincolo FK, alla cancellazione: set null)

### `str_autostrade`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `codice` | varchar(12) |  | \\N |  |
| `nome` | varchar(200) |  | '' |  |
| `gestore` | varchar(150) |  | '' |  |
| `km_inizio` | decimal(8,3) | sì | NULL |  |
| `km_fine` | decimal(8,3) | sì | NULL |  |
| `limite` | smallint(6) | sì | NULL |  |
| `dir_crescente` | char(1) |  | '' |  |
| `osm_id` | bigint(20) | sì | NULL |  |
| `cippi_n` | int(11) |  | 0 |  |
| `cippi_il` | datetime | sì | NULL |  |
| `cippi_esito` | varchar(255) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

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

### `str_centri`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `committente_id` | int(11) | sì | NULL | → `clienti.id` |
| `codice` | varchar(20) |  | \\N |  |
| `nome` | varchar(120) |  | '' |  |
| `note` | varchar(500) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `committente_id` → `clienti` (vincolo FK, alla cancellazione: set null)

### `str_committenti_cfg`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `cliente_id` | int(11) |  | \\N | **PK** → `clienti.id` |
| `portale_age` | tinyint(1) |  | 0 |  |
| `siv_richiesto` | tinyint(1) |  | 0 |  |
| `siv_email` | varchar(300) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `cliente_id` → `clienti` (vincolo FK, alla cancellazione: cascade)

### `str_cont_costi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `cont_data` | date |  | \\N |  |
| `costo_data` | date |  | \\N |  |
| `chiave` | varchar(80) |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `quantita` | decimal(14,3) |  | \\N |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(cantiere_id, cont_data, chiave)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade)

### `str_cont_giorni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `cantiere_id` | int(11) |  | \\N | → `cantieri.id` |
| `data` | date |  | \\N |  |
| `sal_numero` | int(11) |  | \\N |  |
| `aq_id` | int(11) | sì | NULL | → `str_accordi_quadro.id` |
| `att_id` | int(11) | sì | NULL | → `str_attuativi.id` |
| `validata_il` | datetime |  | \\N |  |
| `validata_da` | varchar(60) |  | '' |  |

Univoci: `(cantiere_id, data)`

Relazioni: `aq_id` → `str_accordi_quadro` (vincolo FK, alla cancellazione: restrict); `att_id` → `str_attuativi` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: cascade)

### `str_dip_doc_rinnovi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `doc_id` | int(11) |  | \\N | → `documenti.id` |
| `data` | date | sì | NULL |  |
| `scadenza` | date | sì | NULL |  |
| `prevista` | date | sì | NULL |  |
| `numero` | varchar(60) |  | '' |  |
| `ore` | decimal(6,1) | sì | NULL |  |
| `livello` | varchar(40) |  | '' |  |
| `stato` | varchar(30) |  | '' |  |
| `registrato` | datetime |  | \\N |  |
| `registrato_da` | varchar(60) |  | '' |  |

Relazioni: `doc_id` → `documenti` (vincolo FK, alla cancellazione: cascade)

### `str_eventi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `ambito` | varchar(10) |  | 'personale' |  |
| `tipo_id` | int(11) | sì | NULL | → `doc_tipi_personale.id` |
| `mz_tipo_id` | int(11) | sì | NULL | → `doc_tipi_mezzi.id` |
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
| `creato` | datetime |  | current_timestamp() |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `fornitore_id` → `fornitori` (vincolo FK, alla cancellazione: set null); `mz_tipo_id` → `doc_tipi_mezzi` (vincolo FK, alla cancellazione: set null); `tipo_id` → `doc_tipi_personale` (vincolo FK, alla cancellazione: set null)

### `str_evento_avvisi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `evento_id` | int(11) |  | \\N | → `str_eventi.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `momento` | varchar(12) |  | \\N |  |
| `canale` | varchar(10) |  | \\N |  |
| `destinatario` | varchar(160) |  | '' |  |
| `esito` | varchar(10) |  | \\N |  |
| `dettaglio` | varchar(255) |  | '' |  |
| `inviato` | datetime |  | \\N |  |

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: cascade)

### `str_evento_mezzi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `evento_id` | int(11) |  | \\N | → `str_eventi.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `attrezzatura_id` | int(11) | sì | NULL | → `attrezzature.id` |
| `doc_id` | int(11) | sì | NULL | → `documenti.id` |
| `doc_creato` | tinyint(1) |  | 0 |  |
| `esito` | varchar(10) |  | '' |  |
| `aggiunto` | datetime |  | \\N |  |

Univoci: `(evento_id, attrezzatura_id)`; `(evento_id, mezzo_id)`

Relazioni: `attrezzatura_id` → `attrezzature` (vincolo FK, alla cancellazione: cascade); `doc_id` → `documenti` (vincolo FK, alla cancellazione: set null); `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: cascade); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: cascade)

### `str_evento_part`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `evento_id` | int(11) |  | \\N | → `str_eventi.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `doc_id` | int(11) | sì | NULL | → `documenti.id` |
| `doc_creato` | tinyint(1) |  | 0 |  |
| `esito` | varchar(10) |  | '' |  |
| `aggiunto` | datetime |  | \\N |  |

Univoci: `(evento_id, dipendente_id)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `doc_id` → `documenti` (vincolo FK, alla cancellazione: set null); `evento_id` → `str_eventi` (vincolo FK, alla cancellazione: cascade)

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
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `importato` | datetime |  | \\N |  |
| `importato_da` | varchar(60) |  | '' |  |
| `rec_servizio_id` | int(11) | sì | NULL |  |
| `inizio_ts` | datetime | sì | NULL |  |
| `fine_ts` | datetime | sì | NULL |  |
| `km_inizio` | decimal(12,2) | sì | NULL |  |
| `km_fine` | decimal(12,2) | sì | NULL |  |
| `lat_inizio` | decimal(10,7) | sì | NULL |  |
| `lon_inizio` | decimal(10,7) | sì | NULL |  |
| `lat_fine` | decimal(10,7) | sì | NULL |  |
| `lon_fine` | decimal(10,7) | sì | NULL |  |
| `rec_autista_id` | int(11) | sì | NULL |  |
| `fonte` | varchar(10) |  | 'file' |  |

Univoci: `(rec_servizio_id, inizio_ts)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null)

### `str_hr_candidati`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `richiesta_id` | int(11) |  | \\N | → `str_hr_richieste.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `stato` | varchar(20) |  | 'da_valutare' |  |
| `data_colloquio` | datetime | sì | NULL |  |
| `note` | text | sì | NULL |  |
| `aggiunto` | datetime |  | \\N |  |
| `aggiunto_da` | varchar(60) |  | '' |  |

Univoci: `(richiesta_id, dipendente_id)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `richiesta_id` → `str_hr_richieste` (vincolo FK, alla cancellazione: cascade)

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
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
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
| `doc_id` | int(11) | sì | NULL | → `documenti.id` |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, genere, anno, numero)`; `(token)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `candidato_id` → `str_hr_candidati` (vincolo FK, alla cancellazione: set null); `ccnl_id` → `str_ccnl` (vincolo FK, alla cancellazione: set null); `ccnl_livello_id` → `str_ccnl_livelli` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `doc_id` → `documenti` (vincolo FK, alla cancellazione: set null); `modello_id` → `str_hr_modelli` (vincolo FK, alla cancellazione: set null); `proposta_id` → `str_hr_lettere` (vincolo FK, alla cancellazione: set null); `richiesta_id` → `str_hr_richieste` (vincolo FK, alla cancellazione: set null)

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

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
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, nome)`; `(id, azienda_id)`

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
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `lotto_id` | int(11) | sì | NULL | → `mag_lotti.id` |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `lotto_id` → `mag_lotti` (vincolo FK, alla cancellazione: set null)

### `str_ore_scelte`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `data` | date |  | \\N |  |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `ore` | decimal(5,2) |  | \\N |  |
| `ore_notturne` | decimal(5,2) |  | 0.00 |  |
| `inizio` | time | sì | NULL |  |
| `fine` | time | sì | NULL |  |
| `pausa` | decimal(4,2) |  | 0.00 |  |
| `fonte` | varchar(12) |  | \\N |  |
| `note` | varchar(255) |  | '' |  |
| `scelto_il` | datetime |  | \\N |  |
| `scelto_da` | varchar(60) |  | '' |  |

Univoci: `(dipendente_id, data, cantiere_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade)

### `str_prest_lavorazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `prestazione_id` | int(11) |  | \\N | → `str_prestazioni.id` |
| `voce_id` | int(11) |  | \\N | → `articoli.id` |
| `quantita` | decimal(12,3) |  | 0.000 |  |
| `motivo` | varchar(12) |  | '' |  |
| `nota` | varchar(255) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(prestazione_id, voce_id)`

Relazioni: `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: cascade); `voce_id` → `articoli` (vincolo FK, alla cancellazione: restrict)

### `str_prest_prj`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `prest_riga_id` | int(11) |  | \\N | → `str_prest_righe.id` |
| `tabella` | enum('manmov','mezmov') |  | \\N |  |
| `prj_id` | bigint(20) |  | \\N |  |
| `creato` | datetime |  | current_timestamp() |  |

Univoci: `(azienda_id, tabella, prj_id)`; `(prest_riga_id)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `prest_riga_id` → `str_prest_righe` (vincolo FK, alla cancellazione: restrict)

### `str_prest_spostamenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `da_id` | int(11) | sì | NULL | → `str_prestazioni.id` |
| `a_id` | int(11) | sì | NULL | → `str_prestazioni.id` |
| `creato` | datetime |  | \\N |  |
| `creato_da` | varchar(60) |  | '' |  |
| `nota` | varchar(255) |  | '' |  |
| `righe` | text |  | \\N |  |
| `prima` | mediumtext |  | \\N |  |
| `da_versione` | int(11) |  | \\N |  |
| `a_versione` | int(11) |  | \\N |  |
| `annullato_il` | datetime | sì | NULL |  |
| `annullato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `a_id` → `str_prestazioni` (vincolo FK, alla cancellazione: set null); `da_id` → `str_prestazioni` (vincolo FK, alla cancellazione: set null)

### `str_prest_strade`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `prestazione_id` | int(11) |  | \\N | **PK** → `str_prestazioni.id` |
| `autostrada_id` | int(11) | sì | NULL | → `str_autostrade.id` |
| `carreggiata` | varchar(12) |  | '' |  |
| `corsia` | varchar(30) |  | '' |  |
| `pkm_da` | decimal(8,3) | sì | NULL |  |
| `pkm_a` | decimal(8,3) | sì | NULL |  |
| `latitudine` | decimal(10,7) | sì | NULL |  |
| `longitudine` | decimal(10,7) | sì | NULL |  |
| `latitudine_fine` | decimal(10,7) | sì | NULL |  |
| `longitudine_fine` | decimal(10,7) | sì | NULL |  |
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
| `furgone_id` | int(11) | sì | NULL | → `mezzi.id` |
| `meteo_lat` | decimal(9,6) | sì | NULL |  |
| `meteo_lon` | decimal(9,6) | sì | NULL |  |
| `meteo_fonte` | varchar(20) |  | '' |  |
| `pkm_lavoro` | decimal(8,3) | sì | NULL |  |
| `lat_lavoro` | decimal(10,7) | sì | NULL |  |
| `lon_lavoro` | decimal(10,7) | sì | NULL |  |
| `pkm_lavori` | decimal(8,3) | sì | NULL |  |
| `lat_lavori` | decimal(10,7) | sì | NULL |  |
| `lon_lavori` | decimal(10,7) | sì | NULL |  |
| `pkm_rientro` | decimal(8,3) | sì | NULL |  |
| `lat_rientro` | decimal(10,7) | sì | NULL |  |
| `lon_rientro` | decimal(10,7) | sì | NULL |  |
| `pkm_integrativo` | decimal(8,3) | sì | NULL |  |
| `lat_integrativo` | decimal(10,7) | sì | NULL |  |
| `lon_integrativo` | decimal(10,7) | sì | NULL |  |
| `siv` | varchar(200) |  | '' |  |

Relazioni: `autostrada_id` → `str_autostrade` (vincolo FK, alla cancellazione: set null); `furgone_id` → `mezzi` (vincolo FK, alla cancellazione: restrict); `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: cascade)

### `str_prog_age`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `squadra_id` | int(11) |  | \\N | **PK** → `str_prog_squadre.id` |
| `quando` | datetime |  | \\N |  |
| `chi` | varchar(60) |  | '' |  |
| `firma` | varchar(255) |  | '' |  |
| `dati` | mediumtext |  | \\N |  |

Relazioni: `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_log`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `squadra_id` | int(11) | sì | NULL | → `str_prog_squadre.id` |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `utente` | varchar(60) |  | '' |  |
| `azione` | varchar(12) |  | \\N |  |
| `oggetto` | varchar(255) |  | '' |  |
| `ref_id` | int(11) | sì | NULL |  |
| `quando` | datetime |  | \\N |  |
| `ip` | varchar(45) |  | '' |  |
| `dispositivo` | varchar(255) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: set null)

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
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `ruoli` | varchar(200) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(squadra_id, dipendente_id)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: restrict); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_note`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `squadra_id` | int(11) |  | \\N | → `str_prog_squadre.id` |
| `km` | decimal(8,3) | sì | NULL |  |
| `testo` | varchar(500) |  | \\N |  |
| `tipo` | enum('posizionamento','sicurezza') |  | 'posizionamento' |  |
| `origine` | enum('auto','manuale') |  | 'manuale' |  |
| `critico` | tinyint(1) |  | 0 |  |
| `ordine` | int(11) |  | 0 |  |
| `scelta` | tinyint(1) |  | 1 |  |

Relazioni: `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_obiettivi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `squadra_id` | int(11) |  | \\N | → `str_prog_squadre.id` |
| `voce_id` | int(11) |  | \\N | → `articoli.id` |
| `quantita` | decimal(12,3) |  | \\N |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(squadra_id, voce_id)`

Relazioni: `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade); `voce_id` → `articoli` (vincolo FK, alla cancellazione: restrict)

### `str_prog_risorse`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `squadra_id` | int(11) |  | \\N | → `str_prog_squadre.id` |
| `genere` | enum('mezzo','attrezzatura') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `funzione` | varchar(12) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(squadra_id, genere, ref_id)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_segn`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `squadra_id` | int(11) |  | \\N | **PK** → `str_prog_squadre.id` |
| `riga_id` | int(11) |  | \\N | **PK** → `str_segn_righe.id` |
| `ordine` | smallint(6) |  | 0 |  |
| `scelto_da` | varchar(60) |  | '' |  |
| `scelto_il` | datetime | sì | NULL |  |

Relazioni: `riga_id` → `str_segn_righe` (vincolo FK, alla cancellazione: cascade); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_segn_var`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `squadra_id` | int(11) |  | \\N | **PK** → `str_prog_squadre.id` |
| `articolo_id` | int(11) |  | \\N | **PK** → `articoli.id` |
| `delta` | decimal(10,2) |  | \\N |  |

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_prog_squadre`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `testa_id` | int(11) |  | \\N | → `md_teste.id` |
| `inizio_data` | date | sì | NULL |  |
| `inizio_ora` | time | sì | NULL |  |
| `fine_data` | date | sì | NULL |  |
| `fine_ora` | time | sì | NULL |  |
| `numero` | smallint(6) |  | 1 |  |
| `autostrada_id` | int(11) | sì | NULL | → `str_autostrade.id` |
| `carreggiata` | varchar(12) |  | '' |  |
| `corsia` | varchar(30) |  | '' |  |
| `pkm_da` | decimal(8,3) | sì | NULL |  |
| `pkm_a` | decimal(8,3) | sì | NULL |  |
| `latitudine` | decimal(10,7) | sì | NULL |  |
| `longitudine` | decimal(10,7) | sì | NULL |  |
| `latitudine_fine` | decimal(10,7) | sì | NULL |  |
| `longitudine_fine` | decimal(10,7) | sì | NULL |  |
| `descrizione` | text | sì | NULL |  |
| `turno` | varchar(20) |  | 'diurno' |  |
| `orario` | varchar(40) |  | '' |  |
| `validata_il` | datetime | sì | NULL |  |
| `validata_da` | varchar(60) |  | '' |  |
| `presa_il` | datetime | sì | NULL |  |
| `presa_da` | int(11) | sì | NULL | → `dipendenti.id` |
| `verifica` | mediumtext | sì | NULL |  |
| `verifica_il` | datetime | sì | NULL |  |
| `pos_primo` | decimal(8,3) | sì | NULL |  |
| `pos_testata` | decimal(8,3) | sì | NULL |  |
| `pos_il` | datetime | sì | NULL |  |
| `pos_da` | varchar(60) |  | '' |  |
| `pos_tratto` | mediumtext | sì | NULL |  |
| `cartelli` | mediumtext | sì | NULL |  |
| `pkm_lavoro` | decimal(8,3) | sì | NULL |  |
| `lat_lavoro` | decimal(10,7) | sì | NULL |  |
| `lon_lavoro` | decimal(10,7) | sì | NULL |  |
| `pkm_lavori` | decimal(8,3) | sì | NULL |  |
| `lat_lavori` | decimal(10,7) | sì | NULL |  |
| `lon_lavori` | decimal(10,7) | sì | NULL |  |
| `pkm_rientro` | decimal(8,3) | sì | NULL |  |
| `lat_rientro` | decimal(10,7) | sì | NULL |  |
| `lon_rientro` | decimal(10,7) | sì | NULL |  |
| `pkm_integrativo` | decimal(8,3) | sì | NULL |  |
| `lat_integrativo` | decimal(10,7) | sì | NULL |  |
| `lon_integrativo` | decimal(10,7) | sì | NULL |  |
| `siv` | varchar(200) |  | '' |  |
| `siv_richiesta_il` | datetime | sì | NULL |  |
| `siv_richiesta_da` | varchar(60) |  | '' |  |
| `prov_il` | datetime | sì | NULL |  |
| `prov_da` | varchar(60) |  | '' |  |
| `obiettivo_motivo` | varchar(255) |  | '' |  |
| `obiettivo_ok_il` | datetime | sì | NULL |  |
| `obiettivo_ok_da` | int(11) | sì | NULL | → `dipendenti.id` |
| `senza_siv` | tinyint(1) |  | 0 |  |

Univoci: `(testa_id)`

Relazioni: `autostrada_id` → `str_autostrade` (vincolo FK, alla cancellazione: set null); `obiettivo_ok_da` → `dipendenti` (vincolo FK, alla cancellazione: set null); `presa_da` → `dipendenti` (vincolo FK, alla cancellazione: set null); `testa_id` → `md_teste` (vincolo FK, alla cancellazione: cascade)

### `str_prog_versioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `squadra_id` | int(11) |  | \\N | → `str_prog_squadre.id` |
| `versione` | smallint(6) |  | \\N |  |
| `evento` | enum('validazione','presa') |  | \\N |  |
| `impronta` | char(64) |  | \\N |  |
| `dati` | mediumtext |  | \\N |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |

Univoci: `(squadra_id, versione)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: cascade)

### `str_risorsa_aree`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `genere` | enum('mezzo','attrezzatura') |  | \\N | **PK** |
| `ref_id` | int(11) |  | \\N | **PK** |
| `area_id` | int(11) |  | \\N | **PK** → `aree.id` |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: cascade)

### `str_segn_distinta`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `riga_id` | int(11) |  | \\N | → `str_segn_righe.id` |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `quantita` | decimal(10,2) |  | \\N |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(riga_id, articolo_id)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `riga_id` → `str_segn_righe` (vincolo FK, alla cancellazione: cascade)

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
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cliente_id` → `clienti` (vincolo FK, alla cancellazione: restrict)

### `str_segn_elem_art`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `elemento` | varchar(20) |  | \\N |  |
| `valore` | varchar(20) |  | '' |  |
| `schema_codice` | varchar(20) |  | '' |  |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `quantita` | decimal(10,2) |  | 1.00 |  |

Univoci: `(azienda_id, elemento, valore, schema_codice, articolo_id)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: cascade); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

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
| `dist_lavori` | smallint(6) | sì | NULL |  |
| `posizioni` | varchar(600) | sì | NULL |  |
| `catena` | text | sì | NULL |  |

Relazioni: `doc_id` → `str_segn_doc` (vincolo FK, alla cancellazione: cascade)

### `str_segn_voci`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `riga_id` | int(11) |  | \\N | → `str_segn_righe.id` |
| `listino_id` | int(11) |  | \\N | → `listini.id` |
| `articolo_id` | int(11) |  | \\N | → `articoli.id` |
| `quantita` | decimal(10,3) |  | 1.000 |  |
| `per_ore` | tinyint(1) |  | 0 |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(riga_id, listino_id, articolo_id)`

Relazioni: `articolo_id` → `articoli` (vincolo FK, alla cancellazione: restrict); `listino_id` → `listini` (vincolo FK, alla cancellazione: cascade); `riga_id` → `str_segn_righe` (vincolo FK, alla cancellazione: cascade)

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
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `data` | date |  | \\N |  |
| `ora` | time |  | \\N |  |
| `timbratura_id` | int(11) | sì | NULL | → `str_timbrature.id` |
| `prestazione_id` | int(11) | sì | NULL | → `str_prestazioni.id` |
| `firma` | varchar(150) |  | '' |  |
| `esito` | varchar(12) |  | 'ok' |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `prestazione_id` → `str_prestazioni` (vincolo FK, alla cancellazione: set null); `timbratura_id` → `str_timbrature` (vincolo FK, alla cancellazione: set null)

### `str_soste_poi`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `lat` | decimal(9,6) |  | \\N |  |
| `lon` | decimal(9,6) |  | \\N |  |
| `raggio` | smallint(6) |  | \\N |  |
| `risultato` | mediumtext |  | \\N |  |
| `letto` | datetime |  | \\N |  |

Univoci: `(lat, lon, raggio)`

### `str_squadre_tipo`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `area_id` | int(11) | sì | NULL | → `aree.id` |
| `tipo_lavorazione_id` | int(11) | sì | NULL | → `str_tipi_lavorazione.id` |
| `nome` | varchar(120) |  | \\N |  |
| `descrizione` | text | sì | NULL |  |
| `turno` | varchar(20) |  | 'diurno' |  |
| `orario` | varchar(40) |  | '' |  |
| `note` | text | sì | NULL |  |
| `attiva` | tinyint(1) |  | 1 |  |
| `ordine` | smallint(6) |  | 0 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Relazioni: `area_id` → `aree` (vincolo FK, alla cancellazione: set null); `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `tipo_lavorazione_id` → `str_tipi_lavorazione` (vincolo FK, alla cancellazione: set null)

### `str_squadre_tipo_membri`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `squadra_id` | int(11) |  | \\N | → `str_squadre_tipo.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `ruoli` | varchar(200) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(squadra_id, dipendente_id)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `squadra_id` → `str_squadre_tipo` (vincolo FK, alla cancellazione: cascade)

### `str_squadre_tipo_risorse`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `squadra_id` | int(11) |  | \\N | → `str_squadre_tipo.id` |
| `genere` | enum('mezzo','attrezzatura') |  | \\N |  |
| `ref_id` | int(11) |  | \\N |  |
| `dipendente_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `ordine` | smallint(6) |  | 0 |  |

Univoci: `(squadra_id, genere, ref_id)`

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_squadre_tipo` (vincolo FK, alla cancellazione: cascade)

### `str_squadre_tipo_sostituti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `membro_id` | int(11) |  | \\N | **PK** → `str_squadre_tipo_membri.id` |
| `dipendente_id` | int(11) |  | \\N | **PK** → `dipendenti.id` |
| `ordine` | smallint(6) |  | 0 |  |

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `membro_id` → `str_squadre_tipo_membri` (vincolo FK, alla cancellazione: cascade)

### `str_strade_committenti`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `strada_id` | int(11) |  | \\N | **PK** → `str_autostrade.id` |
| `cliente_id` | int(11) |  | \\N | **PK** → `clienti.id` |

Relazioni: `cliente_id` → `clienti` (vincolo FK, alla cancellazione: cascade); `strada_id` → `str_autostrade` (vincolo FK, alla cancellazione: cascade)

### `str_timbrature`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `dipendente_id` | int(11) |  | \\N | → `dipendenti.id` |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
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
| `uuid` | char(36) | sì | NULL |  |
| `dispositivo_id` | int(11) | sì | NULL | → `app_dispositivi.id` |
| `quando_dispositivo` | datetime | sì | NULL |  |

Univoci: `(uuid)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `dispositivo_id` → `app_dispositivi` (vincolo FK, alla cancellazione: set null)

### `str_tipi_lavorazione`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `nome` | varchar(120) |  | \\N |  |
| `ordine` | smallint(6) |  | 0 |  |
| `urgenza` | tinyint(4) |  | 3 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, nome)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `str_tipi_lav_age`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `tipo_lavorazione_id` | int(11) |  | \\N | **PK** → `str_tipi_lavorazione.id` |
| `livello` | varchar(30) |  | \\N | **PK** |

Relazioni: `tipo_lavorazione_id` → `str_tipi_lavorazione` (vincolo FK, alla cancellazione: cascade)

### `utenti_codici_emergenza`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `utente_id` | int(11) |  | \\N | → `utenti.id` |
| `codice_hash` | char(64) |  | \\N |  |
| `creato` | datetime |  | \\N |  |
| `usato_il` | datetime | sì | NULL |  |

Univoci: `(utente_id, codice_hash)`

Relazioni: `utente_id` → `utenti` (vincolo FK, alla cancellazione: cascade)

### `ver_accettazioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `controllo_id` | int(11) |  | \\N | → `ver_controlli.id` |
| `nota` | varchar(2000) |  | \\N |  |
| `utente` | varchar(120) |  | \\N |  |
| `quando` | datetime |  | \\N |  |

Univoci: `(controllo_id)`

Relazioni: `controllo_id` → `ver_controlli` (vincolo FK, alla cancellazione: restrict)

### `ver_controlli`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `esecuzione_id` | int(11) |  | \\N | → `ver_esecuzioni.id` |
| `ordine` | tinyint(4) |  | \\N |  |
| `controllo` | varchar(40) |  | \\N |  |
| `titolo` | varchar(200) |  | \\N |  |
| `confrontati` | int(11) |  | 0 |  |
| `differenze` | int(11) |  | 0 |  |
| `esito` | enum('verde','rosso','non eseguito') |  | \\N |  |
| `messaggio` | varchar(1000) |  | '' |  |
| `dettaglio` | mediumtext | sì | NULL |  |

Univoci: `(esecuzione_id, controllo)`

Relazioni: `esecuzione_id` → `ver_esecuzioni` (vincolo FK, alla cancellazione: restrict)

### `ver_esecuzioni`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `passo` | varchar(30) |  | \\N |  |
| `eseguita` | datetime |  | \\N |  |
| `utente` | varchar(120) |  | \\N |  |
| `durata` | decimal(8,1) |  | 0.0 |  |
| `esito` | enum('verde','giallo','rosso') |  | \\N |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

### `viste`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `divisione_id` | int(11) |  | \\N | → `divisioni.id` |
| `nome` | varchar(120) |  | \\N |  |
| `sezione` | varchar(80) |  | '' |  |
| `descrizione` | varchar(1000) |  | '' |  |
| `testo` | text |  | \\N |  |
| `scheda` | varchar(20) |  | '' |  |
| `parametri` | varchar(20) |  | '' |  |
| `in_pagina` | tinyint(1) |  | 1 |  |
| `ordine` | smallint(6) |  | 0 |  |
| `attiva` | tinyint(1) |  | 1 |  |
| `creato` | datetime | sì | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(divisione_id, nome)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `divisione_id` → `divisioni` (vincolo FK, alla cancellazione: cascade)

### `viste_ruoli`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `vista_id` | int(11) |  | \\N | **PK** → `viste.id` |
| `ruolo` | varchar(40) |  | \\N | **PK** |

Relazioni: `vista_id` → `viste` (vincolo FK, alla cancellazione: cascade)

### `voci_spesa`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `codice` | varchar(20) |  | \\N |  |
| `descrizione` | varchar(255) |  | '' |  |
| `livello` | tinyint(4) |  | 1 |  |
| `padre_id` | int(11) | sì | NULL | → `voci_spesa.id` |
| `tipo` | varchar(10) |  | '' |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `aggiornato` | datetime |  | \\N |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, codice)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `padre_id` → `voci_spesa` (vincolo FK, alla cancellazione: set null)

### `vs_persone`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `visita_id` | int(11) |  | \\N | **PK** → `vs_visite.id` |
| `dipendente_id` | int(11) |  | \\N | **PK** → `dipendenti.id` |

Relazioni: `dipendente_id` → `dipendenti` (vincolo FK, alla cancellazione: cascade); `visita_id` → `vs_visite` (vincolo FK, alla cancellazione: cascade)

### `vs_righe`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `visita_id` | int(11) |  | \\N | → `vs_visite.id` |
| `voce_id` | int(11) |  | \\N | → `vs_voci.id` |
| `mezzo_id` | int(11) | sì | NULL | → `mezzi.id` |
| `esito` | varchar(2) |  | \\N |  |
| `gravita` | varchar(6) |  | '' |  |
| `nota` | text | sì | NULL |  |
| `anomalia_id` | int(11) | sì | NULL | → `str_anomalie.id` |

Univoci: `(visita_id, voce_id, mezzo_id)`

Relazioni: `anomalia_id` → `str_anomalie` (vincolo FK, alla cancellazione: set null); `mezzo_id` → `mezzi` (vincolo FK, alla cancellazione: set null); `visita_id` → `vs_visite` (vincolo FK, alla cancellazione: cascade); `voce_id` → `vs_voci` (vincolo FK, alla cancellazione: restrict)

### `vs_visite`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `anno` | smallint(6) |  | \\N |  |
| `numero` | int(11) | sì | NULL |  |
| `data` | date |  | \\N |  |
| `ora` | time | sì | NULL |  |
| `tipo` | varchar(14) |  | 'programmata' |  |
| `squadra_id` | int(11) | sì | NULL | → `str_prog_squadre.id` |
| `cantiere_id` | int(11) | sì | NULL | → `cantieri.id` |
| `luogo` | varchar(200) |  | '' |  |
| `ispettore_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `ispettore` | varchar(120) |  | '' |  |
| `preposto_id` | int(11) | sì | NULL | → `dipendenti.id` |
| `preposto` | varchar(120) |  | '' |  |
| `assenti` | varchar(255) |  | '' |  |
| `altri_presenti` | varchar(400) |  | '' |  |
| `note` | text | sì | NULL |  |
| `sospensione` | tinyint(1) |  | 0 |  |
| `bozza` | tinyint(1) |  | 0 |  |
| `lat` | decimal(10,7) | sì | NULL |  |
| `lon` | decimal(10,7) | sì | NULL |  |
| `fonte` | varchar(10) |  | 'gestionale' |  |
| `uuid` | char(36) | sì | NULL |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Univoci: `(azienda_id, anno, numero)`; `(uuid)`

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict); `cantiere_id` → `cantieri` (vincolo FK, alla cancellazione: set null); `ispettore_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `preposto_id` → `dipendenti` (vincolo FK, alla cancellazione: set null); `squadra_id` → `str_prog_squadre` (vincolo FK, alla cancellazione: set null)

### `vs_voci`



| Colonna | Tipo | Null | Default | Note |
|---|---|---|---|---|
| `id` | int(11) |  | \\N | **PK** auto |
| `azienda_id` | int(11) |  | \\N | → `aziende.id` |
| `ambito` | varchar(8) |  | 'cantiere' |  |
| `gruppo` | varchar(60) |  | '' |  |
| `testo` | varchar(200) |  | \\N |  |
| `guida` | varchar(400) |  | '' |  |
| `gravita` | varchar(6) |  | 'media' |  |
| `auto` | varchar(12) |  | '' |  |
| `ordine` | smallint(6) |  | 0 |  |
| `attivo` | tinyint(1) |  | 1 |  |
| `creato` | datetime |  | current_timestamp() |  |
| `creato_da` | varchar(60) |  | '' |  |
| `aggiornato` | datetime | sì | NULL |  |
| `aggiornato_da` | varchar(60) |  | '' |  |

Relazioni: `azienda_id` → `aziende` (vincolo FK, alla cancellazione: restrict)

