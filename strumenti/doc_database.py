#!/usr/bin/env python3
"""Genera docs/DATABASE.md dalla struttura reale del database (copia locale allo stesso schema di produzione).
Tabelle, colonne, chiavi, vincoli (FK) e relazioni logiche (colonne *_id senza vincolo), con diagrammi Mermaid per area."""
import subprocess, re, collections, sys

DB = sys.argv[2] if len(sys.argv) > 2 else 'struttura_prod'
OUT = sys.argv[1] if len(sys.argv) > 1 else '/home/claude/repo/igsait/docs/DATABASE.md'

def q(sql):
    r = subprocess.run(['mysql', '-N', '-B', '-uroot', DB, '-e', sql], capture_output=True, text=True, check=True).stdout
    return [l.split('\t') for l in r.splitlines() if l]

schema = q("SELECT valore FROM impostazioni WHERE chiave='schema'")[0][0]
TAB = [r[0] for r in q("SELECT table_name FROM information_schema.tables WHERE table_schema='%s' AND table_type='BASE TABLE' ORDER BY 1" % DB)]
COL = collections.defaultdict(list)
for t, c, ty, nul, dflt, key, extra in q("SELECT table_name, column_name, column_type, is_nullable, IFNULL(column_default,'\\\\N'), column_key, extra FROM information_schema.columns WHERE table_schema='%s' ORDER BY table_name, ordinal_position" % DB):
    COL[t].append(dict(c=c, ty=ty, nul=nul == 'YES', d=None if dflt == '\\N' else dflt, key=key, extra=extra))
PK = collections.defaultdict(list)
for t, c in q("SELECT table_name, column_name FROM information_schema.key_column_usage WHERE table_schema='%s' AND constraint_name='PRIMARY' ORDER BY table_name, ordinal_position" % DB):
    PK[t].append(c)
FK = collections.defaultdict(list)   # t -> [(col, ref_table, ref_col, on_delete)]
for t, c, rt, rc, dr in q("""SELECT k.table_name, k.column_name, k.referenced_table_name, k.referenced_column_name, r.delete_rule
    FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name
    WHERE k.table_schema='%s' AND k.referenced_table_name IS NOT NULL ORDER BY 1, 2""" % DB):
    FK[t].append((c, rt, rc, dr))
UK = collections.defaultdict(list)
for t, n, cols in q("SELECT table_name, index_name, GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema='%s' AND non_unique=0 AND index_name<>'PRIMARY' GROUP BY table_name, index_name" % DB):
    UK[t].append(cols.replace(',', ', '))

# colonne *_id senza vincolo: tabella a cui puntano (relazione logica gestita dal programma)
LOGICHE = {'azienda_id': 'aziende', 'divisione_id': 'divisioni', 'cliente_id': 'clienti', 'cliente_fatt_id': 'clienti', 'cantiere_id': 'cantieri',
    'canone_id': 'canoni', 'budget_id': 'budget_ore', 'contratto_id': 'contratti', 'dipendente_id': 'dipendenti', 'destinazione_id': 'destinazioni',
    'servizio_id': 'servizi', 'area_id': 'aree', 'utente_id': 'utenti', 'articolo_id': 'articoli', 'fornitore_id': 'fornitori', 'conto_id': 'piano_conti',
    'conto_ricavo_id': 'piano_conti', 'frequenza_id': 'frequenze_fatturazione', 'richiesta_id': 'richieste_extra', 'rapportino_id': 'rapportini',
    'preventivo_id': 'preventivi', 'listino_id': 'listini', 'rda_id': 'rda', 'segnalazione_id': 'segnalazioni', 'allegato_id': 'allegati',
    'tipo_allegato_id': 'doc_categorie', 'modello_id': 'contratti_modelli', 'import_id': 'prj_import_excel', 'insieme_a': 'budget_ore',
    'committente_id': 'clienti', 'categoria_id': 'doc_categorie', 'padre_id': None, 'assunzione_id': 'assunzioni', 'tipo_id': 'tipi_segnalazione'}

AREE = [
 ('Organizzazione, utenti e permessi', 'Aziende, divisioni (Facility, Strade), utenti con accessi per divisione, ruoli e permessi, aree di visibilità, flussi autorizzativi, sicurezza e registro.',
  ['aziende', 'divisioni', 'utenti', 'utenti_aziende', 'utenti_accessi', 'utenti_programmi', 'ruoli', 'ruoli_div', 'permessi', 'permessi_div', 'aree', 'flussi',
   'dispositivi_fidati', 'login_tentativi', 'impostazioni', 'registro', 'notifiche']),
 ('Anagrafiche', 'Clienti (anche committenti delle Strade), destinazioni, contatti, dipendenti, servizi, fornitori e articoli.',
  ['clienti', 'destinazioni', 'contatti', 'dipendenti', 'servizi', 'fornitori', 'tipi_fornitore', 'articoli', 'articoli_fornitori', 'documenti_cliente', 'tipi_allegato']),
 ('Contratti, canoni, budget ore e assunzioni', 'Il contratto è la testata: sotto ci sono i canoni (con importo e fatturazione), sotto ogni canone i budget ore (mese teorico di 28 giorni) e sotto ogni budget i dipendenti previsti (assunzioni). Il cantiere è l\'anagrafica del luogo di lavoro.',
  ['contratti', 'contratti_stati', 'contratti_modelli', 'cantieri', 'canoni', 'frequenze_fatturazione', 'budget_ore', 'assunzioni', 'assunzioni_sommati', 'budget_mat']),
 ('Rilevazione ore e paghe', 'Stato mensile di ogni cantiere (con la fotografia del mese quando è inserito), righe aggiunte nel mese, ore scritte a mano, assenze, giustificativi, festivi, costi del personale e paghe.',
  ['stato_mese', 'righe_mese', 'celle_manuali', 'assenze_giornata', 'giustificativi', 'festivi', 'costi_orari', 'costi_mensili', 'paghe_mese']),
 ('Extra, segnalazioni e commerciale', 'Richieste extra con righe e rapportini (ore collegate alla rilevazione), segnalazioni, preventivi con modelli e stati, listini.',
  ['richieste_extra', 'posta_arrivo', 'richiesta_righe', 'rapportini', 'collegamenti_extra', 'attivita_extra', 'segnalazioni', 'segnalazioni_stati', 'tipi_segnalazione',
   'preventivi', 'preventivi_stati', 'preventivi_modelli', 'listini', 'listino_righe']),
 ('Fatturazione e contabilità analitica', 'Rate dei canoni fatturate (con calcolo della quota parte), movimenti analitici per cantiere, mesi chiusi, piano dei conti, import dell\'analitica di Project.',
  ['rate_fatturazione', 'movimenti_analitici', 'mesi_analitica', 'piano_conti', 'prj_analitica', 'prj_import_excel', 'prj_vds_map']),
 ('Acquisti (RdA)', 'Richieste d\'acquisto con righe, fornitori interpellati, offerte, eventi del flusso autorizzativo e messaggi.',
  ['rda', 'rda_righe', 'rda_fornitori', 'rda_offerte', 'rda_eventi', 'rda_messaggi']),
 ('Strade e autostrade', 'Accordi quadro, attuativi e ODL (tre tabelle separate, senza albero) e cantieri della divisione Strade, collegati con tre campi.',
  ['str_accordi_quadro', 'str_attuativi', 'str_odl', 'str_cantieri', 'str_voci', 'str_listini', 'str_listino_righe', 'str_mezzi', 'str_attrezzature', 'str_prestazioni', 'str_prest_righe', 'str_costi_orari', 'str_contabilita']),
 ('Personale Strade', 'Anagrafica del personale della divisione Strade (separata dai dipendenti Facility), documenti con storico, formazione, abilitazioni e permessi a manovre.',
  ['str_dipendenti', 'str_dip_aree', 'str_dip_doc', 'str_doc_tipi', 'str_tabelle', 'str_alloggi', 'str_ccnl', 'str_ccnl_livelli', 'str_risorsa_abilitazioni']),
 ('Documenti e allegati', 'Tutti i file caricati (allegati, con tipo e riferimento), archivio documentale con categorie a due livelli e collegamenti a più oggetti.',
  ['allegati', 'documenti_link', 'doc_categorie', 'tipi_allegato']),
]

DESC = {
 'aziende': 'Aziende del gruppo (es. IGSA, IGSA FM). Quasi tutti i dati sono separati per azienda (colonna azienda_id).',
 'divisioni': 'Divisioni di ogni azienda: Facility Management, Strade e autostrade.',
 'utenti': 'Utenti del programma (password cifrata, ruolo generale: admin = amministratore generale).',
 'utenti_aziende': 'Aziende in cui lavora un utente (admin = amministratore di quell\'azienda).',
 'utenti_accessi': 'Accesso dell\'utente a una divisione: ruolo, area di visibilità, sola lettura.',
 'utenti_programmi': 'Accessi ai programmi (struttura precedente alle divisioni).',
 'ruoli': 'Ruoli (struttura precedente alle divisioni).', 'ruoli_div': 'Ruoli di ogni divisione (direttore, gestore, amministrazione, …).',
 'permessi': 'Permessi per ruolo e funzione (struttura precedente).', 'permessi_div': 'Permessi di ogni ruolo per funzione nella divisione: N nessuno, L lettura, M modifica.',
 'aree': 'Aree (gruppi di visibilità) di azienda e divisione: un utente con area vede solo i cantieri di quell\'area.',
 'flussi': 'Flussi autorizzativi della divisione (es. approvazione acquisti), passi in JSON.',
 'dispositivi_fidati': 'Dispositivi su cui l\'utente ha scelto di non ripetere il codice via email.', 'login_tentativi': 'Tentativi di accesso (blocco dopo troppi errori).',
 'impostazioni': 'Parametri chiave/valore: versione dello schema, email, modelli, maggiorazione rate non piene, chiave di aggiornamento remoto (cifrata), casella delle richieste da email per azienda (posta_in_<azienda>, password e chiave AI cifrate), cliente segnaposto delle richieste da email.',
 'registro': 'Registro delle operazioni (chi, cosa, quando).', 'notifiche': 'Notifiche agli utenti (es. RdA da approvare).',
 'clienti': 'Clienti; sono anche clienti di fatturazione e committenti della divisione Strade.', 'destinazioni': 'Destinazioni (sedi/stabilimenti) dei clienti.',
 'contatti': 'Contatti (persona, ruolo, email) di clienti, fornitori o altri oggetti: tipo + ref_id.', 'dipendenti': 'Anagrafica dei dipendenti.',
 'servizi': 'Tipi di servizio (pulizie, facchinaggio, …).', 'fornitori': 'Fornitori.', 'tipi_fornitore': 'Tipologie dei fornitori.',
 'articoli': 'Articoli (materiali, DPI, prestazioni) con codici.', 'articoli_fornitori': 'Codici e prezzi degli articoli presso i fornitori.',
 'documenti_cliente': 'Documenti dell\'anagrafica cliente con date (inizio, fine, rinnovo) e flag ISTAT.', 'tipi_allegato': 'Tipi di allegato (richiesta extra o cliente).',
 'contratti': 'Contratti: testata di canoni, budget e assunzioni; numero/anno, cliente, cliente di fatturazione, durata, stato, testo e allegati scritti, maggiorazione rate non piene.',
 'contratti_stati': 'Storico degli stati del contratto (bozza, inviato, firmato, …).', 'contratti_modelli': 'Modello del contratto a versioni (valido da una data).',
 'cantieri': 'Anagrafica del cantiere (luogo di lavoro): cliente, destinazione, area, servizio, date, regola dei festivi, codice project.',
 'canoni': 'Canoni mensili del cantiere dentro un contratto: importo, frequenza e modalità di fatturazione, conto di ricavo, periodo.',
 'frequenze_fatturazione': 'Frequenze di fatturazione (mensile, bimestrale, …) in mesi.',
 'budget_ore': 'Budget ore di un canone: mese teorico di 28 giorni (JSON), periodo, eventuale budget a cui è unito in rilevazione (insieme_a).',
 'assunzioni': 'Dipendenti previsti sul budget (ore del mese teorico, periodo).', 'assunzioni_sommati': 'Altri budget su cui conta un dipendente previsto (budget sommati).',
 'budget_mat': 'Budget materiali/attrezzature per cantiere e articolo.',
 'stato_mese': 'Stato mensile del cantiere in rilevazione (da inserire, inserito, …) con la fotografia del mese in JSON.',
 'righe_mese': 'Dipendenti aggiunti nel mese a un cantiere, con la riga di budget su cui contano.', 'celle_manuali': 'Valori scritti a mano nella rilevazione (riga, giorno, valore o codice).',
 'assenze_giornata': 'Assenze di giornata intera (ferie, malattia, …) valide su tutti i cantieri del dipendente.', 'giustificativi': 'Codici di assenza e ore lavorate con codice.',
 'festivi': 'Festivi aggiuntivi (generali o per cantiere).', 'costi_orari': 'Costo orario del dipendente per mese.', 'costi_mensili': 'Costo mensile del dipendente.',
 'paghe_mese': 'Dati preparati per le paghe del mese (JSON).',
 'richieste_extra': 'Richieste di lavori extra del cliente (con preventivo, importo, budget ore, stato). Stato "da_controllare" per quelle arrivate per email (origine = email, email_mittente, email_id per non importarle due volte, riconoscimento = come sono stati ricavati cliente e cantiere).', 'posta_arrivo': 'Posta in arrivo della casella unica delle richieste da email (fuori dalle aziende): mail importate con testo, allegati salvati (JSON), suggerimento = cliente/cantiere riconosciuti in ogni azienda e azienda suggerita; stato da_smistare/smistata/scartata; creata_come = richiesta o segnalazione, con azienda_id e richiesta_id o segnalazione_id di ciò che è stato creato.', 'richiesta_righe': 'Righe (articoli/prestazioni) della richiesta extra.',
 'rapportini': 'Rapportini di intervento delle richieste extra o segnalazioni.', 'collegamenti_extra': 'Ore della rilevazione (cantiere, riga, giorno) collegate a un rapportino.',
 'attivita_extra': 'Attività extra (struttura storica, sostituita dalle richieste extra).', 'segnalazioni': 'Segnalazioni (reclami, non conformità, guasti).',
 'segnalazioni_stati': 'Storico degli stati delle segnalazioni.', 'tipi_segnalazione': 'Tipi di segnalazione.',
 'preventivi': 'Preventivi (offerte) con revisioni, valori e stato; evasi con un contratto o una richiesta extra.', 'preventivi_stati': 'Storico degli stati dei preventivi.',
 'preventivi_modelli': 'Modello del preventivo a versioni.', 'listini': 'Listini prezzi (per cliente o cantiere).', 'listino_righe': 'Righe dei listini.',
 'rate_fatturazione': 'Rate di canone segnate come fatturate (periodo, importo, numero e data fattura, calcolo della quota parte, cliente di fatturazione, contratto).',
 'movimenti_analitici': 'Movimenti della contabilità analitica per cantiere (ricavi dei canoni, costi del personale, manuali).', 'mesi_analitica': 'Mesi dell\'analitica generati e chiusi.',
 'piano_conti': 'Piano dei conti dell\'analitica (ricavi e costi).', 'prj_analitica': 'Righe dell\'analitica importate da Project (centri di costo, voci di spesa).',
 'prj_import_excel': 'Importazioni dell\'analitica di Project.', 'prj_vds_map': 'Corrispondenza tra voci di spesa di Project e conti del piano.',
 'rda': 'Richieste d\'acquisto (RdA).', 'rda_righe': 'Righe dell\'RdA.', 'rda_fornitori': 'Fornitori interpellati per l\'RdA.', 'rda_offerte': 'Offerte ricevute.',
 'rda_eventi': 'Eventi del flusso autorizzativo dell\'RdA.', 'rda_messaggi': 'Messaggi (chat) dell\'RdA.',
 'str_accordi_quadro': 'Strade: accordi quadro del committente (codice, CIG/CUP, importo, date, stato, listino_id).', 'str_attuativi': 'Strade: attuativi del committente; aq_id = accordo quadro richiamato; listino_id = listino collegato.', 'str_odl': 'Strade: ordini di lavoro (ODL); att_id = attuativo richiamato; codice_committente = numero ODL del cliente; listino_id.', 'str_voci': 'Strade: voci di elenco prezzi (codice, descrizione, unità di misura), distinte dagli articoli di magazzino.', 'str_listini': 'Strade: listini dell elenco prezzi con % di ribasso; si collegano ad accordi quadro, attuativi o ODL (colonna listino_id) e valgono per i loro cantieri.', 'str_mezzi': 'Strade: anagrafica dei mezzi (codice, descrizione, targa, tipo).', 'str_attrezzature': 'Strade: anagrafica delle attrezzature (codice, descrizione, matricola, tipo).', 'str_prestazioni': 'Strade: documenti prestazione (uno o più per giorno e cantiere, numero P anno/n): data di esecuzione, descrizione e meteo del giorno da Open-Meteo (min/max, condizioni, pioggia, vento, link, dati orari in meteo_dati; la scheda SVG è tra gli allegati str_prest).', 'str_prest_righe': 'Strade: righe del documento prestazione: personale (dipendente e ore), mezzo e attrezzatura (ore), materiale (da magazzino, da mezzo, da ordine o DDT del fornitore) e noleggio, con quantità, U.M., costo unitario, fornitore e documento.', 'str_costi_orari': 'Strade: costo orario per mese e anno di ogni dipendente, mezzo e attrezzatura (genere + ref_id); valorizza le ore dei documenti prestazione.', 'str_contabilita': 'Strade: contabilità del cantiere per giorno sulle voci di elenco prezzi: quantità, prezzo e ribasso copiati dal listino del cantiere al salvataggio (origine manuale o ai).', 'str_dipendenti': 'Personale Strade: anagrafica (codice Project, cognome, nome, CF, nascita, cittadinanza, contatti, indirizzo di residenza, mansione e dettagli, alloggio, area principale, taglie, stato in forza/cessato). I campi indicati nell impostazione str_campi_sensibili_<azienda> sono visibili solo con il permesso dei dati sensibili.', 'str_dip_aree': 'Personale Strade: aree del dipendente (più di una): decidono quali capi cantiere lo vedono.', 'str_dip_doc': 'Personale Strade: documenti del dipendente con storico: data, scadenza, data prevista, stato, numero, ore, livello, rischio, tronco, accordo quadro/attuativo (permessi a manovre), CCNL e livello (assunzione), categorie della patente, giudizio e limitazioni (visita medica, ordine di servizio); padre_id collega proroghe/variazioni all assunzione.', 'str_doc_tipi': 'Personale Strade: tipi di documento configurabili: gruppo, campi usati, validità in mesi, sensibile (visibile solo con il permesso dei dati sensibili), colonna nel riepilogo; speciale = comportamento di sistema (patente, assunzione, variazione, visita, ods, permesso); categoria_id = sottocategoria della gestione documentale (sotto Personale e mezzi).', 'str_tabelle': 'Personale Strade: valori tabellati (mansioni, dettagli mansione, cittadinanze, comuni/stati di nascita con codice catastale, taglie).', 'str_alloggi': 'Personale Strade: alloggi aziendali.', 'str_ccnl': 'Personale Strade: CCNL con variante territoriale (testo allegato).', 'str_ccnl_livelli': 'Personale Strade: livelli e qualifiche del CCNL.', 'str_risorsa_abilitazioni': 'Strade: abilitazioni documentali richieste per usare un mezzo o un attrezzatura (tipo di documento ed eventuale categoria di patente).', 'str_listino_righe': 'Strade: prezzo di ogni voce nel listino (il netto si ottiene applicando il ribasso del listino).', 'str_cantieri': 'Strade: cantieri del committente, collegati con tre campi indipendenti ad accordo quadro (aq_id), attuativo (att_id) e ODL (odl_id); gruppo (area).',
 'allegati': 'Tutti i file caricati: tipo (contratto, richiesta, documento, …) + ref_id, nome, dimensione, azienda e divisione; categoria_id (archivio) e tipo_allegato_id (sottocategoria di doc_categorie per allegati di richieste e rapportini).',
 'documenti_link': 'Collegamenti di un documento dell\'archivio a più oggetti (cliente, cantiere, contratto, …).', 'doc_categorie': 'Categorie e sottocategorie di tutti i documenti (due livelli). ambito: archivio, cliente (tipi dei documenti dei clienti, con campi_contratto) o richiesta (tipi degli allegati delle richieste extra, con in_fatturazione).',
 'tipi_allegato': 'Tipi di allegato della versione precedente: dalla v81 sono sottocategorie di doc_categorie (tipo_vecchio_id); tabella conservata solo come storico.',
 'storico_modifiche': 'Storico delle modifiche alle anagrafiche: chi, quando, operazione e per ogni campo il valore prima e dopo (JSON).',
}

def relazioni(t):
    out = []
    fkc = {c for c, *_ in FK[t]}
    for c, rt, rc, dr in FK[t]: out.append((c, rt, 'vincolo FK' + (', alla cancellazione: ' + dr.lower() if dr else '')))
    for col in COL[t]:
        c = col['c']
        if c in fkc or c in PK[t] and len(PK[t]) == 1: continue
        rt = LOGICHE.get(c, 'x')
        if c == 'padre_id': rt = t
        if rt and rt != 'x' and rt in TAB: out.append((c, rt, 'relazione logica (gestita dal programma)'))
    return out

L = [f'# Database IgsaFacility', '', f'Documentazione generata dalla struttura reale del database, **schema {schema}** ({len(TAB)} tabelle). '
     'Si rigenera a ogni versione che cambia il database.', '',
     '- Motore MySQL/MariaDB, tabelle InnoDB, testo utf8mb4. Date in `DATE`, orari in UTC.',
     '- Le migrazioni sono in `lib/core.php` (`aggiorna_schema()`, blocchi `if ($v < NN)`); la storia delle versioni dello schema è in [SVILUPPI.md](SVILUPPI.md).',
     '- **Vincolo FK**: relazione imposta dal database. **Relazione logica**: colonna che punta a un\'altra tabella ma è controllata dal programma (nessun vincolo).',
     '- Molti dati sono separati per azienda (`azienda_id`); gli oggetti polimorfici usano `tipo` + `ref_id` (allegati, contatti).', '',
     '## Mappa principale', '', 'Il cuore del Facility Management: chi è il cliente, dove si lavora, con quale contratto, quante ore sono previste e chi le fa.', '',
     '```mermaid', 'erDiagram',
     '    clienti ||--o{ contratti : "cliente (e cliente di fatturazione)"',
     '    clienti ||--o{ cantieri : "cliente"',
     '    destinazioni ||--o{ cantieri : "destinazione"',
     '    contratti ||--o{ canoni : "testata"',
     '    cantieri ||--o{ canoni : "luogo"',
     '    canoni ||--o{ budget_ore : "ore previste (28 gg)"',
     '    budget_ore ||--o{ assunzioni : "dipendenti previsti"',
     '    dipendenti ||--o{ assunzioni : "dipendente"',
     '    budget_ore |o--o{ budget_ore : "insieme_a"',
     '    cantieri ||--o{ stato_mese : "rilevazione del mese"',
     '    cantieri ||--o{ righe_mese : "dipendenti aggiunti"',
     '    canoni ||--o{ rate_fatturazione : "rate fatturate"',
     '    cantieri ||--o{ movimenti_analitici : "analitica"',
     '    richieste_extra ||--o{ rapportini : "interventi"',
     '    preventivi |o--o| contratti : "evaso con"',
     '```', '',
     '## Indice', '']
for i, (nome, _, tabs) in enumerate(AREE, 1):
    L.append(f'{i}. [{nome}](#{re.sub(r"[^a-z0-9 -]", "", nome.lower()).replace(" ", "-")}) — ' + ', '.join(f'`{t}`' for t in tabs if t in TAB))
altre = [t for t in TAB if not any(t in a[2] for a in AREE)]
if altre: L.append(f'{len(AREE) + 1}. Altre tabelle — ' + ', '.join(f'`{t}`' for t in altre))
L.append('')

def er(tabs):
    ids = set(tabs); righe = []; ent = set()
    for t in tabs:
        for c, rt, tipo in relazioni(t):
            if rt == t: continue
            lab = c + ('' if tipo.startswith('vincolo') else ' (logica)')
            righe.append(f'    {rt} ||--o{{ {t} : "{lab}"'); ent.update([t, rt])
    if not righe: return []
    return ['```mermaid', 'erDiagram'] + sorted(set(righe)) + ['```', '']

for nome, intro, tabs in AREE + ([('Altre tabelle', '', altre)] if altre else []):
    tabs = [t for t in tabs if t in TAB]
    L += [f'## {nome}', '', intro, ''] + er(tabs)
    for t in tabs:
        L += [f'### `{t}`', '', DESC.get(t, ''), '']
        L += ['| Colonna | Tipo | Null | Default | Note |', '|---|---|---|---|---|']
        fk = {c: (rt, rc) for c, rt, rc, _ in FK[t]}
        for col in COL[t]:
            note = []
            if col['c'] in PK[t]: note.append('**PK**')
            if 'auto_increment' in col['extra']: note.append('auto')
            if col['c'] in fk: note.append(f'→ `{fk[col["c"]][0]}.{fk[col["c"]][1]}`')
            elif col['c'] in LOGICHE and LOGICHE[col['c']] in TAB and col['c'] not in PK[t]: note.append(f'→ `{LOGICHE[col["c"]]}` (logica)')
            d = '' if col['d'] is None else str(col['d']).replace('|', '\\|')
            L.append(f"| `{col['c']}` | {col['ty'].replace('|', '/')} | {'sì' if col['nul'] else ''} | {d} | {' '.join(note)} |")
        if UK[t]: L += ['', 'Univoci: ' + '; '.join(f'`({u})`' for u in UK[t])]
        rel = relazioni(t)
        if rel: L += ['', 'Relazioni: ' + '; '.join(f'`{c}` → `{rt}` ({tipo})' for c, rt, tipo in rel)]
        L.append('')
open(OUT, 'w').write('\n'.join(L) + '\n')
print(OUT, len(TAB), 'tabelle, schema', schema, sum(len(v) for v in FK.values()), 'vincoli FK')
