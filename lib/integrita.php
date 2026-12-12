<?php
/**
 * Integrità dei dati: dove è usato un record (blocco delle cancellazioni), validazioni formali
 * (partita IVA, codice fiscale, codice SDI, IBAN, email), controllo di unicità e verifica complessiva
 * (pagina Amministrazione → Controllo integrità e aggiorna.php azione "integrita").
 */
if (!defined('PREVISTO')) { http_response_code(403); exit; }

/**
 * Per ogni tabella: chi la usa. [tabella, condizione SQL con ? = id, etichetta singolare, etichetta plurale].
 * Se uno di questi conteggi è > 0 il record non si cancella (si disattiva).
 */
const USI_RECORD = [
    'clienti' => [
        ['md_teste', 'cliente_id = ?', 'documento (ordine, DDT, fattura)', 'documenti (ordini, DDT, fatture)'],
        ['str_segn_doc', 'cliente_id = ?', 'documento di schemi segnaletici', 'documenti di schemi segnaletici'],
        ['destinazioni', 'cliente_id = ?', 'destinazione (sede)', 'destinazioni (sedi)'],
        ['cantieri', 'cliente_id = ?', 'cantiere', 'cantieri'],
        ['cantieri', 'cliente_fatt_id = ?', 'cantiere come cliente di fatturazione', 'cantieri come cliente di fatturazione'],
        ['v_contratti', 'cliente_id = ?', 'contratto', 'contratti'],
        ['v_contratti', 'cliente_fatt_id = ?', 'contratto come cliente di fatturazione', 'contratti come cliente di fatturazione'],
        ['v_preventivi', 'cliente_id = ?', 'preventivo', 'preventivi'],
        ['v_richieste_extra', 'cliente_id = ? OR cliente_fatt_id = ?', 'richiesta extra', 'richieste extra'],
        ['v_segnalazioni', 'cliente_id = ?', 'segnalazione', 'segnalazioni'],
        ['listini', 'cliente_id = ?', 'listino', 'listini'],
        ['v_documenti_cliente', 'cliente_id = ?', 'documento del cliente', 'documenti del cliente'],
        ['rate_fatturazione', 'cliente_fatt_id = ?', 'rata fatturata', 'rate fatturate'],
        ['movimenti_analitici', 'cliente_id = ? OR cliente_fatt_id = ?', 'movimento di analitica', 'movimenti di analitica'],
        ['str_accordi_quadro', 'committente_id = ?', 'accordo quadro (Strade)', 'accordi quadro (Strade)'],
        ['str_attuativi', 'committente_id = ?', 'attuativo (Strade)', 'attuativi (Strade)'],
        ['str_odl', 'committente_id = ?', 'ODL (Strade)', 'ODL (Strade)'],
        ['allegati_link', "oggetto = 'cliente' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'cantieri' => [
        ['canoni', 'cantiere_id = ?', 'canone (con budget e assunzioni)', 'canoni (con budget e assunzioni)'],
        ['assunzioni', 'cantiere_id = ?', 'dipendente previsto', 'dipendenti previsti'],
        ['stato_mese', "cantiere_id = ? AND stato <> 'da_inserire'", 'mese inserito o controllato', 'mesi inseriti o controllati'],
        ['righe_mese', 'cantiere_id = ?', 'dipendente aggiunto in un mese', 'dipendenti aggiunti nei mesi'],
        ['ore_registro', 'cantiere_id = ?', 'ora registrata', 'ore registrate'],
        ['v_rapportini', 'cantiere_id = ?', 'rapportino', 'rapportini'],
        ['v_richieste_extra', 'cantiere_id = ?', 'richiesta extra', 'richieste extra'],
        ['v_segnalazioni', 'cantiere_id = ?', 'segnalazione', 'segnalazioni'],
        ['listini', 'cantiere_id = ?', 'listino', 'listini'],
        ['budget_mat', 'cantiere_id = ?', 'riga di budget materiali', 'righe di budget materiali'],
        ['rate_fatturazione', 'cantiere_id = ?', 'rata fatturata', 'rate fatturate'],
        ['movimenti_analitici', 'cantiere_id = ?', 'movimento di analitica', 'movimenti di analitica'],
        ['collegamenti_extra', 'cantiere_id = ?', 'ora collegata a un rapportino', 'ore collegate a rapportini'],
        ['allegati_link', "oggetto = 'cantiere' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
        ['v_str_prestazioni', 'cantiere_id = ?', 'documento prestazione', 'documenti prestazione'], ['str_contabilita', 'cantiere_id = ?', 'riga di contabilità', 'righe di contabilità'], ['allegati_link', "oggetto = 'str_cantiere' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'dipendenti' => [
        ['assunzioni', 'dipendente_id = ?', 'previsto su un budget', 'previsti su budget'],
        ['righe_mese', 'dipendente_id = ?', 'riga aggiunta in un mese', 'righe aggiunte nei mesi'],
        ['costi', "genere = 'dipendente' AND ref_id = ?", 'costo', 'costi'],
        ['movimenti_analitici', 'dipendente_id = ?', 'movimento di analitica', 'movimenti di analitica'],
        ['assenze_giornata', 'dipendente_id = ?', 'assenza registrata', 'assenze registrate'],
        ['allegati_link', "oggetto = 'dipendente' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
        ['str_prog_membri', 'dipendente_id = ?', 'squadra programmata', 'squadre programmate'], ['v_str_prest_righe', 'dipendente_id = ? OR operatore_id = ?', 'riga di documento prestazione', 'righe di documenti prestazione'], ['v_str_dip_doc', 'dipendente_id = ?', 'documento', 'documenti'], ['allegati_link', "oggetto = 'str_dipendente' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'destinazioni' => [
        ['cantieri', 'destinazione_id = ?', 'cantiere', 'cantieri'],
        ['v_richieste_extra', 'destinazione_id = ?', 'richiesta extra', 'richieste extra'],
        ['v_segnalazioni', 'destinazione_id = ?', 'segnalazione', 'segnalazioni'],
        ['movimenti_analitici', 'destinazione_id = ?', 'movimento di analitica', 'movimenti di analitica'],
        ['allegati_link', "oggetto = 'destinazione' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'contratti' => [
        ['canoni', 'contratto_id = ?', 'canone', 'canoni'],
        ['rate_fatturazione', 'contratto_id = ?', 'rata fatturata', 'rate fatturate'],
        ['v_preventivi', 'contratto_id = ?', 'preventivo collegato', 'preventivi collegati'],
        ['allegati_link', "oggetto = 'contratto' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'listini' => [['richiesta_righe', 'listino_id = ?', 'riga di richiesta extra', 'righe di richieste extra'], ['str_accordi_quadro', 'listino_id = ?', 'accordo quadro', 'accordi quadro'], ['str_attuativi', 'listino_id = ?', 'attuativo', 'attuativi'], ['str_odl', 'listino_id = ?', 'ODL', 'ODL']],
    'utenti' => [
        ['v_rda', 'richiedente_id = ?', 'richiesta d\'acquisto', 'richieste d\'acquisto'],
        ['rda_eventi', 'utente_id = ?', 'passaggio di approvazione', 'passaggi di approvazione'],
        ['rda_messaggi', 'utente_id = ?', 'messaggio', 'messaggi'],
        ['v_segnalazioni', 'responsabile_id = ?', 'segnalazione come responsabile', 'segnalazioni come responsabile'],
    ],
    'fornitori' => [
        ['md_teste', 'fornitore_id = ?', 'documento (ordine, DDT, fattura)', 'documenti (ordini, DDT, fatture)'],
        ['v_str_prest_righe', 'fornitore_id = ?', 'riga di documento prestazione (Strade)', 'righe di documenti prestazione (Strade)'],
        ['rda_fornitori', 'fornitore_id = ?', 'richiesta d\'acquisto', 'richieste d\'acquisto'],
        ['rda_offerte', 'fornitore_id = ?', 'offerta', 'offerte'],
        ['v_rda', 'fornitore_prop_id = ?', 'proposta in richiesta d\'acquisto', 'proposte in richieste d\'acquisto'],
        ['articoli_fornitori', 'fornitore_id = ?', 'codice articolo del fornitore', 'codici articolo del fornitore'],
        ['listini', 'fornitore_id = ?', 'listino del fornitore', 'listini del fornitore'],
        ['articoli_ultimo_acquisto', 'fornitore_id = ?', 'ultimo prezzo d\'acquisto', 'ultimi prezzi d\'acquisto'],
        ['allegati_link', "oggetto = 'fornitore' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'articoli' => [
        ['md_righe', 'articolo_id = ?', 'riga di documento di magazzino o acquisto (RdA comprese)', 'righe di documenti di magazzino o acquisto (RdA comprese)'],
        ['str_movimenti', 'articolo_id = ?', 'movimento di magazzino', 'movimenti di magazzino'],
        ['art_web', 'articolo_id = ?', 'ricerca in rete', 'ricerche in rete'], ['forn_prezzi_portale', 'articolo_id = ?', 'prezzo dal portale del fornitore', 'prezzi dal portale del fornitore'],   // v364
        ['v_str_prest_righe', 'articolo_id = ?', 'riga di documento prestazione (Strade)', 'righe di documenti prestazione (Strade)'],
        ['budget_mat', 'articolo_id = ?', 'riga di budget materiali', 'righe di budget materiali'],
        ['listino_righe', 'articolo_id = ?', 'riga di listino', 'righe di listino'],
        ['richiesta_righe', 'articolo_id = ?', 'riga di richiesta extra', 'righe di richieste extra'],
        ['str_contabilita', 'voce_id = ?', 'riga di contabilità', 'righe di contabilità'],
        ['md_righe', 'voce_id = ?', 'riga di documento con la voce di elenco prezzi', 'righe di documenti con la voce di elenco prezzi'],
        ['sto_cont_righe', 'articolo_id = ?', 'riga dello storico contabilità del committente', 'righe dello storico contabilità del committente'],
        ['allegati_link', "oggetto = 'articolo' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'servizi' => [
        ['cantieri_facility', 'servizio_id = ?', 'cantiere', 'cantieri'],
        ['v_richieste_extra', 'servizio_id = ?', 'richiesta extra', 'richieste extra'],
        ['movimenti_analitici', 'servizio_id = ?', 'movimento di analitica', 'movimenti di analitica'],
    ],
    'frequenze_fatturazione' => [
        ['canoni', 'frequenza_id = ?', 'canone', 'canoni'],
        ['cantieri_facility', 'frequenza_id = ?', 'cantiere', 'cantieri'],
    ],
    'piano_conti' => [
        ['movimenti_analitici', 'conto_id = ?', 'movimento di analitica', 'movimenti di analitica'],
        ['articoli', 'conto_id = ?', 'articolo', 'articoli'],
        ['canoni', 'conto_ricavo_id = ?', 'canone', 'canoni'],
        ['cantieri_facility', 'conto_ricavo_id = ?', 'cantiere', 'cantieri'],
        ['prj_vds_map', 'conto_id = ?', 'voce di spesa di Project', 'voci di spesa di Project'],
    ],
    'doc_categorie' => [
        ['doc_categorie', 'padre_id = ?', 'sottocategoria', 'sottocategorie'],
        ['allegati', 'categoria_id = ?', 'documento', 'documenti'],
        ['v_documenti_cliente', 'tipo_allegato_id = ?', 'documento del cliente', 'documenti del cliente'],
    ],
    'tipi_segnalazione' => [['v_segnalazioni', 'tipo_id = ?', 'segnalazione', 'segnalazioni']],
    'tipi_fornitore' => [['fornitori_tipi', 'tipo_id = ?', 'fornitore', 'fornitori']],
    'richieste_extra' => [
        ['v_rapportini', 'richiesta_id = ?', 'rapportino', 'rapportini'],
        ['v_preventivi', 'richiesta_id = ?', 'preventivo collegato', 'preventivi collegati'],
        ['v_segnalazioni', 'richiesta_id = ?', 'segnalazione collegata', 'segnalazioni collegate'],
        ['allegati_link', "oggetto = 'richiesta' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'segnalazioni' => [
        ['v_rapportini', 'segnalazione_id = ?', 'rapportino', 'rapportini'],
        ['allegati_link', "oggetto = 'segnalazione' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'preventivi' => [
        ['v_contratti', 'id = (SELECT contratto_id FROM v_preventivi WHERE id = ?)', 'contratto che lo evade', 'contratti che lo evadono'],
        ['v_richieste_extra', 'id = (SELECT richiesta_id FROM v_preventivi WHERE id = ?)', 'richiesta extra che lo evade', 'richieste extra che lo evadono'],
        ['allegati_link', "oggetto = 'preventivo' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio'],
    ],
    'str_accordi_quadro' => [['str_attuativi', 'aq_id = ?', 'attuativo', 'attuativi'], ['cantieri_strade', 'aq_id = ?', 'cantiere', 'cantieri'], ['allegati_link', "oggetto = 'str_aq' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio']],
    'str_attuativi' => [['str_odl', 'att_id = ?', 'ODL', 'ODL'], ['cantieri_strade', 'att_id = ?', 'cantiere', 'cantieri'], ['allegati_link', "oggetto = 'str_att' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio']],
    'str_doc_tipi' => [['v_str_dip_doc', 'tipo_id = ?', 'documento di dipendente', 'documenti di dipendenti'], ['str_risorsa_abilitazioni', 'tipo_id = ?', 'abilitazione richiesta da mezzi o attrezzature', 'abilitazioni richieste da mezzi o attrezzature']],
    'str_alloggi' => [['al_assegnazioni', 'alloggio_id = ?', 'assegnazione', 'assegnazioni']],
    'str_ccnl' => [['v_str_dip_doc', 'ccnl_livello_id IN (SELECT id FROM str_ccnl_livelli WHERE ccnl_id = ?)', 'assunzione', 'assunzioni']],
    'str_tabelle' => [['dipendenti', '? IN (luogo_nascita_id, cittadinanza_id, mansione_id, taglia_scarpe_id, taglia_giubbotto_id, taglia_maglia_id, taglia_pantaloni_id)', 'dipendente', 'dipendenti']],
    'mezzi' => [['v_str_prest_righe', 'mezzo_id = ?', 'riga di documento prestazione', 'righe di documenti prestazione'], ['str_prog_risorse', "genere = 'mezzo' AND ref_id = ?", 'squadra programmata', 'squadre programmate'], ['mezzi', 'padre_id = ?', 'attrezzatura montata (gru)', 'attrezzature montate (gru)'], ['str_bt', 'mezzo_id = ?', 'BT', 'BT'], ['documenti_mezzi', 'mezzo_id = ?', 'documento del mezzo', 'documenti del mezzo']],
    'attrezzature' => [['v_str_prest_righe', 'attrezzatura_id = ?', 'riga di documento prestazione', 'righe di documenti prestazione'], ['str_prog_risorse', "genere = 'attrezzatura' AND ref_id = ?", 'squadra programmata', 'squadre programmate'], ['documenti_mezzi', 'attrezzatura_id = ?', "documento dell'attrezzatura", "documenti dell'attrezzatura"]],
    'str_voci' => [['listino_righe', 'articolo_id = ?', 'riga di listino', 'righe di listino'], ['str_contabilita', 'voce_id = ?', 'riga di contabilità', 'righe di contabilità']],
    'off_officine' => [['off_mezzi', 'garanzia_officina_id = ?', 'mezzo con la garanzia presso questa officina', 'mezzi con la garanzia presso questa officina']],   // v350
    'off_controlli' => [['off_pass_dotazioni', 'controllo_id = ?', 'dotazione registrata', 'dotazioni registrate'], ['off_pass_foto', 'controllo_id = ?', 'foto registrata', 'foto registrate']],   // v357
    'off_lavorazioni' => [['off_rda_righe', 'lavorazione_id = ?', 'riga di preventivo dell\'officina esterna', 'righe di preventivi dell\'officina esterna']],   // v356
    'str_odl' => [['cantieri_strade', 'odl_id = ?', 'cantiere', 'cantieri'], ['allegati_link', "oggetto = 'str_odl' AND ref_id = ?", 'documento dell\'archivio', 'documenti dell\'archivio']],
];

/** Dove è usato il record: ['3 contratti', '1 rapportino', …] (vuoto = non usato). */
function usi_record(string $tab, int $id): array
{
    $out = []; $visti = [];
    foreach (USI_RECORD[$tab] ?? [] as [$t, $cond, $s, $p]) {
        if (!tabella_esiste($t)) continue;   // v350: tabelle tolte o rinominate (str_bt non esiste più: l'eliminazione di un mezzo dava errore)
        $st = db()->prepare("SELECT COUNT(*) FROM `$t` WHERE $cond");
        $st->execute(array_fill(0, substr_count($cond, '?'), $id));
        $n = (int)$st->fetchColumn();
        if ($n) $out[] = "$n " . ($n === 1 ? $s : $p);
        if (preg_match('/^(\w+) = \?$/', $cond, $m)) $visti["$t.{$m[1]}"] = 1;
    }
    // anche i vincoli del database che bloccano la cancellazione (stesse regole nel programma e nel database)
    foreach (fk_figli($tab) as [$t, $c]) {
        if (isset($visti["$t.$c"])) continue;
        $n = (int)db()->query("SELECT COUNT(*) FROM `$t` WHERE `$c` = " . (int)$id)->fetchColumn();
        if ($n) $out[] = "$n " . tab_etichetta($t);
    }
    return $out;
}
/** Blocca la cancellazione di un record usato altrove, dicendo dove. */
function verifica_eliminabile(string $tab, int $id, string $cosa, string $invece = 'segnalo come non attivo invece di eliminarlo'): void
{
    $u = usi_record($tab, $id);
    if ($u) errore(ucfirst($cosa) . ' è usato in: ' . implode(', ', $u) . ". Non si può eliminare: $invece.");
}

/* ---------------- validazioni formali ---------------- */
function piva_valida(string $v): bool
{
    $v = strtoupper(str_replace([' ', '.', '-'], '', $v));
    if (preg_match('/^[A-Z]{2}/', $v) && !str_starts_with($v, 'IT')) return (bool)preg_match('/^[A-Z]{2}[A-Z0-9]{2,13}$/', $v);   // partita IVA estera: solo formato
    if (str_starts_with($v, 'IT')) $v = substr($v, 2);
    if (!preg_match('/^\d{11}$/', $v)) return false;
    $s = 0;
    for ($i = 0; $i < 11; $i++) { $c = (int)$v[$i]; if ($i % 2) { $c *= 2; if ($c > 9) $c -= 9; } $s += $c; }
    return $s % 10 === 0;
}
function cf_valido(string $v): bool
{
    $v = strtoupper(str_replace(' ', '', $v));
    if (preg_match('/^\d{11}$/', $v)) return piva_valida($v);   // codice fiscale numerico (società)
    if (!preg_match('/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/', $v)) return false;
    $disp = ['0' => 1, '1' => 0, '2' => 5, '3' => 7, '4' => 9, '5' => 13, '6' => 15, '7' => 17, '8' => 19, '9' => 21, 'A' => 1, 'B' => 0, 'C' => 5, 'D' => 7, 'E' => 9, 'F' => 13, 'G' => 15, 'H' => 17, 'I' => 19,
        'J' => 21, 'K' => 2, 'L' => 4, 'M' => 18, 'N' => 20, 'O' => 11, 'P' => 3, 'Q' => 6, 'R' => 8, 'S' => 12, 'T' => 14, 'U' => 16, 'V' => 10, 'W' => 22, 'X' => 25, 'Y' => 24, 'Z' => 23];
    $s = 0;
    for ($i = 0; $i < 15; $i++) { $c = $v[$i]; $s += $i % 2 ? (ctype_digit($c) ? (int)$c : ord($c) - 65) : $disp[$c]; }
    return chr(65 + $s % 26) === $v[15];
}
function sdi_valido(string $v): bool { return (bool)preg_match('/^[A-Z0-9]{6,7}$/', strtoupper($v)); }   // 7 caratteri (privati) o 6 (PA)
function iban_valido(string $v): bool
{
    $v = strtoupper(str_replace(' ', '', $v));
    if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $v)) return false;
    if (str_starts_with($v, 'IT') && strlen($v) !== 27) return false;
    $n = ''; foreach (str_split(substr($v, 4) . substr($v, 0, 4)) as $c) $n .= ctype_alpha($c) ? (string)(ord($c) - 55) : $c;
    $r = 0; foreach (str_split($n, 7) as $p) $r = (int)(($r . $p) % 97);
    return $r === 1;
}
/**
 * Controlli di un'anagrafica (clienti o fornitori) al salvataggio: formato di partita IVA, codice fiscale, SDI, email,
 * e che partita IVA / codice fiscale non siano già usati nella stessa azienda. I valori già salvati e non cambiati non vengono ricontrollati.
 */
function controlla_anagrafica(string $tab, array $c, int $id, string $cosa = 'cliente'): void
{
    $prima = [];
    if ($id) { $st = db()->prepare("SELECT * FROM `$tab` WHERE id = ?"); $st->execute([$id]); $prima = $st->fetch() ?: []; }
    $cambiato = fn($k) => isset($c[$k]) && $c[$k] !== '' && (string)$c[$k] !== (string)($prima[$k] ?? '');
    if ($cambiato('partita_iva') && !piva_valida($c['partita_iva'])) errore('Partita IVA non valida: controlla le cifre (il codice di controllo non torna).');
    if ($cambiato('codice_fiscale') && !cf_valido($c['codice_fiscale'])) errore('Codice fiscale non valido: controlla i caratteri (il carattere di controllo non torna).');
    if ($cambiato('codice_sdi') && !sdi_valido($c['codice_sdi'])) errore('Codice destinatario SDI non valido: deve avere 7 caratteri (6 per la Pubblica Amministrazione).');
    if ($cambiato('iban') && !iban_valido($c['iban'])) errore('IBAN non valido: controlla le cifre di controllo e la lunghezza.');
    foreach (['email' => 'Email', 'pec' => 'PEC'] as $k => $n) if ($cambiato($k) && !filter_var($c[$k], FILTER_VALIDATE_EMAIL)) errore("$n non valida.");
    foreach (['partita_iva' => 'questa partita IVA', 'codice_fiscale' => 'questo codice fiscale'] as $k => $n) {
        if (($c[$k] ?? '') === '') continue;
        $st = db()->prepare("SELECT ragione_sociale FROM `$tab` WHERE azienda_id = ? AND REPLACE(UPPER($k), 'IT', '') = REPLACE(UPPER(?), 'IT', '') AND id <> ? LIMIT 1");
        $st->execute([AZ(), $c[$k], $id]);
        if ($x = $st->fetchColumn()) errore("Esiste già un $cosa con $n: \"$x\". Usa quello invece di crearne uno nuovo.");
    }
}

/**
 * Verifica complessiva dei dati: doppioni, collegamenti rotti, dati formalmente errati, date incoerenti.
 * Restituisce [['area','problema','n','esempi'=>[...]]]. Con $dettagli = false gli esempi sono solo id (nessun dato personale).
 */
/** v369: a quale tabella punta ref_id per ogni tipo di allegato ([tabella, colonna]; null = file senza oggetto, come i documenti della gestione documentale). */
const INT_ALLEGATI_RIF = [
    'richiesta' => ['richieste_extra', 'id'], 'rapportino' => ['rapportini', 'id'], 'cliente' => ['v_documenti_cliente', 'id'], 'prev_stampa' => ['preventivi', 'id'], 'prev_corredo' => ['preventivi', 'id'],
    'prev_pdf' => ['preventivi', 'id'], 'segnalazione' => ['segnalazioni', 'id'], 'contr_stampa' => ['contratti', 'id'], 'contr_corredo' => ['contratti', 'id'], 'contr_pdf' => ['contratti', 'id'],
    'documento' => null, 'str_aq' => ['str_accordi_quadro', 'id'], 'str_att' => ['str_attuativi', 'id'], 'str_odl' => ['str_odl', 'id'], 'str_prest' => ['str_prestazioni', 'id'],
    'str_dipdoc' => ['v_str_dip_doc', 'id'], 'str_ccnl' => ['str_ccnl', 'id'], 'str_cantiere' => ['cantieri', 'id'], 'str_fornitore' => ['fornitori', 'id'], 'art_tecnica' => ['articoli', 'id'],
    'art_sicurezza' => ['articoli', 'id'], 'artf_tecnica' => ['articoli_fornitori', 'id'], 'artf_sicurezza' => ['articoli_fornitori', 'id'], 'rda' => ['rda', 'id'], 'str_hr_rich' => ['str_hr_richieste', 'id'],
    'str_hr_modello' => ['str_hr_modelli', 'id'], 'str_hr_firma' => ['utenti', 'id'], 'str_hr_lettera' => ['str_hr_lettere', 'id'], 'str_prog' => ['str_prog_squadre', 'id'], 'str_anomalia' => ['str_anomalie', 'id'],
    'str_mezzo' => ['mezzi', 'id'], 'str_segn' => ['str_segn_doc', 'id'], 'str_segn_img' => ['str_segn_righe', 'id'], 'str_mezzodoc' => ['v_mz_doc', 'id'], 'mz_modello' => ['mezzi_modelli', 'id'],
    'nomina' => ['nomine', 'id'], 'fi_refresh' => ['fi_refresh', 'evento_id'], 'ns_spesa' => ['md_righe', 'id'], 'sol_controllo' => ['sol_controlli', 'id'], 'sol_doc' => ['attrezzature', 'id'],
    'vs_visita' => ['vs_visite', 'id'], 'vs_foto' => ['vs_righe', 'id'], 'vs_firma' => ['vs_visite', 'id'], 'cd_richiesta' => ['cd_richieste', 'id'], 'cd_pratica' => ['cd_pratiche', 'id'],
    'mag_arrivo' => ['mag_arrivi', 'id'], 'art_indizio' => ['art_indizi', 'id'], 'mag_lotto' => ['mag_lotti', 'id'], 'aw_doc' => ['art_web_proposte', 'id'], 'off_pass' => ['off_passaggi', 'id'], 'off_firma' => ['off_passaggi', 'id'],
];
/** v369: a quale tabella punta ref_id dei contatti per tipo (null = nessun oggetto). */
/** v370: codici che il programma usa nella configurazione dei documenti anche prima che il tipo venga creato (RdA, e i tipi creati quando si attiva la loro funzione). */
const INT_MD_PREDISPOSTI = ['RDA', 'RP', 'CP', 'NS', 'PRN', 'RPN', 'LIF', 'RO', 'SAL', 'LR'];
const INT_CONTATTI_RIF = ['fornitore' => 'fornitori', 'cliente' => 'clienti', 'centro' => 'str_centri', 'str_aq' => 'str_accordi_quadro'];
function controlli_integrita(bool $dettagli = true): array
{
    $pdo = db(); $out = [];
    $az = []; foreach ($pdo->query('SELECT id, nome FROM aziende') as $r) $az[(int)$r['id']] = $r['nome'];
    $add = function (string $area, string $problema, array $righe, callable $et) use (&$out, $dettagli) {
        if (!$righe) return;
        $out[] = ['area' => $area, 'problema' => $problema, 'n' => count($righe), 'esempi' => array_map(fn($r) => $dettagli ? $et($r) : '#' . ($r['id'] ?? ''), array_slice($righe, 0, 30))];
    };
    $saltati = [];
    $q = function (string $sql) use ($pdo, &$saltati) { try { return $pdo->query($sql)->fetchAll(); } catch (Throwable $e) { $saltati[] = mb_substr($e->getMessage(), 0, 120); return []; } };
    $nAz = fn($r) => isset($r['azienda_id']) ? ' (' . ($az[(int)$r['azienda_id']] ?? '?') . ')' : '';

    // doppioni
    foreach (['clienti' => 'Clienti', 'fornitori' => 'Fornitori'] as $t => $n) foreach (['partita_iva' => 'partita IVA', 'codice_fiscale' => 'codice fiscale'] as $c => $cn) {
        // non sono doppioni i committenti distinti del gestionale Strade con la stessa partita IVA (es. strutture territoriali ANAS): tutti con il loro codice del gestionale
        $add('Doppioni', "$n con la stessa $cn", $q("SELECT MIN(id) id, azienda_id, REPLACE(UPPER($c), 'IT', '') v, GROUP_CONCAT(ragione_sociale ORDER BY id SEPARATOR ' / ') nomi FROM `$t` WHERE $c <> '' GROUP BY azienda_id, REPLACE(UPPER($c), 'IT', '')
            HAVING COUNT(*) > 1 AND SUM(COALESCE(note, '') LIKE '%Codice nel gestionale:%') < COUNT(*)"),
            fn($r) => "{$r['v']}: {$r['nomi']}" . $nAz($r));
    }
    $add('Doppioni', 'Clienti con la stessa ragione sociale', $q("SELECT MIN(id) id, azienda_id, ragione_sociale v, COUNT(*) n FROM clienti GROUP BY azienda_id, LOWER(TRIM(ragione_sociale)) HAVING COUNT(*) > 1"), fn($r) => "{$r['v']} ({$r['n']} volte)" . $nAz($r));
    $add('Doppioni', 'Cantieri con lo stesso nome', $q("SELECT MIN(id) id, azienda_id, nome v, COUNT(*) n FROM v_cantieri_facility GROUP BY azienda_id, LOWER(TRIM(nome)) HAVING COUNT(*) > 1"), fn($r) => "{$r['v']} ({$r['n']} volte)" . $nAz($r));
    $add('Doppioni', 'Utenti con la stessa email', $q("SELECT MIN(id) id, email v, GROUP_CONCAT(username SEPARATOR ', ') u FROM utenti WHERE email <> '' GROUP BY LOWER(email) HAVING COUNT(*) > 1"), fn($r) => "{$r['v']}: {$r['u']}");
    foreach (STR_TABELLE as $tp => $tab) $add('Doppioni', 'Codici di ' . LIVELLI_STR[$tp] . ' (Strade) ripetuti per lo stesso committente', $q("SELECT MIN(id) id, azienda_id, codice v FROM $tab WHERE codice <> '' GROUP BY azienda_id, committente_id, LOWER(codice) HAVING COUNT(*) > 1"), fn($r) => $r['v'] . $nAz($r));

    // collegamenti rotti (relazioni senza vincolo nel database)
    $orf = [
        ['canoni', 'contratto_id', 'contratti', 'Canoni collegati a un contratto che non esiste'],
        ['assunzioni', 'budget_id', 'budget_ore', 'Dipendenti previsti su un budget che non esiste'],
        ['budget_ore', 'insieme_a', 'budget_ore', 'Budget "insieme" a un budget che non esiste'],
        ['righe_mese', 'budget_id', 'budget_ore', 'Dipendenti aggiunti nel mese su un budget che non esiste'],
        ['rate_fatturazione', 'canone_id', 'canoni', 'Rate fatturate di un canone che non esiste più'],
        ['rate_fatturazione', 'contratto_id', 'contratti', 'Rate fatturate di un contratto che non esiste'],
        ['v_contratti', 'cliente_fatt_id', 'clienti', 'Contratti con un cliente di fatturazione che non esiste'],
        ['v_preventivi', 'cliente_id', 'clienti', 'Preventivi di un cliente che non esiste'],
        ['v_preventivi', 'contratto_id', 'contratti', 'Preventivi evasi da un contratto che non esiste'],
        ['movimenti_analitici', 'canone_id', 'canoni', 'Movimenti di analitica di un canone che non esiste più'],
        ['movimenti_analitici', 'cliente_id', 'clienti', 'Movimenti di analitica di un cliente che non esiste'],
        ['collegamenti_extra', 'cantiere_id', 'cantieri', 'Ore collegate a rapportini di un cantiere che non esiste'],
        ['utenti_accessi', 'area_id', 'aree', 'Accessi utente con un\'area che non esiste', 'utente_id'],
        ['allegati', 'categoria_id', 'doc_categorie', 'Documenti in una categoria che non esiste'],
        ['notifiche', 'rda_id', 'rda', 'Notifiche di richieste d\'acquisto che non esistono'],
    ];
    foreach ($orf as $o) { [$t, $c, $p, $txt] = $o; $idc = $o[4] ?? 'id'; $add('Collegamenti rotti', $txt, $q("SELECT x.$idc AS id FROM `$t` x LEFT JOIN `$p` y ON y.id = x.$c WHERE x.$c IS NOT NULL AND x.$c <> 0 AND y.id IS NULL"), fn($r) => "#{$r['id']}"); }
    $add('Collegamenti rotti', 'Canoni senza contratto', $q('SELECT cn.id, k.nome FROM canoni cn JOIN v_cantieri_facility k ON k.id = cn.cantiere_id WHERE cn.contratto_id IS NULL'), fn($r) => "{$r['nome']} (canone #{$r['id']})");
    $add('Collegamenti rotti', 'Assunzioni con dipendente non in anagrafica', $q('SELECT a.id, a.dipendente FROM v_assunzioni a LEFT JOIN dipendenti d ON d.id = a.dipendente_id WHERE d.id IS NULL'), fn($r) => $r['dipendente']);

    // cliente di fatturazione: è quello del cantiere (anche per contratti e richieste extra)
    $add('Fatturazione', 'Contratti con cantieri di clienti di fatturazione diversi', $q("SELECT ct.id, CONCAT(ct.numero, '/', ct.anno) p, ct.azienda_id, GROUP_CONCAT(DISTINCT COALESCE(cf.ragione_sociale, c.ragione_sociale) SEPARATOR ' / ') f
        FROM v_contratti ct JOIN canoni cn ON cn.contratto_id = ct.id JOIN v_cantieri_facility k ON k.id = cn.cantiere_id JOIN clienti c ON c.id = k.cliente_id LEFT JOIN clienti cf ON cf.id = k.cliente_fatt_id
        GROUP BY ct.id HAVING COUNT(DISTINCT COALESCE(k.cliente_fatt_id, k.cliente_id)) > 1"), fn($r) => "Contratto {$r['p']}: {$r['f']}" . $nAz($r));
    $add('Fatturazione', 'Contratti con un cliente di fatturazione diverso da quello dei loro cantieri', $q("SELECT ct.id, CONCAT(ct.numero, '/', ct.anno) p, ct.azienda_id, x.ragione_sociale a, MIN(COALESCE(cf.ragione_sociale, c.ragione_sociale)) b
        FROM v_contratti ct JOIN clienti x ON x.id = ct.cliente_fatt_id JOIN canoni cn ON cn.contratto_id = ct.id JOIN v_cantieri_facility k ON k.id = cn.cantiere_id JOIN clienti c ON c.id = k.cliente_id LEFT JOIN clienti cf ON cf.id = k.cliente_fatt_id
        WHERE ct.cliente_fatt_id IS NOT NULL GROUP BY ct.id HAVING SUM(COALESCE(k.cliente_fatt_id, k.cliente_id) <> ct.cliente_fatt_id) > 0"), fn($r) => "Contratto {$r['p']}: sul contratto {$r['a']}, sui cantieri {$r['b']}" . $nAz($r));
    $add('Fatturazione', 'Richieste extra aperte con un cliente di fatturazione diverso da quello del cantiere', $q("SELECT q.id, q.anno, q.numero, q.azienda_id FROM v_richieste_extra q JOIN v_cantieri_facility k ON k.id = q.cantiere_id
        WHERE q.stato NOT IN ('chiusa', 'annullata', 'fatturata') AND q.cliente_fatt_id IS NOT NULL AND q.cliente_fatt_id <> COALESCE(k.cliente_fatt_id, k.cliente_id)"), fn($r) => sprintf('Richiesta %d/%03d', $r['anno'], $r['numero']) . $nAz($r));

    // dati formalmente errati
    foreach (['clienti' => 'Clienti', 'fornitori' => 'Fornitori'] as $t => $n) {
        $R = $q("SELECT id, azienda_id, ragione_sociale, partita_iva, codice_fiscale, email, pec" . ($t === 'clienti' ? ', codice_sdi' : ', iban') . " FROM `$t`");
        $add('Dati non validi', "$n con partita IVA non valida", array_values(array_filter($R, fn($r) => $r['partita_iva'] !== '' && !piva_valida($r['partita_iva']))), fn($r) => "{$r['ragione_sociale']}: {$r['partita_iva']}" . $nAz($r));
        $add('Dati non validi', "$n con codice fiscale non valido", array_values(array_filter($R, fn($r) => $r['codice_fiscale'] !== '' && !cf_valido($r['codice_fiscale']))), fn($r) => "{$r['ragione_sociale']}: {$r['codice_fiscale']}" . $nAz($r));
        $add('Dati non validi', "$n con email o PEC non valida", array_values(array_filter($R, fn($r) => ($r['email'] !== '' && !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) || ($r['pec'] !== '' && !filter_var($r['pec'], FILTER_VALIDATE_EMAIL)))), fn($r) => $r['ragione_sociale'] . $nAz($r));
        if ($t === 'clienti') $add('Dati non validi', 'Clienti con codice destinatario SDI non valido', array_values(array_filter($R, fn($r) => $r['codice_sdi'] !== '' && !sdi_valido($r['codice_sdi']))), fn($r) => "{$r['ragione_sociale']}: {$r['codice_sdi']}" . $nAz($r));
        else $add('Dati non validi', 'Fornitori con IBAN non valido', array_values(array_filter($R, fn($r) => $r['iban'] !== '' && !iban_valido($r['iban']))), fn($r) => $r['ragione_sociale'] . $nAz($r));
    }
    $add('Dati non validi', 'Dipendenti con codice fiscale non valido', array_values(array_filter($q("SELECT id, azienda_id, nominativo, codice_fiscale FROM dipendenti WHERE codice_fiscale <> ''"), fn($r) => !cf_valido((string)$r['codice_fiscale']))), fn($r) => "{$r['nominativo']}: {$r['codice_fiscale']}" . $nAz($r));
    $add('Dati non validi', 'Utenti attivi senza email (non ricevono il codice di accesso)', $q("SELECT id, username FROM utenti WHERE attivo = 1 AND email = ''"), fn($r) => $r['username']);

    // date incoerenti
    foreach ([['cantieri', 'descrizione', 'eff_inizio', 'eff_fine', 'Cantieri'], ['canoni', 'descrizione', 'inizio', 'fine', 'Canoni'], ['budget_ore', 'descrizione', 'inizio', 'fine', 'Budget ore'],
              ['assunzioni', 'dipendente', 'inizio', 'fine', 'Dipendenti previsti'], ['v_contratti', 'oggetto', 'decorrenza', 'scadenza', 'Contratti']] as [$t, $n, $i, $f, $et])
        $add('Date incoerenti', "$et con data fine precedente alla data inizio", $q("SELECT id, $n v, $i i, $f f FROM `$t` WHERE $i IS NOT NULL AND $f IS NOT NULL AND $f < $i"), fn($r) => trim("{$r['v']} #{$r['id']}") . ': ' . date('d/m/Y', strtotime($r['i'])) . ' → ' . date('d/m/Y', strtotime($r['f'])));
    $add('Date incoerenti', 'Budget ore fuori dal periodo del loro canone', $q('SELECT b.id, k.nome FROM budget_ore b JOIN canoni cn ON cn.id = b.canone_id JOIN v_cantieri_facility k ON k.id = b.cantiere_id
        WHERE (b.inizio IS NOT NULL AND cn.fine IS NOT NULL AND b.inizio > cn.fine) OR (b.fine IS NOT NULL AND cn.inizio IS NOT NULL AND b.fine < cn.inizio)'), fn($r) => "{$r['nome']} (budget #{$r['id']})");
    $add('Date incoerenti', 'Canoni dello stesso cantiere e contratto con periodi sovrapposti', $q("SELECT a.id, k.nome, a.inizio i1, a.fine f1, b.inizio i2, b.fine f2 FROM canoni a JOIN canoni b ON b.cantiere_id = a.cantiere_id AND b.id > a.id AND IFNULL(b.contratto_id, 0) = IFNULL(a.contratto_id, 0)
        AND IFNULL(b.descrizione, '') = IFNULL(a.descrizione, '') JOIN v_cantieri_facility k ON k.id = a.cantiere_id
        WHERE (a.fine IS NULL OR b.inizio IS NULL OR b.inizio <= a.fine) AND (b.fine IS NULL OR a.inizio IS NULL OR a.inizio <= b.fine)"), fn($r) => "{$r['nome']}: canoni #{$r['id']} e successivo con la stessa descrizione");

    // v354: nessuna giacenza sotto zero (magazzini e furgoni, articoli che movimentano il magazzino)
    $add('Magazzino', 'Giacenze sotto zero (magazzini e furgoni)', $q("SELECT CONCAT(z.t, z.i, '-', z.articolo_id) id, z.t, z.i, a.azienda_id, a.codice, SUM(z.q) g FROM (SELECT a_tipo t, a_id i, articolo_id, quantita q FROM str_movimenti WHERE a_tipo IN ('magazzino', 'mezzo')
        UNION ALL SELECT da_tipo, da_id, articolo_id, -quantita FROM str_movimenti WHERE da_tipo IN ('magazzino', 'mezzo')) z JOIN articoli a ON a.id = z.articolo_id WHERE a.movimenta = 1 GROUP BY z.t, z.i, z.articolo_id HAVING SUM(z.q) < -0.0005"),
        fn($r) => "{$r['codice']} ({$r['t']} #{$r['i']}): " . str_replace('.', ',', (string)round((float)$r['g'], 3)) . $nAz($r));
    // v369: riferimenti «per tipo» (senza chiave esterna possibile): allegati, contatti e costi che puntano a qualcosa che non c'è più. Un tipo nuovo senza regola si segnala.
    $tipiAll = array_column($q('SELECT tipo id, COUNT(*) n FROM allegati GROUP BY tipo'), 'n', 'id'); $orf = []; $senza = [];
    foreach ($tipiAll as $tp => $n) { if (!array_key_exists($tp, INT_ALLEGATI_RIF)) { $senza[] = ['id' => $tp, 'n' => $n]; continue; } $rif = INT_ALLEGATI_RIF[$tp]; if ($rif === null) continue;
        [$tab, $col] = $rif; if (!tabella_esiste($tab)) continue;
        foreach ($q("SELECT a.id, a.tipo, a.ref_id, a.azienda_id FROM allegati a WHERE a.tipo = " . $pdo->quote($tp) . " AND NOT EXISTS (SELECT 1 FROM `$tab` o WHERE o.`$col` = a.ref_id)") as $r) $orf[] = $r; }
    $add('Collegamenti', 'File allegati a qualcosa che non esiste più', $orf, fn($r) => "file #{$r['id']} ({$r['tipo']} #{$r['ref_id']})" . $nAz($r));
    $add('Collegamenti', 'Tipi di allegato senza regola per il controllo dei collegamenti (da aggiungere in INT_ALLEGATI_RIF)', $senza, fn($r) => "{$r['id']} ({$r['n']} file)");
    $ct = []; foreach ($q("SELECT id, tipo, ref_id FROM contatti") as $r) { $tab = INT_CONTATTI_RIF[$r['tipo']] ?? false;
        if ($tab === false) { $ct[] = $r + ['p' => 'tipo senza regola']; continue; } if ($tab && !$pdo->query("SELECT 1 FROM `$tab` WHERE id = " . (int)$r['ref_id'])->fetchColumn()) $ct[] = $r + ['p' => 'collegato a qualcosa che non esiste']; }
    $add('Collegamenti', 'Contatti collegati a qualcosa che non esiste (o di tipo senza regola)', $ct, fn($r) => "contatto #{$r['id']} ({$r['tipo']} #{$r['ref_id']}): {$r['p']}");
    $add('Collegamenti', 'Costi di dipendenti, mezzi o attrezzature che non esistono', $q("SELECT c.id, c.genere, c.ref_id, c.azienda_id FROM costi c WHERE NOT EXISTS (SELECT 1 FROM dipendenti x WHERE c.genere = 'dipendente' AND x.id = c.ref_id)
        AND NOT EXISTS (SELECT 1 FROM mezzi x WHERE c.genere = 'mezzo' AND x.id = c.ref_id) AND NOT EXISTS (SELECT 1 FROM attrezzature x WHERE c.genere = 'attrezzatura' AND x.id = c.ref_id)"), fn($r) => "costo #{$r['id']} ({$r['genere']} #{$r['ref_id']})" . $nAz($r));
    // v370: le liste di codici della configurazione dei documenti (evade, evasione libera, causali) devono indicare tipi e causali che esistono
    if (tabella_esiste('md_tipi')) { $MT = []; foreach ($q('SELECT azienda_id, codice FROM md_tipi') as $r) $MT[0][$r['codice']] = 1;   // un tipo predisposto per un'azienda che non lo usa ancora (es. FF evade RP) va bene se il tipo esiste nel programma
        $MC = []; if (tabella_esiste('md_causali')) foreach ($q('SELECT azienda_id, codice FROM md_causali') as $r) $MC[$r['azienda_id']][$r['codice']] = 1;
        $bad = []; foreach ($q("SELECT id, azienda_id, codice, evadibile_da, " . (colonna_esiste('md_tipi', 'evasione_libera') ? 'evasione_libera' : "''") . " evasione_libera, causali FROM md_tipi") as $r) {
            foreach (['evadibile_da' => 'evade', 'evasione_libera' => 'evasione libera'] as $c => $et) foreach (array_filter(explode(',', (string)$r[$c])) as $x) if (!in_array($x, INT_MD_PREDISPOSTI, true) && !isset($MT[0][$x])) $bad[] = $r + ['p' => "$et: $x"];
            foreach (array_filter(explode(',', (string)$r['causali'])) as $x) if (!isset($MC[$r['azienda_id']][$x])) $bad[] = $r + ['p' => "causale: $x"]; }
        $add('Collegamenti', 'Tipi di documento che indicano un tipo o una causale che non esiste', $bad, fn($r) => "{$r['codice']}: {$r['p']}" . $nAz($r)); }
    // v367: sostituzioni degli articoli. Ogni tabella collegata agli articoli deve avere una regola (una tabella nuova senza regola blocca le sostituzioni).
    if (function_exists('as_attivo') && as_attivo()) {
        $add('Magazzino', 'Tabelle collegate agli articoli senza regola per la sostituzione (da classificare in AS_REGOLE)', array_values(array_map(fn($x) => ['id' => $x['t'] . '.' . $x['c']], array_filter(as_collegamenti(), fn($x) => $x['regola'] === 'da_classificare'))), fn($r) => $r['id']);
        $add('Magazzino', 'Articoli sostituiti ancora in uso', $q("SELECT s.id, v.codice, v.azienda_id FROM art_sostituzioni s JOIN articoli v ON v.id = s.vecchio_id WHERE s.stato = 'attiva' AND v.attivo = 1"), fn($r) => $r['codice'] . $nAz($r));
        $add('Magazzino', 'Giacenza rimasta su articoli sostituiti', $q("SELECT CONCAT(z.t, z.i, '-', z.articolo_id) id, z.t, z.i, a.codice, a.azienda_id, SUM(z.q) g FROM (SELECT a_tipo t, a_id i, articolo_id, quantita q FROM str_movimenti WHERE a_tipo <> 'esterno'
            UNION ALL SELECT da_tipo, da_id, articolo_id, -quantita FROM str_movimenti WHERE da_tipo <> 'esterno') z JOIN articoli a ON a.id = z.articolo_id JOIN art_sostituzioni s ON s.vecchio_id = a.id AND s.stato = 'attiva'
            GROUP BY z.t, z.i, z.articolo_id HAVING ABS(SUM(z.q)) > 0.0005"), fn($r) => "{$r['codice']} ({$r['t']} #{$r['i']}): " . str_replace('.', ',', (string)round((float)$r['g'], 3)) . $nAz($r));
    }
    // v352: prestazioni comuni a stradale e officina
    if (tabella_esiste('str_prest_strade') && colonna_esiste('str_prestazioni', 'genere')) {
        $add('Prestazioni', 'Prestazioni d\'officina con dati stradali (meteo, autostrada, SIV)', $q("SELECT p.id FROM str_prestazioni p JOIN str_prest_strade s ON s.prestazione_id = p.id WHERE p.genere <> 'strada'"), fn($r) => '#' . $r['id']);
        $add('Prestazioni', 'Prestazioni stradali senza i dati stradali', $q("SELECT p.id FROM str_prestazioni p LEFT JOIN str_prest_strade s ON s.prestazione_id = p.id WHERE p.genere = 'strada' AND s.prestazione_id IS NULL"), fn($r) => '#' . $r['id']);
    }
    // v350: officina (regole tra tabelle che il database non può verificare da solo)
    if (tabella_esiste('off_officine')) {
        $add('Officina', 'Proprietario indicato sul mezzo ma il titolo di possesso non lo prevede', $q("SELECT o.mezzo_id id, m.azienda_id, m.codice FROM off_mezzi o JOIN mezzi m ON m.id = o.mezzo_id
            LEFT JOIN mezzi_amm x ON x.mezzo_id = o.mezzo_id LEFT JOIN mezzi_classi c ON c.id = x.possesso_id WHERE o.proprietario_fornitore_id IS NOT NULL AND COALESCE(c.proprietario_per_mezzo, 0) = 0"), fn($r) => $r['codice'] . $nAz($r));
        $add('Officina', 'Garanzia presso un\'officina interna o di un\'altra azienda', $q("SELECT o.mezzo_id id, m.azienda_id, m.codice FROM off_mezzi o JOIN mezzi m ON m.id = o.mezzo_id JOIN off_officine f ON f.id = o.garanzia_officina_id
            WHERE f.tipo <> 'esterna' OR f.azienda_id <> m.azienda_id"), fn($r) => $r['codice'] . $nAz($r));
        $add('Officina', 'Proprietario del mezzo di un\'altra azienda', $q("SELECT o.mezzo_id id, m.azienda_id, m.codice FROM off_mezzi o JOIN mezzi m ON m.id = o.mezzo_id JOIN fornitori f ON f.id = o.proprietario_fornitore_id
            WHERE f.azienda_id <> m.azienda_id"), fn($r) => $r['codice'] . $nAz($r));
        if (tabella_esiste('conv_proprieta'))   // v351: il vecchio testo «Proprietà» diceva un altro titolo; si corregge in Project (il titolo di Project è l'unico)
            $add('Officina', 'Mezzi con il titolo di possesso di Project diverso da quello del vecchio testo «Proprietà» (da verificare in Project)', $q("SELECT m.id, m.azienda_id, m.codice, m.targa, p.testo, c.codice cc FROM conv_proprieta p JOIN mezzi m ON m.id = p.mezzo_id
                JOIN mezzi_amm x ON x.mezzo_id = m.id JOIN mezzi_classi c ON c.id = x.possesso_id WHERE p.congruente = 0 AND x.possesso_id = p.possesso_id"), fn($r) => trim($r['codice'] . ' ' . $r['targa']) . ": in Project {$r['cc']}, il testo diceva «{$r['testo']}»" . $nAz($r));
        if (colonna_esiste('off_mezzi', 'garanzia_fino'))
            $add('Officina', 'Garanzia «fino al» scritta nei dati d\'officina invece che nel documento Garanzia del mezzo', $q("SELECT o.mezzo_id id, m.azienda_id, m.codice FROM off_mezzi o JOIN mezzi m ON m.id = o.mezzo_id WHERE o.garanzia_fino IS NOT NULL"), fn($r) => $r['codice'] . $nAz($r));
        if (tabella_esiste('off_odl')) {   // v353
            $add('Officina', 'Ordini di lavoro di un\'officina interna con la sede diversa da quella dell\'officina', $q("SELECT o.id, h.azienda_id, h.anno, h.numero FROM off_odl o JOIN md_teste h ON h.id = o.testa_id JOIN off_officine f ON f.id = o.officina_id
                JOIN str_magazzini g ON g.id = f.magazzino_id WHERE f.tipo = 'interna' AND NOT (h.area_id <=> g.area_id)"), fn($r) => "ODO {$r['anno']}/{$r['numero']}" . $nAz($r));
            $add('Officina', 'Interventi d\'officina senza ordine di lavoro', $q("SELECT p.id FROM str_prestazioni p LEFT JOIN off_interventi i ON i.prestazione_id = p.id WHERE p.genere = 'officina' AND i.prestazione_id IS NULL"), fn($r) => '#' . $r['id']);
            $add('Officina', 'Interventi su un cantiere diverso da quello dell\'officina', $q("SELECT p.id, h.azienda_id FROM off_interventi i JOIN str_prestazioni p ON p.id = i.prestazione_id JOIN md_teste h ON h.id = p.testa_id JOIN off_odl o ON o.id = i.odl_id
                JOIN off_officine f ON f.id = o.officina_id WHERE NOT (h.cantiere_id <=> f.cantiere_id)"), fn($r) => '#' . $r['id'] . $nAz($r));
            $add('Officina', 'Anomalie collegate a un ordine di lavoro di un altro mezzo', $q("SELECT a.id, a.azienda_id FROM str_anomalie a JOIN off_odl o ON o.id = a.odl_id WHERE NOT (a.mezzo_id <=> o.mezzo_id)"), fn($r) => '#' . $r['id'] . $nAz($r));
            $add('Officina', 'Officine interne senza cantiere per le ore dei meccanici', $q("SELECT id, azienda_id, nome FROM off_officine WHERE tipo = 'interna' AND attivo = 1 AND cantiere_id IS NULL"), fn($r) => $r['nome'] . $nAz($r));
            $add('Officina', 'Cantiere dell\'officina con una posizione diversa da quella dell\'officina', $q("SELECT o.id, o.azienda_id, o.nome FROM off_officine o JOIN str_magazzini g ON g.id = o.magazzino_id JOIN cantieri k ON k.id = o.cantiere_id
                WHERE NOT (ROUND(k.latitudine, 6) <=> g.latitudine AND ROUND(k.longitudine, 6) <=> g.longitudine)"), fn($r) => $r['nome'] . $nAz($r));
        }
        if (tabella_esiste('off_passaggi')) {   // v357: consegna, ritiro e collaudo dell'officina esterna
            $V = "FROM off_passaggi p JOIN md_teste h ON h.id = p.testa_id AND h.stato <> 'annullato'";
            $add('Officina', 'Ritiro senza consegna valida (o collaudo senza ritiro valido)', $q("SELECT p.id, h.azienda_id, h.anno, h.numero $V WHERE p.tipo IN ('ritiro', 'collaudo') AND NOT EXISTS (SELECT 1 FROM off_passaggi x JOIN md_teste hx ON hx.id = x.testa_id AND hx.stato <> 'annullato'
                WHERE x.odl_id = p.odl_id AND x.tipo = IF(p.tipo = 'ritiro', 'consegna', 'ritiro'))"), fn($r) => 'CRM ' . $r['anno'] . '/' . $r['numero'] . $nAz($r));
            $add('Officina', 'Più documenti validi dello stesso tipo (consegna, ritiro o collaudo) per un ordine di lavoro', $q("SELECT p.odl_id id, MAX(h.azienda_id) azienda_id $V GROUP BY p.odl_id, p.tipo HAVING COUNT(*) > 1"), fn($r) => 'ordine #' . $r['id'] . $nAz($r));
            $add('Officina', 'Consegne o ritiri senza la firma dell\'autista', $q("SELECT p.id, h.azienda_id, h.anno, h.numero $V WHERE p.tipo <> 'collaudo' AND NOT EXISTS (SELECT 1 FROM allegati a WHERE a.tipo = 'off_firma' AND a.ref_id = p.id)"), fn($r) => 'CRM ' . $r['anno'] . '/' . $r['numero'] . $nAz($r));
            $add('Officina', 'Consegne o ritiri di ordini di lavoro di un\'officina interna o di un\'altra azienda', $q("SELECT p.id, h.azienda_id, h.anno, h.numero FROM off_passaggi p JOIN md_teste h ON h.id = p.testa_id JOIN off_odl o ON o.id = p.odl_id JOIN md_teste ho ON ho.id = o.testa_id
                JOIN off_officine f ON f.id = o.officina_id WHERE f.tipo <> 'esterna' OR ho.azienda_id <> h.azienda_id"), fn($r) => 'CRM ' . $r['anno'] . '/' . $r['numero'] . $nAz($r));
            $add('Officina', 'Foto o dotazioni con una voce di un\'altra azienda', $q("SELECT p.id, h.azienda_id, h.anno, h.numero FROM off_passaggi p JOIN md_teste h ON h.id = p.testa_id WHERE EXISTS (SELECT 1 FROM off_pass_dotazioni x JOIN off_controlli c ON c.id = x.controllo_id WHERE x.passaggio_id = p.id AND c.azienda_id <> h.azienda_id)
                OR EXISTS (SELECT 1 FROM allegati a JOIN off_pass_foto f ON f.allegato_id = a.id JOIN off_controlli c ON c.id = f.controllo_id WHERE a.tipo = 'off_pass' AND a.ref_id = p.id AND c.azienda_id <> h.azienda_id)"), fn($r) => 'CRM ' . $r['anno'] . '/' . $r['numero'] . $nAz($r));
        }
        if (tabella_esiste('forn_portali')) {   // v359
            $add('Acquisti', 'Portali dei fornitori con un fornitore di un\'altra azienda', $q("SELECT p.id, p.azienda_id, p.nome FROM forn_portali p JOIN fornitori f ON f.id = p.fornitore_id WHERE f.azienda_id <> p.azienda_id"), fn($r) => $r['nome'] . $nAz($r));
            $add('Acquisti', 'Prezzi dal portale su articoli o fornitori di aziende diverse', $q("SELECT p.articolo_id id, a.azienda_id FROM forn_prezzi_portale p JOIN articoli a ON a.id = p.articolo_id JOIN fornitori f ON f.id = p.fornitore_id WHERE a.azienda_id <> f.azienda_id"), fn($r) => 'articolo #' . $r['id'] . $nAz($r));
        }
        if (tabella_esiste('off_odl')) $add('Officina', 'Mezzi con più ordini di lavoro aperti', $q("SELECT o.mezzo_id id, MAX(h.azienda_id) azienda_id FROM off_odl o JOIN md_teste h ON h.id = o.testa_id WHERE h.stato IN ('aperto', 'pronto') GROUP BY o.mezzo_id HAVING COUNT(*) > 1"), fn($r) => 'mezzo #' . $r['id'] . $nAz($r));   // v358
        if (tabella_esiste('off_sollecito_ruoli'))   // v358
            $add('Officina', 'Solleciti destinati a un ruolo che la divisione stradale non ha', $q("SELECT s.id, s.azienda_id, r.ruolo FROM off_sollecito_ruoli r JOIN off_solleciti s ON s.id = r.sollecito_id
                WHERE NOT EXISTS (SELECT 1 FROM ruoli_div x JOIN divisioni d ON d.id = x.divisione_id WHERE d.azienda_id = s.azienda_id AND d.codice = 'strade' AND x.codice = r.ruolo)"), fn($r) => $r['ruolo'] . $nAz($r));
        if (colonna_esiste('rda', 'odl_id')) {   // v356: officina esterna con la RdA
            $add('Officina', 'Richieste d\'acquisto collegate a un ordine di lavoro di un\'officina interna o di un\'altra azienda', $q("SELECT r.id, h.azienda_id, h.anno, h.numero FROM rda r JOIN md_teste h ON h.id = r.testa_id JOIN off_odl o ON o.id = r.odl_id
                JOIN md_teste ho ON ho.id = o.testa_id JOIN off_officine f ON f.id = o.officina_id WHERE f.tipo <> 'esterna' OR ho.azienda_id <> h.azienda_id"), fn($r) => 'RdA ' . $r['anno'] . '/' . $r['numero'] . $nAz($r));
            $add('Officina', 'Righe di lavorazione in documenti che non sono richieste d\'acquisto dell\'officina esterna', $q("SELECT x.riga_id id FROM off_rda_righe x JOIN md_righe r ON r.id = x.riga_id LEFT JOIN rda a ON a.testa_id = r.testa_id
                WHERE a.id IS NULL OR a.odl_id IS NULL"), fn($r) => 'riga #' . $r['id']);
            $add('Officina', 'Ore offerte su righe che non sono lavorazioni dell\'officina esterna', $q("SELECT o.riga_id id FROM rda_offerte o LEFT JOIN off_rda_righe x ON x.riga_id = o.riga_id WHERE o.ore IS NOT NULL AND x.riga_id IS NULL"), fn($r) => 'riga #' . $r['id']);
            $add('Officina', 'Ordini all\'officina esterna confermati a un fornitore diverso da quello dell\'officina dell\'ordine di lavoro', $q("SELECT h.id, h.azienda_id, h.anno, h.numero FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id AND t.codice = 'OF'
                JOIN rda r ON r.id = h.rda_id JOIN off_odl o ON o.id = r.odl_id JOIN off_officine f ON f.id = o.officina_id WHERE h.stato NOT IN ('bozza', 'annullato') AND NOT (h.fornitore_id <=> f.fornitore_id)"), fn($r) => 'OF ' . $r['anno'] . '/' . $r['numero'] . $nAz($r));
            $add('Officina', 'Ordini all\'officina esterna che non vanno sul mezzo dell\'ordine di lavoro', $q("SELECT h.id, h.azienda_id, h.anno, h.numero FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id AND t.codice = 'OF'
                JOIN rda r ON r.id = h.rda_id JOIN off_odl o ON o.id = r.odl_id WHERE h.stato <> 'annullato' AND NOT (h.dest_tipo = 'mezzo' AND h.dest_id <=> o.mezzo_id)"), fn($r) => 'OF ' . $r['anno'] . '/' . $r['numero'] . $nAz($r));
        }
        $add('Officina', 'Officine interne con il magazzino senza area (sede)', $q("SELECT o.id, o.azienda_id, o.nome FROM off_officine o JOIN str_magazzini g ON g.id = o.magazzino_id WHERE g.area_id IS NULL"), fn($r) => $r['nome'] . $nAz($r));
    }
    return $out;
}
