<?php
/* ================= «Da fare» generale (v307): Amministrazione › Da fare =================
 * Promemoria di lavoro che non stanno nei «📝 Da fare» delle singole pagine (contratti, codici punzonati…): dati da completare, prove sul campo,
 * decisioni in sospeso. Li vede e li gestisce chi amministra; ognuno ha l'area, il collegamento alla pagina, chi l'ha scritto e chi l'ha fatto.
 */
defined('PREVISTO') or exit;

const DAFARE_AREE = ['magazzino' => 'Magazzino', 'contratti' => 'Contratti', 'segnaletica' => 'Segnaletica', 'anagrafiche' => 'Anagrafiche', 'app' => 'App', 'archivio' => 'Archivio e OCR', 'altro' => 'Altro'];

function dafare_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS dafare (id INT AUTO_INCREMENT PRIMARY KEY, area VARCHAR(20) NOT NULL DEFAULT 'altro', testo VARCHAR(1000) NOT NULL, link VARCHAR(120) NOT NULL DEFAULT '',
        ordine INT NOT NULL DEFAULT 0, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', fatto_il DATETIME NULL, fatto_da VARCHAR(60) NOT NULL DEFAULT '', nota VARCHAR(1000) NOT NULL DEFAULT '', KEY k_df (fatto_il, area)) $T");
    if ((int)$pdo->query('SELECT COUNT(*) FROM dafare')->fetchColumn()) return;
    // annotazioni di lavoro del 10/12/2026 che non sono già nei «Da fare» delle pagine (lo storico delle barriere, i codici incidente e i fornitori Gabaglio / Edil San Felice sono nel «Da fare» dei codici punzonati)
    $L = [
        ['archivio', 'Lettura OCR della cartella 150 ferma dal 09/12 sera (agente bloccato su un file): chiudere il python.exe bloccato, cancellare testi.lock nella cartella dell\'agente, sostituire prj_agente.py con la versione 1.7.2 (dal pacchetto dell\'agente della cartella 150), rilanciare «python prj_agente.py --testi --minuti 10» e mandare il file prj_agente.log.', '#strarchivio'],
        ['archivio', 'PC della control room: sospensione su «Mai», perché la lettura notturna dei testi possa girare.', '#strarchivio'],
        ['magazzino', 'Fare l\'inventario iniziale (magazzini e furgoni, con il costo unitario): finché manca, il registro di magazzino non corrisponde alla realtà.', '#strinventario'],
        ['magazzino', 'Approfondire se mettere nell\'inventario e nel registro di magazzino la segnaletica di cantiere, i DPI e le attrezzature (per ora esclusi).', '#articoli'],
        ['magazzino', 'Stampare le etichette QR per scaffali e furgoni quando si comincia con la lettura dei codici.', '#strinventario'],
        ['magazzino', 'Provare «🤖 Leggi il DDT» con un DDT reale (provato solo con un servizio di prova).', '#strricevimento'],
        ['app', 'Provare l\'app 1.27.0 su un telefono vero: lettura dei codici con la fotocamera, carico e rientro del furgone.', ''],
        ['app', 'In Ruoli e permessi dare la funzione dell\'app «magazzino» (e «Conteggi degli inventari») ai ruoli che servono: di base ce l\'hanno magazzino e titolare.', '#permessi'],
        ['anagrafiche', 'Completare i contatti dei centri di esercizio CEBO1–CEBO5.', '#strcentri'],
        ['contratti', 'Completare tipologia (lavori/servizi) e numero SAP sugli attuativi.', '#strcontratti'],
        ['anagrafiche', 'Completare codice fiscale e CAP del fornitore Imeva S.p.A.', '#fornitori'],
        ['segnaletica', 'Aggiungere nella distinta dello schema F.4 i pannelli di deviazione ed eventuali pannelli di distanza in più.', '#strsegn'],
    ];
    $ins = $pdo->prepare("INSERT INTO dafare (area, testo, link, ordine, creato, creato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), 'aggiornamento')");
    foreach ($L as $i => $x) $ins->execute([$x[0], $x[1], $x[2], $i + 1]);
}
function dafare_api(string $a): void
{
    $u = richiedi_amministratore();
    switch ($a) {
        case 'dafare_elenco':
            json_out(['voci' => array_map(fn($x) => ['id' => (int)$x['id'], 'area' => $x['area'], 'testo' => $x['testo'], 'link' => $x['link'], 'creato' => $x['creato'], 'creatoDa' => $x['creato_da'],
                'fattoIl' => $x['fatto_il'], 'fattoDa' => $x['fatto_da'], 'nota' => $x['nota']], db()->query('SELECT * FROM dafare ORDER BY fatto_il IS NOT NULL, fatto_il DESC, ordine, id')->fetchAll()), 'aree' => DAFARE_AREE]);
        case 'dafare_salva':
            $in = input(); $id = (int)($in['id'] ?? 0); $ar = array_key_exists($in['area'] ?? '', DAFARE_AREE) ? $in['area'] : 'altro';
            $t = testo($in['testo'] ?? '', 1000, true, 'Testo'); $l = (string)($in['link'] ?? ''); if ($l !== '' && !preg_match('/^#[a-z0-9\/]{2,60}$/', $l)) $l = '';
            if ($id) db()->prepare('UPDATE dafare SET area = ?, testo = ?, link = ? WHERE id = ?')->execute([$ar, $t, $l, $id]);
            else db()->prepare('INSERT INTO dafare (area, testo, link, ordine, creato, creato_da) VALUES (?, ?, ?, (SELECT COALESCE(MAX(x.ordine), 0) + 1 FROM dafare x), UTC_TIMESTAMP(), ?)')->execute([$ar, $t, $l, $u['username']]);
            registra('dafare_salva', mb_substr($t, 0, 120)); json_out(['ok' => true]);
        case 'dafare_fatto':
            $in = input(); $id = (int)($in['id'] ?? 0);
            if (!empty($in['riapri'])) db()->prepare("UPDATE dafare SET fatto_il = NULL, fatto_da = '', nota = '' WHERE id = ?")->execute([$id]);
            else db()->prepare('UPDATE dafare SET fatto_il = UTC_TIMESTAMP(), fatto_da = ?, nota = ? WHERE id = ?')->execute([$u['username'], testo($in['nota'] ?? '', 1000, false, 'Nota'), $id]);
            registra('dafare_fatto', "voce $id"); json_out(['ok' => true]);
        case 'dafare_elimina':
            $id = (int)(input()['id'] ?? 0); db()->prepare('DELETE FROM dafare WHERE id = ?')->execute([$id]); registra('dafare_elimina', "voce $id"); json_out(['ok' => true]);
    }
}
