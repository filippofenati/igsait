<?php
/**
 * Importazioni («corse») dalla copia di Project (prj_rec) nelle anagrafiche del programma.
 * Ogni corsa è di prova (calcola nuovi, aggiornati, scarti senza scrivere) o definitiva (scrive); il rapporto riga per riga resta archiviato.
 * Regole (Filippo, 03/12/2026): finché si usa Project vince Project sui dati amministrativi; il codice Project è la chiave.
 * Cantieri: 1° livello = accordo quadro, 2° = attuativo, 3° = ODL, 4° = cantiere (codice di 12 cifre, 3 per livello);
 * i codici con lettere (ZPM, GEN, MAG…) sono centri di costo a parte.
 */
declare(strict_types=1);

const PRJI_ARCHIVI = [
    'cdc' => ['Accordi quadro, attuativi, ODL e cantieri', 'cdcedili: 1° livello accordo quadro, 2° attuativo, 3° ODL, 4° cantiere (codici di 12 cifre)'],
    'centri' => ['Centri di costo', 'cdcedili: codici con lettere (parco mezzi, generali, magazzino, immobili, officina…)'],
    'basi' => ['Tabelle di base', 'canvds voci di spesa, conti piano dei conti, pagament condizioni di pagamento, aliquote IVA, banche dell\'azienda'],
    'soggetti' => ['Clienti e fornitori', 'anagrafe (C… clienti, F… fornitori) con banche d\'appoggio (banclist): dati anagrafici e amministrativi'],
    'mezzi' => ['Mezzi e attrezzature', 'mezzi: codice Project, costo, categoria (catmezzi), titolo di possesso (tipimez), centro di costo dell\'officina, fine utilizzo; nuovi esclusi i fittizi e i dismessi'],
    'dipendenti' => ['Dipendenti', 'dipendenti: codice Project, dati mancanti (indirizzo, telefono, nascita), sede, costi orari diurno e notturno (costi); nuovi solo se in forza in Project'],
    'articoli' => ['Articoli', 'magart: articoli usati dal 2026 (magazzino, officina, ODL, dotazioni, ultimo acquisto) con classi (u_classi, u_subcls, magcls), voce di spesa e ultimo fornitore con prezzo'],
];
const PRJI_AZIONI = ['nuovo' => 'Nuovo', 'aggiorna' => 'Da aggiornare', 'scarto' => 'Scartato', 'uguale' => 'Uguale'];

function prji_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_corse (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, archivio VARCHAR(30) NOT NULL, tipo VARCHAR(12) NOT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        durata DECIMAL(8,1) NULL, riepilogo TEXT NULL, esito VARCHAR(20) NOT NULL DEFAULT 'ok', messaggio VARCHAR(1000) NOT NULL DEFAULT '', KEY k_prjc (archivio, creato)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prj_corse_righe (id INT AUTO_INCREMENT PRIMARY KEY, corsa_id INT NOT NULL, oggetto VARCHAR(20) NOT NULL, codice VARCHAR(40) NOT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '',
        azione VARCHAR(12) NOT NULL, dettaglio TEXT NULL, motivo VARCHAR(500) NOT NULL DEFAULT '', KEY k_prjcr (corsa_id, azione), CONSTRAINT fk_prjcr FOREIGN KEY (corsa_id) REFERENCES prj_corse(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS centri_costo (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '', livello TINYINT NOT NULL DEFAULT 1,
        padre_id INT NULL, gruppo VARCHAR(10) NOT NULL DEFAULT '', attivo TINYINT(1) NOT NULL DEFAULT 1, note TEXT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_cc (azienda_id, codice), KEY k_cc_padre (padre_id), CONSTRAINT fk_cc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_cc_padre FOREIGN KEY (padre_id) REFERENCES centri_costo(id) ON DELETE SET NULL) $T");
}
/** v105: tabelle di base di Project (riferimento per anagrafiche e documenti; il codice è quello di Project). Analitica nel programma, contabilità generale in Project. */
function prji_tabelle_2(PDO $pdo, string $T): void
{
    $base = "id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT ''";
    $fine = "attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT ''";
    $pdo->exec("CREATE TABLE IF NOT EXISTS voci_spesa ($base, livello TINYINT NOT NULL DEFAULT 1, padre_id INT NULL, tipo VARCHAR(10) NOT NULL DEFAULT '', $fine,
        UNIQUE KEY u_vds (azienda_id, codice), KEY k_vds_padre (padre_id), CONSTRAINT fk_vds_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_vds_padre FOREIGN KEY (padre_id) REFERENCES voci_spesa(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pdc ($base, natura CHAR(1) NOT NULL DEFAULT '', livello TINYINT NOT NULL DEFAULT 1, padre_id INT NULL, voce_spesa_id INT NULL, analitica TINYINT(1) NOT NULL DEFAULT 0, $fine,
        UNIQUE KEY u_pdc (azienda_id, codice), KEY k_pdc_padre (padre_id), CONSTRAINT fk_pdc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_pdc_padre FOREIGN KEY (padre_id) REFERENCES pdc(id) ON DELETE SET NULL,
        CONSTRAINT fk_pdc_vds FOREIGN KEY (voce_spesa_id) REFERENCES voci_spesa(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pagamenti ($base, modalita VARCHAR(4) NOT NULL DEFAULT '', condizioni VARCHAR(4) NOT NULL DEFAULT '', decorrenza CHAR(1) NOT NULL DEFAULT 'D', rate TINYINT NOT NULL DEFAULT 1,
        giorni_prima SMALLINT NOT NULL DEFAULT 0, giorni_tra SMALLINT NOT NULL DEFAULT 0, $fine, UNIQUE KEY u_pag (azienda_id, codice), CONSTRAINT fk_pag_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS aliquote_iva ($base, aliquota DECIMAL(5,2) NOT NULL DEFAULT 0, natura VARCHAR(5) NOT NULL DEFAULT '', indetraibile DECIMAL(5,2) NOT NULL DEFAULT 0, esigibilita CHAR(1) NOT NULL DEFAULT 'I',
        split TINYINT(1) NOT NULL DEFAULT 0, $fine, UNIQUE KEY u_iva (azienda_id, codice), CONSTRAINT fk_iva_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS banche ($base, iban VARCHAR(34) NOT NULL DEFAULT '', bic VARCHAR(11) NOT NULL DEFAULT '', pdc_id INT NULL, $fine,
        UNIQUE KEY u_banca (azienda_id, codice), CONSTRAINT fk_banca_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_banca_pdc FOREIGN KEY (pdc_id) REFERENCES pdc(id) ON DELETE SET NULL) $T");
}
/** v106: dati amministrativi di clienti e fornitori (una tabella per entrambi, collegata all'uno o all'altro): codice Project, nazione, regime fiscale, pagamento, IVA, conto, banca. */
function prji_tabelle_3(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS anagrafiche_amm (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, cliente_id INT NULL, fornitore_id INT NULL, codice_project VARCHAR(12) NULL,
        nazione CHAR(2) NOT NULL DEFAULT 'IT', persona_fisica TINYINT(1) NOT NULL DEFAULT 0, regime_fiscale VARCHAR(4) NOT NULL DEFAULT '', ritenuta TINYINT(1) NOT NULL DEFAULT 0,
        pagamento_id INT NULL, aliquota_iva_id INT NULL, pdc_id INT NULL, banca_appoggio VARCHAR(120) NOT NULL DEFAULT '', iban VARCHAR(34) NOT NULL DEFAULT '', rea VARCHAR(20) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_amm_cli (cliente_id), UNIQUE KEY u_amm_forn (fornitore_id), UNIQUE KEY u_amm_prj (azienda_id, codice_project),
        CONSTRAINT fk_amm_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_amm_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE CASCADE,
        CONSTRAINT fk_amm_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE CASCADE, CONSTRAINT fk_amm_pag FOREIGN KEY (pagamento_id) REFERENCES pagamenti(id) ON DELETE SET NULL,
        CONSTRAINT fk_amm_iva FOREIGN KEY (aliquota_iva_id) REFERENCES aliquote_iva(id) ON DELETE SET NULL, CONSTRAINT fk_amm_pdc FOREIGN KEY (pdc_id) REFERENCES pdc(id) ON DELETE SET NULL,
        CONSTRAINT ck_amm_uno CHECK ((cliente_id IS NULL) <> (fornitore_id IS NULL))) $T");
}
/**
 * v107: dati amministrativi in due tabelle distinte, una riga per cliente (`clienti_amm`) e una per fornitore (`fornitori_amm`), con chiave l'anagrafica stessa;
 * i dati della tabella unica della v106 (`anagrafiche_amm`, se c'è) si copiano e poi la tabella si toglie. Articoli: classi di Project (`articoli_classi`) e dati aggiuntivi (`articoli_amm`);
 * data del prezzo in `articoli_fornitori`.
 */
function prji_tabelle_4(PDO $pdo, string $T): void
{
    $fk = fn($p) => "CONSTRAINT fk_{$p}_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_{$p}_pag FOREIGN KEY (pagamento_id) REFERENCES pagamenti(id) ON DELETE SET NULL,
        CONSTRAINT fk_{$p}_iva FOREIGN KEY (aliquota_iva_id) REFERENCES aliquote_iva(id) ON DELETE SET NULL, CONSTRAINT fk_{$p}_pdc FOREIGN KEY (pdc_id) REFERENCES pdc(id) ON DELETE SET NULL";
    $pdo->exec("CREATE TABLE IF NOT EXISTS clienti_amm (cliente_id INT PRIMARY KEY, azienda_id INT NOT NULL, codice_project VARCHAR(12) NULL, nazione CHAR(2) NOT NULL DEFAULT 'IT', persona_fisica TINYINT(1) NOT NULL DEFAULT 0,
        pa TINYINT(1) NOT NULL DEFAULT 0, pagamento_id INT NULL, aliquota_iva_id INT NULL, pdc_id INT NULL, banca_appoggio VARCHAR(120) NOT NULL DEFAULT '', iban VARCHAR(34) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_cam_prj (azienda_id, codice_project),
        CONSTRAINT fk_cam_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE CASCADE, " . $fk('cam') . ") $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS fornitori_amm (fornitore_id INT PRIMARY KEY, azienda_id INT NOT NULL, codice_project VARCHAR(12) NULL, nazione CHAR(2) NOT NULL DEFAULT 'IT', persona_fisica TINYINT(1) NOT NULL DEFAULT 0,
        regime_fiscale VARCHAR(4) NOT NULL DEFAULT '', ritenuta TINYINT(1) NOT NULL DEFAULT 0, pagamento_id INT NULL, aliquota_iva_id INT NULL, pdc_id INT NULL, banca_appoggio VARCHAR(120) NOT NULL DEFAULT '', rea VARCHAR(20) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_fam_prj (azienda_id, codice_project),
        CONSTRAINT fk_fam_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE CASCADE, " . $fk('fam') . ") $T");
    if (tabella_esiste('anagrafiche_amm')) {
        $pdo->exec("INSERT IGNORE INTO clienti_amm (cliente_id, azienda_id, codice_project, nazione, persona_fisica, pagamento_id, aliquota_iva_id, pdc_id, banca_appoggio, iban, aggiornato, aggiornato_da)
            SELECT cliente_id, azienda_id, codice_project, nazione, persona_fisica, pagamento_id, aliquota_iva_id, pdc_id, banca_appoggio, iban, aggiornato, aggiornato_da FROM anagrafiche_amm WHERE cliente_id IS NOT NULL");
        $pdo->exec("INSERT IGNORE INTO fornitori_amm (fornitore_id, azienda_id, codice_project, nazione, persona_fisica, regime_fiscale, ritenuta, pagamento_id, aliquota_iva_id, pdc_id, banca_appoggio, rea, aggiornato, aggiornato_da)
            SELECT fornitore_id, azienda_id, codice_project, nazione, persona_fisica, regime_fiscale, ritenuta, pagamento_id, aliquota_iva_id, pdc_id, banca_appoggio, rea, aggiornato, aggiornato_da FROM anagrafiche_amm WHERE fornitore_id IS NOT NULL");
        $n = (int)$pdo->query('SELECT COUNT(*) FROM anagrafiche_amm')->fetchColumn(); $m = (int)$pdo->query('SELECT (SELECT COUNT(*) FROM clienti_amm) + (SELECT COUNT(*) FROM fornitori_amm)')->fetchColumn();
        if ($m >= $n) $pdo->exec('DROP TABLE anagrafiche_amm');   // tutto copiato
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS articoli_classi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(12) NOT NULL, tipo ENUM('classe','sottoclasse','tipologia') NOT NULL,
        descrizione VARCHAR(120) NOT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_acl (azienda_id, codice),
        CONSTRAINT fk_acl_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS articoli_amm (articolo_id INT PRIMARY KEY, classe_id INT NULL, sottoclasse_id INT NULL, tipologia_id INT NULL, voce_spesa_id INT NULL, marca VARCHAR(60) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        CONSTRAINT fk_aam_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE, CONSTRAINT fk_aam_cl FOREIGN KEY (classe_id) REFERENCES articoli_classi(id) ON DELETE SET NULL,
        CONSTRAINT fk_aam_scl FOREIGN KEY (sottoclasse_id) REFERENCES articoli_classi(id) ON DELETE SET NULL, CONSTRAINT fk_aam_tip FOREIGN KEY (tipologia_id) REFERENCES articoli_classi(id) ON DELETE SET NULL,
        CONSTRAINT fk_aam_vds FOREIGN KEY (voce_spesa_id) REFERENCES voci_spesa(id) ON DELETE SET NULL) $T");
    if (!colonna_esiste('articoli_fornitori', 'data_prezzo')) $pdo->exec('ALTER TABLE articoli_fornitori ADD data_prezzo DATE NULL AFTER prezzo');
}
/** IBAN dai campi bancari di Project (nazione, CIN europeo, CIN, ABI+CAB, conto). */
function prji_iban($iso, $cinue, $cin, $abicab, $conto): string
{
    $x = strtoupper(preg_replace('/\s/', '', ((string)$iso ?: 'IT') . $cinue . $cin . $abicab . $conto)); return preg_match('/^IT\d{2}[A-Z]\d{10}[0-9A-Z]{12}$/', $x) ? $x : '';
}
/**
 * Corsa di clienti e fornitori. Esistenti (codice Project già annotato, partita IVA o codice fiscale univoci, ragione sociale): i dati di Project sostituiscono quelli del programma
 * solo dove Project ha un valore; testi con lo stile IGSA (niente tutto maiuscolo). Nuovi: clienti nella divisione Strade, fornitori nelle divisioni dell'azienda.
 */
function prji_soggetti(int $az, bool $scrivi, string $chi, callable $riga): array
{
    $pdo = db(); $n = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0];
    $ids = fn($tab) => array_column($pdo->query("SELECT id, codice FROM $tab WHERE azienda_id = $az")->fetchAll(), 'id', 'codice');
    $PAG = $ids('pagamenti'); $IVA = $ids('aliquote_iva'); $PDC = $ids('pdc');
    if (!$PDC) errore('Esegui prima l\'importazione delle «Tabelle di base» (piano dei conti, pagamenti, IVA).');
    $BL = []; foreach (prji_righe('banclist') as $b) { $c = (string)($b['CODICECF'] ?? ''); if ($c !== '' && !isset($BL[$c])) $BL[$c] = $b; }
    $AMM = []; foreach ($pdo->query("SELECT * FROM clienti_amm WHERE azienda_id = $az") as $r) $AMM['c' . $r['cliente_id']] = $r;
    foreach ($pdo->query("SELECT * FROM fornitori_amm WHERE azienda_id = $az") as $r) $AMM['f' . $r['fornitore_id']] = $r;
    foreach (['C' => ['clienti', 'cliente'], 'F' => ['fornitori', 'fornitore']] as $pre => [$tab, $og]) {
        $G = $pdo->query("SELECT * FROM $tab WHERE azienda_id = $az")->fetchAll(); $byNota = $byPrj = $byPiva = $byCf = $byNome = [];
        foreach ($G as $g) { $id = (int)$g['id'];
            if (preg_match('/Codice nel gestionale:\s*(' . $pre . '\d+)/', (string)$g['note'], $m)) $byNota[$m[1]] = $id;
            if ($a = $AMM[strtolower($pre) . $id] ?? null) if ($a['codice_project']) $byPrj[$a['codice_project']] = $id;
            if ($g['partita_iva'] !== '') $byPiva[$g['partita_iva']][] = $id; if ($g['codice_fiscale'] !== '') $byCf[$g['codice_fiscale']][] = $id;
            $byNome[mb_strtolower(prji_t($g['ragione_sociale']))][] = $id; }
        $GI = array_column($G, null, 'id'); $usati = [];
        foreach (prji_righe('anagrafe') as $d) { $c = (string)($d['CODICE'] ?? ''); if (($c[0] ?? '') !== $pre) continue;
            $piva = preg_replace('/\D/', '', (string)($d['PARTIVA'] ?? '')); $cf = strtoupper(preg_replace('/\s/', '', (string)($d['CODFISCALE'] ?? ''))); $nome = prji_ragione($d['DESCRIZION'] ?? '', $d['SUPRAGSOC'] ?? '');
            if ($nome === '') { $n['scarto']++; $riga($og, $c, '', 'scarto', null, 'senza ragione sociale in Project'); continue; }
            $id = $byPrj[$c] ?? $byNota[$c] ?? null; $come = $id ? 'codice' : '';
            if (!$id && $piva !== '' && count($byPiva[$piva] ?? []) === 1 && !isset($usati[$byPiva[$piva][0]])) { $id = $byPiva[$piva][0]; $come = 'partita IVA'; }
            if (!$id && $cf !== '' && count($byCf[$cf] ?? []) === 1 && !isset($usati[$byCf[$cf][0]])) { $id = $byCf[$cf][0]; $come = 'codice fiscale'; }
            if (!$id && count($byNome[mb_strtolower($nome)] ?? []) === 1 && !isset($usati[$byNome[mb_strtolower($nome)][0]])) { $id = $byNome[mb_strtolower($nome)][0]; $come = 'ragione sociale'; }
            if ($id) $usati[$id] = 1;
            $iban = prji_iban($d['ISOSTATO'] ?? $d['CODICEISO'] ?? 'IT', $d['CINUE'] ?? '', $d['CIN'] ?? '', $d['ABICAB'] ?? '', $d['CONTOCORR'] ?? '');
            if ($iban === '' && isset($BL[$c])) $iban = prji_iban($BL[$c]['ISO'] ?? 'IT', $BL[$c]['CIN_UE'] ?? '', $BL[$c]['CIN'] ?? '', $BL[$c]['ABICAB'] ?? '', $BL[$c]['CONTOCORR'] ?? '');
            $banca = mb_substr(maiusc_ragione(prji_t($d['BANCAAPP'] ?? ($BL[$c]['DESCRIZION'] ?? ''))), 0, 120);
            // dati del soggetto (solo i valori presenti in Project)
            $v = ['ragione_sociale' => mb_substr($nome, 0, 200), 'partita_iva' => $piva, 'codice_fiscale' => $cf, 'indirizzo' => mb_substr(maiusc_luogo(prji_t($d['INDIRIZZO'] ?? '')), 0, 200), 'cap' => prji_t($d['CAP'] ?? ''),
                'citta' => mb_substr(maiusc_luogo(prji_t($d['LOCALITA'] ?? '')), 0, 100), 'provincia' => strtoupper(mb_substr(prji_t($d['PROV'] ?? ''), 0, 4)), 'email' => strtolower(prji_t($d['EMAIL'] ?? '')),
                'pec' => strtolower(prji_t($d['EMAILPEC'] ?? '')), 'telefono' => prji_t($d['TELEFONO'] ?? '') ?: prji_t($d['TELCELL'] ?? '')];
            if ($pre === 'C') $v['codice_sdi'] = strtoupper(mb_substr(prji_t($d['PA_UFFICIO'] ?? ''), 0, 7)); else $v['iban'] = $iban;
            $v = array_filter($v, fn($x) => $x !== '' && strpos($x, '?') === false);   // un «?» è un carattere perso nella lettura: si tiene il valore del programma
            $w = ['codice_project' => $c, 'nazione' => strtoupper(substr(prji_t($d['ISOSTATO'] ?? $d['CODICEISO'] ?? 'IT'), 0, 2)) ?: 'IT', 'persona_fisica' => empty($d['PERSFIS']) ? 0 : 1,
                'pagamento_id' => $PAG[prji_t($d['PAG'] ?? '')] ?? null, 'aliquota_iva_id' => $IVA[prji_t($d['ALIIVA'] ?? '')] ?? null, 'pdc_id' => $PDC[prji_t($d['CONTRPART'] ?? '')] ?? null, 'banca_appoggio' => $banca]
                + ($pre === 'C' ? ['pa' => empty($d['CLI_PA']) ? 0 : 1, 'iban' => $iban]
                               : ['regime_fiscale' => prji_t($d['REGFISC'] ?? ''), 'ritenuta' => empty($d['RITACC']) ? 0 : 1, 'rea' => mb_substr(trim(prji_t($d['REA_PROV'] ?? '') . ' ' . prji_t($d['REA_NUM'] ?? '')), 0, 20)]);
            $attivo = empty($d['NASCOSTO']) ? 1 : 0;
            if ($id) {
                $g = $GI[$id]; $D = []; foreach ($v as $k => $x) if ((string)$x !== (string)$g[$k]) $D[$k] = [$g[$k], $x];
                $a = $AMM[strtolower($pre) . $id] ?? null; $DA = []; foreach ($w as $k => $x) if ((string)$x !== (string)($a[$k] ?? '')) $DA[$k] = [$a[$k] ?? null, $x];
                if (!$D && !$DA) { $n['uguale']++; continue; }
                $n['aggiorna']++; $riga($og, $c, $nome, 'aggiorna', $D + array_intersect_key($DA, array_flip(['codice_project', 'pagamento_id', 'aliquota_iva_id', 'pdc_id', 'iban'])), "collegato per $come");
                if ($scrivi) { if ($D) $pdo->prepare("UPDATE $tab SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($D))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_column($D, 1), [$chi, $id]));
                    prji_amm_scrivi($az, $tab, $id, $w, $chi); }
                continue;
            }
            $n['nuovo']++; $riga($og, $c, $nome, 'nuovo', null, '');
            if ($scrivi) { $cols = $v + ['azienda_id' => $az, 'attivo' => $attivo, 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $chi];
                $pdo->prepare("INSERT INTO $tab (" . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute(array_values($cols)); $nid = (int)$pdo->lastInsertId();
                if ($pre === 'C') anag_div('clienti', $nid, 'strade', $az); else foreach (['strade', 'facility'] as $dv) anag_div('fornitori', $nid, $dv, $az);
                prji_amm_scrivi($az, $tab, $nid, $w, $chi); }
        }
    }
    return $n;
}
/** Ragione sociale da Project: le due righe (DESCRIZION, SUPRAGSOC) sistemate ciascuna con lo stile IGSA e unite senza ripetere la parte in comune. */
function prji_ragione($a, $b): string
{
    $a = maiusc_ragione(prji_t($a)); $b = maiusc_ragione(prji_t($b)); if ($b === '') return $a; if ($a === '') return $b;
    for ($k = min(mb_strlen($a), mb_strlen($b)); $k >= 3; $k--) if (mb_strtolower(mb_substr($a, -$k)) === mb_strtolower(mb_substr($b, 0, $k))) return $a . mb_substr($b, $k);
    return $a . (in_array(mb_substr($b, 0, 1), ['-', '_', ',', '.'], true) ? '' : ' ') . $b;
}
function prji_amm_scrivi(int $az, string $tab, int $id, array $w, string $chi): void
{
    $pdo = db(); $col = $tab === 'clienti' ? 'cliente_id' : 'fornitore_id'; $at = $tab . '_amm';
    $pdo->prepare("UPDATE $at SET codice_project = NULL WHERE azienda_id = ? AND codice_project = ? AND $col <> ?")->execute([$az, $w['codice_project'], $id]);   // il codice resta su un solo soggetto
    $c = $w + [$col => $id, 'azienda_id' => $az, 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $chi];
    $pdo->prepare("INSERT INTO $at (" . implode(', ', array_keys($c)) . ') VALUES (' . implode(', ', array_fill(0, count($c), '?')) . ') ON DUPLICATE KEY UPDATE '
        . implode(', ', array_map(fn($k) => "$k = VALUES($k)", array_diff(array_keys($c), [$col]))))->execute(array_values($c));
}
/** Articoli da importare: quelli usati da questa data (movimenti di magazzino, officina, ODL, dotazioni o ultimo acquisto/vendita). */
const PRJI_ART_DAL = '2026-01-01';
/**
 * v108: dati di Project di mezzi, attrezzature e dipendenti in tabelle proprie (una riga per risorsa, chiave = id): `mezzi_amm`, `attrezzature_amm`, `dipendenti_amm`;
 * categorie e titoli di possesso dei mezzi in `mezzi_classi`.
 */
function prji_tabelle_5(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS mezzi_classi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(12) NOT NULL, tipo ENUM('categoria','possesso') NOT NULL,
        descrizione VARCHAR(120) NOT NULL, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_mcl (azienda_id, codice),
        CONSTRAINT fk_mcl_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    foreach (['mezzi' => ['mezzo_id', 'mam'], 'attrezzature' => ['attrezzatura_id', 'aam2']] as $tb => [$col, $p])
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$tb}_amm ($col INT PRIMARY KEY, categoria_id INT NULL, possesso_id INT NULL, centro_costo_id INT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
            CONSTRAINT fk_{$p}_x FOREIGN KEY ($col) REFERENCES $tb(id) ON DELETE CASCADE, CONSTRAINT fk_{$p}_cat FOREIGN KEY (categoria_id) REFERENCES mezzi_classi(id) ON DELETE SET NULL,
            CONSTRAINT fk_{$p}_pos FOREIGN KEY (possesso_id) REFERENCES mezzi_classi(id) ON DELETE SET NULL, CONSTRAINT fk_{$p}_cdc FOREIGN KEY (centro_costo_id) REFERENCES centri_costo(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS dipendenti_amm (dipendente_id INT PRIMARY KEY, sede VARCHAR(60) NOT NULL DEFAULT '', costo_codice VARCHAR(10) NOT NULL DEFAULT '', costo_orario DECIMAL(10,4) NULL,
        costo_notturno_codice VARCHAR(10) NOT NULL DEFAULT '', costo_notturno DECIMAL(10,4) NULL, voce_spesa_id INT NULL, assunzione DATE NULL, cessazione DATE NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        CONSTRAINT fk_dam_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE, CONSTRAINT fk_dam_vds FOREIGN KEY (voce_spesa_id) REFERENCES voci_spesa(id) ON DELETE SET NULL) $T");
}
/** Scrive (inserisce o aggiorna) la riga di una tabella di estensione con chiave = id della risorsa. */
/** Data di nascita: Project a volte scrive l'anno con il secolo sbagliato (2066 per 1966). */
function prji_nascita($v): ?string { $d = prji_data($v); return $d && $d > gmdate('Y-m-d') ? sprintf('%04d', (int)substr($d, 0, 4) - 100) . substr($d, 4) : $d; }
function prji_ext(string $tab, string $col, int $id, array $w, string $chi): void
{
    $c = [$col => $id] + $w + ['aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $chi];
    db()->prepare("INSERT INTO $tab (" . implode(', ', array_keys($c)) . ') VALUES (' . implode(', ', array_fill(0, count($c), '?')) . ') ON DUPLICATE KEY UPDATE '
        . implode(', ', array_map(fn($k) => "$k = VALUES($k)", array_diff(array_keys($c), [$col]))))->execute(array_values($c));
}
/** Differenze tra i valori nuovi e quelli registrati (numeri con tolleranza). */
function prji_diff(array $v, ?array $g): array
{
    $D = []; foreach ($v as $k => $x) { $p = $g[$k] ?? null;
        if (is_numeric($x) && is_numeric($p) ? abs((float)$x - (float)$p) > 0.0101 : (string)$x !== (string)$p) $D[$k] = [$p, $x]; }
    return $D;
}
const PRJI_MZ_ATTR = ['AT01', 'ME01', 'MP01', 'TR01', 'RA01'];   // categorie di Project che diventano attrezzature (le altre mezzi)
/** Targa nel formato del programma (AB 123 CD); se non è una targa italiana resta com'è. */
function prji_targa(string $t): string { $t = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $t)); return preg_match('/^([A-Z]{2})(\d{3})([A-Z]{2})$/', $t, $m) ? "$m[1] $m[2] $m[3]" : $t; }
/**
 * Corsa di mezzi e attrezzature. Esistenti (per codice Project): si aggiornano solo i dati di Project (costo, categoria, fine utilizzo, possesso, centro di costo dell'officina);
 * descrizione, targa e stato restano quelli del programma. Nuovi: esclusi i fittizi/generici, la scorta d'officina, i dismessi e quelli «non utilizzare»; categorie di attrezzatura → attrezzature.
 */
function prji_mezzi(int $az, bool $scrivi, string $chi, callable $riga): array
{
    $pdo = db(); $n = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0]; $t = fn($v, $l = 120) => mb_substr(prji_t($v), 0, $l);
    $K = [];
    foreach (prji_righe('catmezzi') as $d) if (($c = (string)($d['CODICE'] ?? '')) !== '') $K['C-' . $c] = ['tipo' => 'categoria', 'descrizione' => prji_frase($t($d['DESCRIZION'] ?? '')) ?: $c, 'attivo' => 1];
    foreach (prji_righe('tipimez') as $d) if (($c = (string)($d['CODICE'] ?? '')) !== '') $K['P-' . $c] = ['tipo' => 'possesso', 'descrizione' => prji_frase($t($d['DESCRIZION'] ?? '')) ?: $c, 'attivo' => 1];
    foreach (prji_base_tab($az, 'mezzi_classi', $K, $scrivi, $chi, $riga) as $k => $v) $n[$k] += $v;
    $CL = $scrivi ? [] : array_combine(array_keys($K), array_keys($K));   // nella prova le classi nuove non hanno ancora un id: si mostra il codice
    foreach ($pdo->query("SELECT id, codice FROM mezzi_classi WHERE azienda_id = $az") as $r) $CL[$r['codice']] = (int)$r['id'];
    $CDC = []; foreach ($pdo->query("SELECT id, codice FROM centri_costo WHERE azienda_id = $az") as $r) $CDC[$r['codice']] = (int)$r['id'];
    $G = [];
    foreach (['mezzi' => 'mezzo_id', 'attrezzature' => 'attrezzatura_id'] as $tb => $col)
        foreach ($pdo->query("SELECT x.*, m.categoria_id, m.possesso_id, m.centro_costo_id, m.$col amm FROM $tb x LEFT JOIN {$tb}_amm m ON m.$col = x.id WHERE x.azienda_id = $az AND x.codice_project IS NOT NULL AND x.codice_project <> ''") as $r)
            $G[ltrim($r['codice_project'], "'")] = [$tb, $col, $r];
    $COD = ['mezzi' => array_flip($pdo->query("SELECT codice FROM mezzi WHERE azienda_id = $az")->fetchAll(PDO::FETCH_COLUMN)), 'attrezzature' => array_flip($pdo->query("SELECT codice FROM attrezzature WHERE azienda_id = $az")->fetchAll(PDO::FETCH_COLUMN))];
    $oggi = gmdate('Y-m-d');
    foreach (prji_righe('mezzi') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '') continue;
        $desc0 = prji_t($d['DESCRIZION'] ?? ''); $cat = (string)($d['CATEGORIA'] ?? ''); $tm = (string)($d['TIPOMEZ'] ?? '');
        $fine = !empty($d['FLUTIL']) ? prji_data($d['DATFUT'] ?? null) : null;
        $v = ['costo_project' => round((float)($d['COSTORARIO'] ?? 0), 4) ?: null, 'categoria_project' => mb_substr($cat, 0, 10), 'fine_utilizzo_project' => $fine];
        $w = ['categoria_id' => $CL['C-' . $cat] ?? null, 'possesso_id' => $CL['P-' . $tm] ?? null, 'centro_costo_id' => $CDC[(string)($d['U_CDCOFF'] ?? '')] ?? null];
        if ($x = $G[$c] ?? null) { [$tb, $col, $g] = $x;
            $D = prji_diff($v, $g); if ($g['codice_project'] !== $c) $D['codice_project'] = [$g['codice_project'], $c];
            $DA = $g['amm'] ? prji_diff($w, $g) : array_map(fn($y) => [null, $y], $w);
            if (!$D && !$DA) { $n['uguale']++; continue; }
            $n['aggiorna']++; $riga($tb === 'mezzi' ? 'mezzo' : 'attrezzatura', $c, $g['descrizione'], 'aggiorna', $D + $DA, $fine && $fine <= $oggi && $g['stato'] === 'in_forza' ? "dismesso in Project dal $fine: nel programma è ancora in forza" : '');
            if ($scrivi) { if ($D) $pdo->prepare("UPDATE $tb SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($D))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_column($D, 1), [$chi, $g['id']]));
                prji_ext("{$tb}_amm", $col, (int)$g['id'], $w, $chi); }
            continue;
        }
        // nuovo
        $perche = $tm === '11' ? 'generico o fittizio in Project' : ($tm === 'SC' || $cat === 'SCORTA' ? 'scorta d\'officina' : ($fine ? "non più utilizzato dal $fine" : (stripos($desc0, 'NON UTILIZZARE') !== false ? 'segnato «non utilizzare» in Project' : '')));
        if ($perche) { $n['scarto']++; $riga('mezzo', $c, $desc0, 'scarto', null, "non importato: $perche"); continue; }
        $tb = in_array($cat, PRJI_MZ_ATTR, true) ? 'attrezzature' : 'mezzi'; $col = $tb === 'mezzi' ? 'mezzo_id' : 'attrezzatura_id';
        [$pre, $resto] = array_pad(explode('_', $desc0, 2), 2, '');
        $mod = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($d['MODELLO'] ?? ''))); $targa = '';
        $matr = $t($d['MATRICOLA'] ?? '', 60);
        if ($resto !== '' && strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $pre)) === $mod) { $desc = $resto;   // «TARGA_descrizione»: targhe (AB123CD, macchine AB123C/XA006HFO) nella targa, altri codici nella matricola
            if (preg_match('/^[A-Z]{2}\d{3}[A-Z0-9]{1,3}$/', $mod)) $targa = prji_targa($pre); elseif ($matr === '') $matr = mb_substr(prji_t($pre), 0, 60); } else $desc = $desc0;
        $desc = mb_substr(maiusc_ragione($desc), 0, 200); $cod = isset($COD[$tb][$c]) ? 'P' . $c : $c;
        $n['nuovo']++; $riga($tb === 'mezzi' ? 'mezzo' : 'attrezzatura', $c, ($targa ? "$targa · " : '') . $desc, 'nuovo', null, '');
        if ($scrivi) { $cols = ['azienda_id' => $az, 'codice' => $cod, 'descrizione' => $desc, 'codice_project' => $c, 'matricola' => $matr, 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $chi] + $v
                + ($tb === 'mezzi' ? ['targa' => $targa] : []);
            $pdo->prepare("INSERT INTO $tb (" . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute(array_values($cols)); $id = (int)$pdo->lastInsertId();
            anag_div($tb, $id, 'strade', $az); prji_ext("{$tb}_amm", $col, $id, $w, $chi); }
    }
    return $n;
}
/**
 * Corsa dei dipendenti. Esistenti (codice Project, poi codice fiscale): si scrive il codice Project e si completano solo i dati mancanti (codice fiscale, nascita, indirizzo, telefono)
 * (tutte le divisioni); nomi e stato non si toccano (lo stato viene dai documenti del contratto). In `dipendenti_amm`: sede, costi orari diurno e notturno, voce di spesa, date di Project.
 * Nuovi: solo se attivi in Project e non cessati, nella divisione Strade; la sede «Pulizie» nella divisione Facility.
 */
function prji_dipendenti(int $az, bool $scrivi, string $chi, callable $riga): array
{
    $pdo = db(); $n = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0]; $t = fn($v, $l = 200) => mb_substr(prji_t($v), 0, $l); $oggi = gmdate('Y-m-d');
    $SEDI = []; foreach (prji_righe('dipcat') as $d) $SEDI[(string)($d['CODICE'] ?? '')] = maiusc_ragione($t($d['DESCRIZION'] ?? '', 60));
    $COSTI = []; foreach (prji_righe('costi') as $d) $COSTI[(string)($d['CODICE'] ?? '')] = $d;
    $VDS = []; foreach ($pdo->query("SELECT id, codice FROM voci_spesa WHERE azienda_id = $az") as $r) $VDS[(string)$r['codice']] = (int)$r['id'];
    $G = []; $byCp = []; $byCf = [];
    foreach ($pdo->query("SELECT d.*, (SELECT GROUP_CONCAT(dv.codice) FROM dipendenti_divisioni x JOIN divisioni dv ON dv.id = x.divisione_id WHERE x.dipendente_id = d.id) divs, m.dipendente_id amm, m.sede, m.costo_codice, m.costo_orario,
        m.costo_notturno_codice, m.costo_notturno, m.voce_spesa_id, m.assunzione, m.cessazione FROM dipendenti d LEFT JOIN dipendenti_amm m ON m.dipendente_id = d.id WHERE d.azienda_id = $az") as $r) {
        $G[(int)$r['id']] = $r; if ($r['codice_project']) $byCp[ltrim($r['codice_project'], "'")] = (int)$r['id']; if ($r['codice_fiscale']) $byCf[strtoupper($r['codice_fiscale'])][] = (int)$r['id']; }
    $P = prji_righe('dipendenti'); $PC = array_flip(array_map(fn($d) => (string)($d['CODICE'] ?? ''), $P)); $attivo = fn($d) => !empty($d['STATO']) && (!prji_data($d['LICENZIAM'] ?? null) || prji_data($d['LICENZIAM']) >= $oggi);
    usort($P, fn($a, $b) => [$attivo($b), (string)($b['DTASSUN'] ?? '')] <=> [$attivo($a), (string)($a['DTASSUN'] ?? '')]);   // per lo stesso codice fiscale vale prima il rapporto attivo, poi il più recente
    $presi = [];
    foreach ($P as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '') continue; $cf = strtoupper(prji_t($d['CODFISC'] ?? ''));
        $id = $byCp[$c] ?? null; $come = 'codice';
        if (!$id && $cf !== '' && count($byCf[$cf] ?? []) === 1 && isset($G[$byCf[$cf][0]])) { $x = $byCf[$cf][0]; $cpx = ltrim((string)$G[$x]['codice_project'], "'");
            if (!isset($presi[$x]) && ($cpx === '' || !isset($PC[$cpx]))) { $id = $x; $come = 'codice fiscale'; } }
        if ($id && isset($presi[$id])) continue;   // rapporto precedente della stessa persona
        $nome = $t($d['DESCRIZION'] ?? '');
        $cs = $COSTI[(string)($d['CODCOSTO'] ?? '')] ?? null; $cn = $COSTI[(string)($d['CODCOSTOST'] ?? '')] ?? null;
        $w = ['sede' => $SEDI[(string)($d['CATEGORIA'] ?? '')] ?? '', 'costo_codice' => (string)($d['CODCOSTO'] ?? ''), 'costo_orario' => $cs ? round((float)$cs['COSTORARIO'], 4) : null,
              'costo_notturno_codice' => (string)($d['CODCOSTOST'] ?? ''), 'costo_notturno' => $cn ? round((float)$cn['COSTORARIO'], 4) : null, 'voce_spesa_id' => $cs ? ($VDS[(string)($cs['VDS'] ?? '')] ?? null) : null,
              'assunzione' => prji_data($d['DTASSUN'] ?? null), 'cessazione' => prji_data($d['LICENZIAM'] ?? null)];
        $v = ['codice_fiscale' => $cf, 'data_nascita' => prji_nascita($d['DTNASC'] ?? null), 'indirizzo' => maiusc_luogo($t($d['INDIRIZ'] ?? '')), 'cap' => $t($d['CAP'] ?? '', 10), 'comune' => maiusc_luogo($t($d['LOCALITA'] ?? '', 100)),
              'provincia' => strtoupper($t($d['PROV'] ?? '', 4)), 'telefono' => $t($d['CELLDIP'] ?? '', 40) ?: $t($d['TELDIP'] ?? '', 40)];
        if ($id) { $presi[$id] = 1; $g = $G[$id]; $strade = true;   // dati mancanti completati per tutte le divisioni (OK di Filippo anche per Facility)
            $D = []; if (ltrim((string)$g['codice_project'], "'") !== $c || $g['codice_project'] !== $c) $D['codice_project'] = [$g['codice_project'], $c];
            if ($strade) foreach ($v as $k => $x) if ($x !== null && $x !== '' && ($g[$k] === null || $g[$k] === '') && ($k !== 'indirizzo' || preg_match('/\d|\s\S{3,}/u', $x))) $D[$k] = [$g[$k], $x];   // solo i dati mancanti (non un «Via» da solo)
            $avv = []; if ($cf !== '' && $g['codice_fiscale'] !== '' && strtoupper($g['codice_fiscale']) !== $cf) $avv[] = "codice fiscale diverso in Project ($cf)";
            if ($v['data_nascita'] && $g['data_nascita'] && $g['data_nascita'] !== $v['data_nascita']) $avv[] = 'data di nascita diversa in Project (' . $v['data_nascita'] . ')';
            if (!$attivo($d) && $g['stato'] === 'in_forza' && $w['cessazione']) $avv[] = 'cessato in Project il ' . $w['cessazione'];
            $DA = $g['amm'] ? prji_diff($w, $g) : array_map(fn($y) => [null, $y], array_filter($w, fn($y) => $y !== null && $y !== ''));
            if (!$D && !$DA) { $n['uguale']++; if ($avv) $riga('dipendente', $c, $g['cognome'] . ' ' . $g['nome'], 'uguale', null, implode('; ', $avv)); continue; }
            $n['aggiorna']++; $riga('dipendente', $c, $g['cognome'] . ' ' . $g['nome'], 'aggiorna', $D + $DA, trim("collegato per $come. " . implode('; ', $avv)));
            if ($scrivi) { if ($D) $pdo->prepare('UPDATE dipendenti SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($D))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_column($D, 1), [$chi, $id]));
                prji_ext('dipendenti_amm', 'dipendente_id', $id, $w, $chi); }
            continue;
        }
        if (!$attivo($d)) continue;   // non attivo in Project e non nel programma: niente da fare
        if ($cf !== '' && isset($byCf[$cf])) { $n['scarto']++; $riga('dipendente', $c, $nome, 'scarto', null, 'persona già nel programma con un altro codice Project (' . implode(', ', array_map(fn($i) => isset($G[$i]) ? $G[$i]['codice_project'] : 'importato ora', $byCf[$cf])) . ')'); continue; }
        $dv = mb_strtoupper($w['sede']) === 'PULIZIE' ? 'facility' : 'strade';   // la sede Pulizie è della divisione Facility
        $n['nuovo']++; $riga('dipendente', $c, maiusc_nome($nome), 'nuovo', null, $w['sede'] . ($dv === 'facility' ? ' (Facility)' : ''));
        if ($scrivi) { $sx = strlen($cf) === 16 ? ((int)substr($cf, 9, 2) > 40 ? 'F' : 'M') : '';
            $id = dip_scrivi(0, ['nominativo' => maiusc_nome($nome), 'codice_project' => $c, 'sesso' => $sx, 'stato' => 'in_forza', 'note' => $t($d['NOTE'] ?? '', 500)] + array_filter($v, fn($y) => $y !== null && $y !== ''), $dv, $az, $chi);
            if ($cf !== '') $byCf[$cf][] = $id; $presi[$id] = 1; prji_ext('dipendenti_amm', 'dipendente_id', $id, $w, $chi); }
    }
    return $n;
}
const PRJI_ART_UM = ['NR' => 'n', 'N' => 'n', 'NUM' => 'n', 'ORE' => 'h', 'H' => 'h', 'HH' => 'h'];
/** Categoria dell'articolo dalla classe di Project (10 consumo, 20 ricambi, 30/40/50/80 attrezzatura, 60/70 servizi). */
/** Frase con lo stile IGSA: niente tutto maiuscolo, prima lettera maiuscola. */
function prji_frase(string $x): string { $x = (string)maiusc_frase($x); return $x === '' ? '' : mb_strtoupper(mb_substr($x, 0, 1)) . mb_substr($x, 1); }
function prji_art_categoria(string $cl): string { return ['10' => 'materiale', '20' => 'materiale', '30' => 'attrezzatura', '40' => 'attrezzatura', '50' => 'attrezzatura', '80' => 'attrezzatura', '60' => 'servizio', '70' => 'servizio'][$cl] ?? 'altro'; }
/**
 * Corsa degli articoli: classi (u_classi, u_subcls, magcls) e articoli di magart usati dal PRJI_ART_DAL (o già nel programma con lo stesso codice).
 * Dati dell'articolo (descrizione con lo stile IGSA, unità di misura, categoria, DPI, attivo) + dati aggiuntivi in `articoli_amm` + ultimo fornitore con prezzo e data in `articoli_fornitori`.
 */
function prji_articoli(int $az, bool $scrivi, string $chi, callable $riga): array
{
    $pdo = db(); $n = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0]; $t = fn($v, $l = 120) => mb_substr(prji_t($v), 0, $l);
    $K = [];
    foreach ([['u_classi', 'C-', 'classe'], ['u_subcls', 'S-', 'sottoclasse'], ['magcls', 'T-', 'tipologia']] as [$tb, $pf, $tp])
        foreach (prji_righe($tb) as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '' || ($tb === 'magcls' && (int)($d['LIVELLO'] ?? 2) < 2)) continue;
            $K[$pf . $c] = ['tipo' => $tp, 'descrizione' => prji_frase($t($d['DESCRIZION'] ?? '')) ?: $c, 'attivo' => 1]; }
    foreach (prji_base_tab($az, 'articoli_classi', $K, $scrivi, $chi, $riga) as $k => $v) $n[$k] += $v;
    $CL = []; foreach ($pdo->query("SELECT id, codice FROM articoli_classi WHERE azienda_id = $az") as $r) $CL[$r['codice']] = (int)$r['id'];
    $VDS = []; foreach ($pdo->query("SELECT id, codice FROM voci_spesa WHERE azienda_id = $az") as $r) $VDS[(string)$r['codice']] = (int)$r['id'];
    if (!$VDS) errore('Esegui prima l\'importazione delle «Tabelle di base».');
    $FO = []; foreach ($pdo->query("SELECT fornitore_id, codice_project FROM fornitori_amm WHERE azienda_id = $az AND codice_project IS NOT NULL") as $r) $FO[$r['codice_project']] = (int)$r['fornitore_id'];
    // articoli usati dal PRJI_ART_DAL
    $usati = [];
    foreach ([['u_scarico', 'ARTICOLO', 'DATA'], ['u_odlmag', 'ARTICOLO', 'DATA'], ['u_carico', 'ARTICOLO', 'DATA'], ['u_officina', 'ARTICOLO', 'DATA'], ['movdotop', 'DOTAZIONE', 'DATAMOV']] as [$tb, $ca, $cd])
        foreach (prji_righe($tb) as $d) if ((string)($d[$cd] ?? '') >= PRJI_ART_DAL) $usati[(string)($d[$ca] ?? '')] = 1;
    $G = []; foreach ($pdo->query("SELECT a.*, m.classe_id, m.sottoclasse_id, m.tipologia_id, m.voce_spesa_id, m.marca, m.articolo_id amm FROM articoli a LEFT JOIN articoli_amm m ON m.articolo_id = a.id WHERE a.azienda_id = $az") as $r) $G[$r['codice']] = $r;
    // ultimo prezzo d'acquisto per articolo e fornitore (dalla v124 in articoli_ultimo_acquisto; sull'articolo resta la codifica del fornitore)
    $AF = []; foreach ($pdo->query("SELECT u.articolo_id, u.fornitore_id, u.prezzo, u.data data_prezzo FROM articoli_ultimo_acquisto u JOIN articoli a ON a.id = u.articolo_id WHERE a.azienda_id = $az") as $r) $AF[$r['articolo_id'] . '-' . $r['fornitore_id']] = $r;
    $insA = $pdo->prepare('INSERT INTO articoli (azienda_id, codice, descrizione, um, tipo_id, movimenta, attivo) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $TA = art_tipi($az);   // tipologia dalla classe di Project e dalla spunta DPI (gli articoli di contabilità non vengono da Project e non si toccano)
    $amm = $pdo->prepare('INSERT INTO articoli_amm (articolo_id, classe_id, sottoclasse_id, tipologia_id, voce_spesa_id, marca, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE classe_id = VALUES(classe_id), sottoclasse_id = VALUES(sottoclasse_id), tipologia_id = VALUES(tipologia_id), voce_spesa_id = VALUES(voce_spesa_id), marca = VALUES(marca), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)');
    $afc = $pdo->prepare('INSERT IGNORE INTO articoli_fornitori (articolo_id, fornitore_id, preferito) VALUES (?, ?, (SELECT IF(COUNT(*), 0, 1) FROM articoli_fornitori y WHERE y.articolo_id = ? AND y.preferito = 1))');
    $afu = $pdo->prepare("INSERT INTO articoli_ultimo_acquisto (articolo_id, fornitore_id, prezzo, data, origine, aggiornato) VALUES (?, ?, ?, ?, 'project', UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE prezzo = VALUES(prezzo), data = VALUES(data), aggiornato = VALUES(aggiornato)");
    $af = new class($afc, $afu) { public function __construct(private PDOStatement $c, private PDOStatement $u) {}
        public function execute(array $p): void { [$art, $forn, $pz, $data] = $p; $this->c->execute([$art, $forn, $art]); $this->u->execute([$art, $forn, $pz, $data]); fp_da_project((int)$art, (int)$forn, (float)$pz, $data ?: null); } };   // v256: anche nello storico dei prezzi
    foreach (prji_righe('magart') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '') continue; $g = $G[$c] ?? null;
        $ua = prji_data($d['UADATA'] ?? null); $uv = prji_data($d['UVDATA'] ?? null);
        if (!$g && !isset($usati[$c]) && max((string)$ua, (string)$uv) < PRJI_ART_DAL) continue;
        $desc = mb_substr(maiusc_ragione($t($d['DESCRIZION'] ?? '', 200)), 0, 200); if ($desc === '') { $n['scarto']++; $riga('articolo', $c, '', 'scarto', null, 'senza descrizione in Project'); continue; }
        if (mb_strlen($c) > 40) { $n['scarto']++; $riga('articolo', $c, $desc, 'scarto', null, 'codice più lungo di 40 caratteri'); continue; }
        $um = strtoupper($t($d['UNMISURA'] ?? '', 10)); $cl = (string)($d['U_CLASSE'] ?? '');
        $tp = $TA[art_tipo_codice(prji_art_categoria($cl), !empty($d['U_DPI']))];
        $v = ['descrizione' => $desc, 'um' => PRJI_ART_UM[$um] ?? strtolower($um), 'tipo_id' => (int)$tp['id'], 'attivo' => empty($d['NASCOSTO']) ? 1 : 0];
        if ($g && (int)$g['tipo_id'] === (int)$TA['CON']['id']) unset($v['tipo_id']);
        if ($g && isset(as_mappa($az)[(int)$g['id']])) unset($v['attivo']);   // v367: un articolo sostituito resta «non in uso» anche se in Project è ancora visibile
        $w = ['classe_id' => $CL['C-' . $cl] ?? null, 'sottoclasse_id' => $CL['S-' . ($d['U_SUBCLS'] ?? '')] ?? null, 'tipologia_id' => $CL['T-' . ($d['CLASSE'] ?? '')] ?? null,
              'voce_spesa_id' => $VDS[(string)($d['CANVDS'] ?? '')] ?? null, 'marca' => $t($d['MARCA'] ?? '', 60)];
        $fo = $FO[(string)($d['UAFORNITOR'] ?? '')] ?? null; $pz = isset($d['UAPREZZON']) && (float)$d['UAPREZZON'] > 0 ? round((float)$d['UAPREZZON'], 4) : null;
        if ($g) {
            $D = []; foreach ($v as $k => $x) if ((string)$x !== (string)$g[$k]) $D[$k] = [$g[$k], $x];
            $nt = mb_substr(aw_nota_pulita($d['NOTE'] ?? ''), 0, 2000); if ($nt !== '' && trim((string)($g['note'] ?? '')) === '') $D['note'] = [null, $nt];   // v366: nota di Project solo se nel gestionale è vuota
            $DA = []; foreach ($w as $k => $x) if ((string)$x !== (string)($g[$k] ?? '') || !$g['amm']) $DA[$k] = [$g[$k] ?? null, $x];
            $x = $fo ? ($AF[$g['id'] . '-' . $fo] ?? null) : null; $DF = $fo && $pz !== null && (!$x || abs((float)$x['prezzo'] - $pz) > 0.0001 || $x['data_prezzo'] !== $ua) ? ['ultimo prezzo' => [$x['prezzo'] ?? null, $pz]] : [];
            if (!$D && !$DA && !$DF) { $n['uguale']++; continue; }
            $n['aggiorna']++; $riga('articolo', $c, $desc, 'aggiorna', $D + $DA + $DF, '');
            if ($scrivi) { if ($D) $pdo->prepare('UPDATE articoli SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($D))) . ' WHERE id = ?')->execute(array_merge(array_column($D, 1), [$g['id']]));
                if ($DA) $amm->execute(array_merge([$g['id']], array_values($w), [$chi])); if ($DF) $af->execute([$g['id'], $fo, $pz, $ua, $g['id']]); }
            continue;
        }
        $n['nuovo']++; $riga('articolo', $c, $desc, 'nuovo', null, '');
        if ($scrivi) { $insA->execute([$az, $c, $v['descrizione'], $v['um'], $v['tipo_id'], (int)$tp['movimenta'], $v['attivo']]); $id = (int)$pdo->lastInsertId();
            if (($nt = mb_substr(aw_nota_pulita($d['NOTE'] ?? ''), 0, 2000)) !== '') $pdo->prepare('UPDATE articoli SET note = ? WHERE id = ?')->execute([$nt, $id]);   // v366
            anag_div('articoli', $id, 'strade', $az); $amm->execute(array_merge([$id], array_values($w), [$chi])); if ($fo && $pz !== null) $af->execute([$id, $fo, $pz, $ua, $id]); }
    }
    return $n;
}
const PRJI_BASI = ['voci_spesa' => 'Voce di spesa', 'pdc' => 'Conto', 'pagamenti' => 'Pagamento', 'aliquote_iva' => 'Aliquota IVA', 'banche' => 'Banca'];
/** Aggiorna una tabella di base dai record di Project [codice => campi]: nuovi, cambiati (prima → dopo), padri per prefisso del codice. */
function prji_base_tab(int $az, string $tab, array $R, bool $scrivi, string $chi, callable $riga, ?callable $padre = null): array
{
    $pdo = db(); $n = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0]; $og = $tab;
    $G = []; foreach ($pdo->query("SELECT * FROM $tab WHERE azienda_id = $az") as $r) $G[(string)$r['codice']] = $r;
    foreach ($R as $c => $v) { $c = (string)$c; $g = $G[$c] ?? null;
        if ($g) { $D = []; foreach ($v as $k => $x) { $p = $g[$k]; if (is_numeric($x) && is_numeric($p) ? abs((float)$x - (float)$p) > 0.0001 : (string)$x !== (string)$p) $D[$k] = [$p, $x]; }
            if (!$D) { $n['uguale']++; continue; }
            $n['aggiorna']++; $riga($og, $c, $v['descrizione'], 'aggiorna', $D, '');
            if ($scrivi) $pdo->prepare("UPDATE $tab SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($D))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_column($D, 1), [$chi, $g['id']]));
            continue; }
        $n['nuovo']++; $riga($og, $c, $v['descrizione'], 'nuovo', null, '');
        if ($scrivi) { $cols = $v + ['azienda_id' => $az, 'codice' => $c, 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $chi];
            $pdo->prepare("INSERT INTO $tab (" . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute(array_values($cols)); }
    }
    if ($scrivi && $padre) { $ID = []; foreach ($pdo->query("SELECT id, codice FROM $tab WHERE azienda_id = $az") as $r) $ID[(string)$r['codice']] = (int)$r['id'];
        $up = $pdo->prepare("UPDATE $tab SET padre_id = ? WHERE id = ? AND NOT (padre_id <=> ?)");
        foreach ($ID as $c => $id) { $pc = $padre((string)$c, $ID); $up->execute([$pc !== null ? $ID[$pc] : null, $id, $pc !== null ? $ID[$pc] : null]); } }
    return $n;
}
/** Corsa delle tabelle di base: voci di spesa, piano dei conti, pagamenti, aliquote IVA, banche dell'azienda. */
function prji_basi(int $az, bool $scrivi, string $chi, callable $riga): array
{
    $tot = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0]; $somma = function ($n) use (&$tot) { foreach ($n as $k => $v) $tot[$k] += $v; };
    $att = fn($d) => empty($d['NASCOSTO']) ? 1 : 0; $t = fn($v, $l = 255) => mb_substr(prji_t($v), 0, $l);
    $V = []; foreach (prji_righe('canvds') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '') continue;
        $V[$c] = ['descrizione' => $t($d['DESCRIZION'] ?? '') ?: $c, 'livello' => (int)($d['LIVELLO'] ?? 1), 'tipo' => [1 => 'costo', 2 => 'ricavo'][(int)($d['TIPO'] ?? 0)] ?? '', 'attivo' => 1]; }
    $somma(prji_base_tab($az, 'voci_spesa', $V, $scrivi, $chi, $riga, fn($c, $ID) => strlen($c) > 4 && isset($ID[substr($c, 0, 4)]) ? substr($c, 0, 4) : (strlen($c) > 2 && isset($ID[substr($c, 0, 2)]) ? substr($c, 0, 2) : null)));
    $VID = []; foreach (db()->query("SELECT id, codice FROM voci_spesa WHERE azienda_id = $az") as $r) $VID[(string)$r['codice']] = (int)$r['id'];
    $C = []; foreach (prji_righe('conti') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '') continue; $lv = 1; foreach ([2, 4, 6, 8] as $i => $k) if (substr($c, $k) !== str_repeat('0', strlen($c) - $k)) $lv = $i + 2;
        $C[$c] = ['descrizione' => $t($d['DESCRIZION'] ?? '') ?: $c, 'natura' => substr((string)($d['TIPOCONTO'] ?? ''), 0, 1), 'livello' => $lv, 'voce_spesa_id' => $VID[(string)($d['CODVDS'] ?? '')] ?? null, 'analitica' => empty($d['GESANA']) ? 0 : 1, 'attivo' => $att($d)]; }
    $somma(prji_base_tab($az, 'pdc', $C, $scrivi, $chi, $riga, function ($c, $ID) { foreach ([8, 6, 4, 2] as $k) { $p = str_pad(substr($c, 0, $k), strlen($c), '0'); if ($p !== $c && isset($ID[$p])) return $p; } return null; }));
    $P = []; foreach (prji_righe('pagament') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '') continue;
        $P[$c] = ['descrizione' => $t($d['DESCRIZION'] ?? '') ?: $c, 'modalita' => $t($d['PA_CODPAG'] ?? '', 4), 'condizioni' => $t($d['PA_TIPOPAG'] ?? '', 4), 'decorrenza' => substr((string)($d['PARTENZA'] ?? 'D'), 0, 1) ?: 'D',
            'rate' => max(1, (int)($d['NUMERORA'] ?? 1)), 'giorni_prima' => (int)($d['GGPRIMARA'] ?? 0), 'giorni_tra' => (int)($d['OGNINGIOR'] ?? 0), 'attivo' => $att($d)]; }
    $somma(prji_base_tab($az, 'pagamenti', $P, $scrivi, $chi, $riga));
    $I = []; foreach (prji_righe('aliquote') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '') continue;
        $I[$c] = ['descrizione' => $t($d['DESCRIZION'] ?? '') ?: $c, 'aliquota' => round((float)($d['ALIQUOTA'] ?? 0), 2), 'natura' => $t($d['PA_NATURA'] ?? '', 5), 'indetraibile' => round((float)($d['INDETRA'] ?? 0), 2),
            'esigibilita' => substr((string)($d['PA_ESIGIB'] ?? 'I'), 0, 1) ?: 'I', 'split' => empty($d['SPLIT_PAY']) ? 0 : 1, 'attivo' => $att($d)]; }
    $somma(prji_base_tab($az, 'aliquote_iva', $I, $scrivi, $chi, $riga));
    $PID = []; foreach (db()->query("SELECT id, codice FROM pdc WHERE azienda_id = $az") as $r) $PID[(string)$r['codice']] = (int)$r['id'];
    $B = []; foreach (prji_righe('banche') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c === '') continue;
        $iban = strtoupper(preg_replace('/\s/', '', ($d['CB_NAZIONE'] ?? 'IT') . ($d['CB_CIN_UE'] ?? '') . ($d['CIN'] ?? '') . ($d['ABICAB'] ?? '') . ($d['CONTOCORR'] ?? '')));
        $B[$c] = ['descrizione' => $t($d['DESCRIZION'] ?? '') ?: $c, 'iban' => strlen($iban) === 27 ? $iban : '', 'bic' => $t($d['CB_BIC'] ?? '', 11), 'pdc_id' => $PID[(string)($d['CONTO'] ?? '')] ?? null, 'attivo' => 1]; }
    $somma(prji_base_tab($az, 'banche', $B, $scrivi, $chi, $riga));
    return $tot;
}
/** Righe vive di una tabella della copia di Project. */
function prji_righe(string $tab): array
{
    $st = db()->prepare('SELECT dati FROM prj_rec WHERE tabella = ? AND eliminato IS NULL'); $st->execute([$tab]);
    return array_map(fn($r) => json_decode($r['dati'], true) ?: [], $st->fetchAll());
}
function prji_t($v): string { return trim(preg_replace('/\s+/', ' ', (string)($v ?? ''))); }
function prji_data($v): ?string { $v = substr((string)($v ?? ''), 0, 10); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && $v > '1901-01-01' ? $v : null; }
/** Livello del codice di Project (12 caratteri, 3 per livello): 1…4. */
function prji_livello(string $c): int { return substr($c, 9) !== '000' ? 4 : (substr($c, 6, 3) !== '000' ? 3 : (substr($c, 3, 3) !== '000' ? 2 : 1)); }

/** Committente del programma dal codice cliente di Project (C00002…): codice annotato, partita IVA univoca, ragione sociale. */
function prji_committenti(int $az): array
{
    $M = []; $piva = []; $nome = [];
    foreach (db()->query("SELECT id, ragione_sociale, partita_iva, note FROM clienti WHERE azienda_id = $az") as $c) {
        if (preg_match('/Codice nel gestionale:\s*(C\d+)/', (string)$c['note'], $m)) $M[$m[1]] = (int)$c['id'];
        if ($c['partita_iva']) $piva[$c['partita_iva']][] = (int)$c['id'];
        $nome[mb_strtolower(prji_t($c['ragione_sociale']))] = (int)$c['id'];
    }
    foreach (prji_righe('anagrafe') as $a) { $k = $a['CODICE'] ?? ''; if ($k === '' || isset($M[$k]) || $k[0] !== 'C') continue;
        $p = preg_replace('/\D/', '', (string)($a['PARTIVA'] ?? ''));
        if ($p !== '' && count($piva[$p] ?? []) === 1) $M[$k] = $piva[$p][0];
        elseif (isset($nome[mb_strtolower(prji_t($a['DESCRIZION'] ?? ''))])) $M[$k] = $nome[mb_strtolower(prji_t($a['DESCRIZION'] ?? ''))]; }
    $N = []; foreach (prji_righe('anagrafe') as $a) $N[$a['CODICE'] ?? ''] = prji_t($a['DESCRIZION'] ?? '');
    return [$M, $N];
}

/**
 * Corsa dei cantieri: accordi quadro, attuativi, ODL e cantieri. Esistenti: descrizione, CIG, importo, date, stato e collegamenti come in Project
 * (il committente resta quello del programma: nel programma le strutture territoriali ANAS sono committenti a parte). Nuovi: committente dal cliente di Project.
 */
function prji_cdc(int $az, bool $scrivi, string $chi, callable $riga): array
{
    $pdo = db(); [$COM, $NOMI] = prji_committenti($az);
    $P = [1 => [], 2 => [], 3 => [], 4 => []];
    foreach (prji_righe('cdcedili') as $d) { $c = (string)($d['CODICE'] ?? ''); if (preg_match('/^\d{12}$/', $c)) $P[prji_livello($c)][$c] = $d; }
    foreach ($P as &$x) ksort($x, SORT_STRING); unset($x);
    // nel programma lo stesso codice può esserci più volte, con committenti diversi (es. strutture territoriali ANAS, punti vendita): si tengono tutti
    $G = []; $COD = []; foreach (STR_TABELLE as $tp => $tab) foreach ($pdo->query("SELECT * FROM $tab WHERE azienda_id = $az ORDER BY id") as $r) { $G[$tp][(string)$r['codice']][] = $r; $COD[$tp][(int)$r['id']] = (string)$r['codice']; }
    $K = []; foreach ($pdo->query("SELECT * FROM v_cantieri_strade WHERE azienda_id = $az") as $r) $K[(string)$r['codice']] = $r;
    $n = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0]; $ID = ['aq' => [], 'att' => [], 'odl' => []];
    foreach (['aq', 'att', 'odl'] as $tp) foreach ($G[$tp] ?? [] as $c => $L) foreach ($L as $r) $ID[$tp][(string)$c][] = ['id' => (int)$r['id'], 'com' => (int)$r['committente_id']];
    $TP = [1 => 'aq', 2 => 'att', 3 => 'odl']; $PADRE = [2 => 'aq', 3 => 'att']; $CPADRE = [2 => 'aq_id', 3 => 'att_id'];
    $padreCod = fn(string $c, int $l) => $l === 2 ? substr($c, 0, 3) . '000000000' : ($l === 3 ? substr($c, 0, 6) . '000000' : substr($c, 0, 9) . '000');
    $scegli = fn(array $L, ?int $com) => array_values(array_filter($L, fn($x) => $com && $x['com'] === $com))[0] ?? $L[0];   // stesso committente, se c'è
    foreach ([1, 2, 3] as $l) { $tp = $TP[$l]; $tab = STR_TABELLE[$tp];
        foreach ($P[$l] as $c => $d) { $c = (string)$c;
            $desc = mb_substr(prji_t($d['DESCRIZION'] ?? '') ?: $c, 0, 255);
            $v = ['descrizione' => $desc, 'cig' => mb_substr(prji_t($d['CIG'] ?? ''), 0, 20) ?: null, 'importo' => (float)($d['IMPORTOCON'] ?? 0) > 0 ? round((float)$d['IMPORTOCON'], 2) : null,
                'data_inizio' => prji_data($d['DATINILAV'] ?? null), 'data_scadenza' => prji_data($d['DATFINLAV'] ?? null)];
            $chiuso = (int)($d['STATOCDC'] ?? 1) === 3;
            $pc = $l > 1 ? $padreCod($c, $l) : null; $PL = $pc ? ($ID[$PADRE[$l]][$pc] ?? []) : [];
            if ($l > 1 && !$PL) { $n['scarto']++; $riga($tp, $c, $desc, 'scarto', null, "il livello superiore $pc è stato scartato o non c'è in Project"); continue; }
            if (!empty($G[$tp][$c])) {
                foreach ($G[$tp][$c] as $g) {
                    $w = $v; $w['stato'] = $chiuso ? 'concluso' : ($g['stato'] === 'concluso' ? 'attivo' : null);
                    if ($l > 1 && ($COD[$PADRE[$l]][(int)$g[$CPADRE[$l]]] ?? null) !== $pc) $w[$CPADRE[$l]] = $scegli($PL, (int)$g['committente_id'])['id'];   // collegamento al livello superiore sbagliato o mancante
                    $D = []; foreach ($w as $k => $x) { if ($x === null) continue; $p = $g[$k] ?? null;
                        if (is_numeric($x) && is_numeric($p) ? abs((float)$x - (float)$p) > 0.004 : (string)$x !== (string)$p) $D[$k] = [$p, $x]; }
                    if (!$D) { $n['uguale']++; continue; }
                    $n['aggiorna']++; $riga($tp, $c, $desc, 'aggiorna', $D, count($G[$tp][$c]) > 1 ? 'codice presente ' . count($G[$tp][$c]) . ' volte nel programma (committenti diversi)' : '');
                    if ($scrivi) $pdo->prepare("UPDATE $tab SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($D))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')
                        ->execute(array_merge(array_column($D, 1), [$chi, $g['id']]));
                }
                continue;
            }
            $cp = $COM[$d['CLIENTE'] ?? ''] ?? null; $padre = $PL ? $scegli($PL, $cp) : null; $com = $padre['com'] ?? $cp;
            if (!$com) { $cl = prji_t($d['CLIENTE'] ?? ''); $n['scarto']++;
                $riga($tp, $c, $desc, 'scarto', null, isset($NOMI[$cl]) ? "committente $cl «{$NOMI[$cl]}» non ancora nel programma (arriva con l'importazione dei clienti)" : 'in Project non è indicato il cliente (campo cliente vuoto o incompleto: «' . $cl . '»)'); continue; }
            if ($chiuso) $v['stato'] = 'concluso';
            $n['nuovo']++; $riga($tp, $c, $desc, 'nuovo', array_filter($v, fn($x) => $x !== null), '');
            $id = 0;
            if ($scrivi) { $cols = array_filter($v, fn($x) => $x !== null) + ['azienda_id' => $az, 'committente_id' => $com, 'codice' => $c, 'aggiornato' => gmdate('Y-m-d H:i:s'), 'aggiornato_da' => $chi];
                if ($padre) $cols[$CPADRE[$l]] = $padre['id'];
                $pdo->prepare("INSERT INTO $tab (" . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute(array_values($cols)); $id = (int)$pdo->lastInsertId(); $COD[$tp][$id] = $c; }
            $ID[$tp][$c][] = ['id' => $id, 'com' => $com];   // in prova l'id è 0: i figli risultano comunque «nuovi»
        } }
    foreach ($P[4] as $c => $d) { $c = (string)$c;
        $desc = mb_substr(prji_t($d['DESCRIZION'] ?? '') ?: $c, 0, 255);
        $oc = $padreCod($c, 4); $OL = $ID['odl'][$oc] ?? [];
        if (!$OL) { $n['scarto']++; $riga('cantiere', $c, $desc, 'scarto', null, "manca l'ODL $oc (scartato o assente in Project)"); continue; }
        $g = $K[$c] ?? null; $cp = $g ? (int)$g['cliente_id'] : ($COM[$d['CLIENTE'] ?? ''] ?? null);
        $odl = ($g && ($COD['odl'][(int)$g['odl_id']] ?? null) === $oc) ? ['id' => (int)$g['odl_id'], 'com' => $cp] : $scegli($OL, $cp);
        $atl = $ID['att'][substr($c, 0, 6) . '000000'] ?? []; $aql = $ID['aq'][substr($c, 0, 3) . '000000000'] ?? [];
        $att = ($g && ($COD['att'][(int)$g['att_id']] ?? null) === substr($c, 0, 6) . '000000') ? (int)$g['att_id'] : ($atl ? $scegli($atl, $odl['com'])['id'] : null);
        $aq = ($g && ($COD['aq'][(int)$g['aq_id']] ?? null) === substr($c, 0, 3) . '000000000') ? (int)$g['aq_id'] : ($aql ? $scegli($aql, $odl['com'])['id'] : null);
        $v = ['descrizione' => $desc, 'codice_project' => $c, 'attivo' => (int)($d['STATOCDC'] ?? 1) === 3 ? 0 : 1, 'aq_id' => $aq, 'att_id' => $att, 'odl_id' => $odl['id']];
        if ($g) {
            $D = []; foreach ($v as $k => $x) { $p = $g[$k] ?? null; if ((string)$x !== (string)$p) $D[$k] = [$p, $x]; }
            if (!empty($d['LAT']) && !empty($d['LONG']) && $g['latitudine'] === null) { $D['latitudine'] = [null, (float)$d['LAT']]; $D['longitudine'] = [null, (float)$d['LONG']]; }   // coordinate solo se mancano
            if (!$D) { $n['uguale']++; continue; }
            $n['aggiorna']++; $riga('cantiere', $c, $desc, 'aggiorna', $D, '');
            if ($scrivi) cant_scrivi((int)$g['id'], array_map(fn($x) => $x[1], $D), 'strade', $az, $chi);
            continue;
        }
        $com = $odl['com'] ?: $cp;
        $n['nuovo']++; $riga('cantiere', $c, $desc, 'nuovo', ['descrizione' => $desc, 'attivo' => $v['attivo']], '');
        if ($scrivi) cant_scrivi(0, ['azienda_id' => $az, 'codice' => $c, 'cliente_id' => $com] + $v + (!empty($d['LAT']) && !empty($d['LONG']) ? ['latitudine' => (float)$d['LAT'], 'longitudine' => (float)$d['LONG']] : []), 'strade', $az, $chi);
    }
    return $n;
}
/** Corsa dei centri di costo (codici con lettere di cdcedili): albero per livelli, gruppo = prime 3 lettere. */
function prji_centri(int $az, bool $scrivi, string $chi, callable $riga): array
{
    $pdo = db(); $n = ['nuovo' => 0, 'aggiorna' => 0, 'uguale' => 0, 'scarto' => 0];
    $P = []; foreach (prji_righe('cdcedili') as $d) { $c = (string)($d['CODICE'] ?? ''); if ($c !== '' && !preg_match('/^\d{12}$/', $c)) $P[$c] = $d; }
    ksort($P, SORT_STRING);
    $G = []; foreach ($pdo->query("SELECT * FROM centri_costo WHERE azienda_id = $az") as $r) $G[$r['codice']] = $r;
    $padre = function (string $c) use ($P): ?string { if (strlen($c) !== 12) return null; $l = prji_livello($c); if ($l === 1) return null;
        $p = $l === 4 ? substr($c, 0, 9) . '000' : ($l === 3 ? substr($c, 0, 6) . '000000' : substr($c, 0, 3) . '000000000'); return isset($P[$p]) ? $p : null; };
    foreach ($P as $c => $d) { $c = (string)$c;
        $desc = mb_substr(prji_t($d['DESCRIZION'] ?? '') ?: $c, 0, 255); $pc = $padre($c);
        $v = ['descrizione' => $desc, 'livello' => strlen($c) === 12 ? prji_livello($c) : 1, 'gruppo' => substr($c, 0, 3), 'attivo' => (int)($d['STATOCDC'] ?? 1) === 3 ? 0 : 1, 'note' => prji_t($d['NOTE'] ?? '') ?: null];
        $g = $G[$c] ?? null;
        if ($g) { $D = []; foreach ($v as $k => $x) if ((string)$x !== (string)$g[$k]) $D[$k] = [$g[$k], $x];
            if (!$D) { $n['uguale']++; continue; }
            $n['aggiorna']++; $riga('centro', $c, $desc, 'aggiorna', $D, '');
            if ($scrivi) $pdo->prepare('UPDATE centri_costo SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($D))) . ', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?')->execute(array_merge(array_column($D, 1), [$chi, $g['id']]));
            continue; }
        $n['nuovo']++; $riga('centro', $c, $desc, 'nuovo', ['descrizione' => $desc, 'padre' => $pc], '');
        if ($scrivi) { $pdo->prepare('INSERT INTO centri_costo (azienda_id, codice, descrizione, livello, gruppo, attivo, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
                ->execute([$az, $c, $v['descrizione'], $v['livello'], $v['gruppo'], $v['attivo'], $v['note'], $chi]); $G[$c] = ['id' => (int)$pdo->lastInsertId()] + $v; }
    }
    if ($scrivi) foreach ($P as $c => $d) if (($pc = $padre((string)$c)) && isset($G[$c]['id'], $G[$pc]['id'])) $pdo->prepare('UPDATE centri_costo SET padre_id = ? WHERE id = ? AND padre_id <=> NULL')->execute([$G[$pc]['id'], $G[$c]['id']]);
    return $n;
}
/** Esegue una corsa (prova o definitiva) e archivia il rapporto. */
function prji_corsa(int $az, string $archivio, bool $definitiva, string $chi): array
{
    if (!isset(PRJI_ARCHIVI[$archivio])) errore('Archivio non previsto.');
    $serve = ['basi' => 'conti', 'soggetti' => 'anagrafe', 'articoli' => 'magart', 'mezzi' => 'mezzi', 'dipendenti' => 'dipendenti'][$archivio] ?? 'cdcedili';
    if (!(int)db()->query("SELECT COUNT(*) FROM prj_rec WHERE tabella = '$serve'")->fetchColumn()) errore("La copia di Project non ha ancora la tabella $serve: fai prima un giro dell'agente.");
    @set_time_limit(600); $t = microtime(true); $pdo = db();
    $pdo->prepare('INSERT INTO prj_corse (azienda_id, archivio, tipo, creato, creato_da, esito) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, ?)')->execute([$az, $archivio, $definitiva ? 'definitiva' : 'prova', $chi, 'in corso']);
    $id = (int)$pdo->lastInsertId(); $buf = [];
    $flush = function () use (&$buf, $pdo, $id) { if (!$buf) return; $pdo->prepare('INSERT INTO prj_corse_righe (corsa_id, oggetto, codice, descrizione, azione, dettaglio, motivo) VALUES ' . implode(', ', array_fill(0, count($buf), '(?, ?, ?, ?, ?, ?, ?)')))
        ->execute(array_merge(...array_map(fn($r) => array_merge([$id], $r), $buf))); $buf = []; };
    $riga = function (string $og, string $cod, string $desc, string $az2, ?array $det, string $motivo) use (&$buf, $flush) {
        $buf[] = [$og, $cod, mb_substr($desc, 0, 255), $az2, $det ? json_encode($det, JSON_UNESCAPED_UNICODE) : null, mb_substr($motivo, 0, 500)]; if (count($buf) >= 300) $flush(); };
    try {
        if ($definitiva) $pdo->beginTransaction();
        $n = ['cdc' => 'prji_cdc', 'centri' => 'prji_centri', 'basi' => 'prji_basi', 'soggetti' => 'prji_soggetti', 'articoli' => 'prji_articoli', 'mezzi' => 'prji_mezzi', 'dipendenti' => 'prji_dipendenti'][$archivio]($az, $definitiva, $chi, $riga);
        if ($definitiva && in_array($archivio, ['basi', 'soggetti'], true)) $n['conversioni'] = cv_allinea_project($az, $chi);   // v325: conversioni verso Project allineate ai codici
        if ($definitiva) $pdo->commit();
        $flush();
        $pdo->prepare("UPDATE prj_corse SET durata = ?, riepilogo = ?, esito = 'ok' WHERE id = ?")->execute([round(microtime(true) - $t, 1), json_encode($n), $id]);
        return ['id' => $id] + $n;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->prepare("UPDATE prj_corse SET esito = 'errore', messaggio = ? WHERE id = ?")->execute([mb_substr($e->getMessage(), 0, 1000), $id]);
        throw $e;
    }
}
