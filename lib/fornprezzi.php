<?php
/**
 * v256: listini ricostruiti dei fornitori e storico dei prezzi d'acquisto.
 * - Listino ufficiale: documenti LIF (lib/listini.php), autorizzati e con la validità.
 * - Listino ricostruito: per fornitore, gli articoli che non sono nel suo listino ufficiale in vigore, con l'ultimo prezzo trovato nei documenti
 *   (ordini OF, DDT DF, fatture FF e carichi di magazzino CM del gestionale, non in bozza né annullati) e negli ultimi acquisti di Project.
 * - Storico: la vista v_forn_prezzi unisce le righe dei documenti (nessun dato copiato) e forn_prezzi_project, che conserva ogni ultimo prezzo
 *   d'acquisto letto da Project con la sua data (in articoli_ultimo_acquisto resta solo l'ultimo).
 * Prezzo proposto (richiesta d'acquisto e documenti): listino ufficiale in vigore, altrimenti l'ultimo prezzo del listino ricostruito, con data e documento.
 */
if (!defined('PREVISTO')) exit;

const FP_FONTI = ['OF' => 'Ordine', 'DF' => 'DDT', 'FF' => 'Fattura', 'CM' => 'Carico di magazzino', 'PRJ' => 'Project (ultimo acquisto)'];

function fp_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS forn_prezzi_project (articolo_id INT NOT NULL, fornitore_id INT NOT NULL, data DATE NOT NULL, prezzo DECIMAL(12,4) NOT NULL,
        letto DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (articolo_id, fornitore_id, data, prezzo), KEY k_fpp_forn (fornitore_id, articolo_id),
        CONSTRAINT fk_fpp_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE, CONSTRAINT fk_fpp_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE CASCADE) $T");
    if (tabella_esiste('articoli_ultimo_acquisto'))
        $pdo->exec("INSERT IGNORE INTO forn_prezzi_project (articolo_id, fornitore_id, data, prezzo) SELECT articolo_id, fornitore_id, COALESCE(data, DATE(aggiornato)), prezzo FROM articoli_ultimo_acquisto WHERE prezzo > 0");
    fp_vista($pdo);
}
function fp_vista(PDO $pdo): void
{
    $pdo->exec("CREATE OR REPLACE VIEW v_forn_prezzi AS
        SELECT h.azienda_id, h.fornitore_id, r.articolo_id, h.data, ROUND(r.prezzo * (1 - COALESCE(r.sconto, 0) / 100), 4) prezzo, r.um, r.quantita, t.codice fonte, h.id testa_id, r.id riga_id,
            CONCAT(t.codice, ' ', h.anno, '/', h.numero) rif
        FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id
        WHERE t.codice IN ('OF', 'DF', 'FF', 'CM') AND h.stato NOT IN ('bozza', 'annullato', 'rifiutato') AND h.fornitore_id IS NOT NULL AND r.articolo_id IS NOT NULL AND r.prezzo > 0
        UNION ALL
        SELECT a.azienda_id, p.fornitore_id, p.articolo_id, p.data, p.prezzo, a.um, NULL, 'PRJ', NULL, NULL, 'Project'
        FROM forn_prezzi_project p JOIN articoli a ON a.id = p.articolo_id");
}
/** Da Project: un ultimo prezzo d'acquisto nuovo o cambiato entra nello storico (chiamata dall'importazione degli articoli). */
function fp_da_project(int $articolo, int $fornitore, float $prezzo, ?string $data): void
{
    if ($prezzo <= 0 || !tabella_esiste('forn_prezzi_project')) return;
    db()->prepare('INSERT IGNORE INTO forn_prezzi_project (articolo_id, fornitore_id, data, prezzo) VALUES (?, ?, ?, ?)')->execute([$articolo, $fornitore, $data ?: gmdate('Y-m-d'), round($prezzo, 4)]);
}
function fp_riga(array $r): array
{
    return ['data' => $r['data'], 'prezzo' => (float)$r['prezzo'], 'um' => (string)($r['um'] ?? ''), 'quantita' => $r['quantita'] !== null ? (float)$r['quantita'] : null,
        'fonte' => $r['fonte'], 'fonteNome' => FP_FONTI[$r['fonte']] ?? $r['fonte'], 'rif' => $r['rif'], 'testaId' => $r['testa_id'] ? (int)$r['testa_id'] : null];
}
/** Storico dei prezzi di un articolo presso un fornitore (dal più recente). */
function fp_storico(int $az, int $forn, int $art): array
{
    $st = db()->prepare('SELECT * FROM v_forn_prezzi WHERE azienda_id = ? AND fornitore_id = ? AND articolo_id = ? ORDER BY data DESC, riga_id DESC LIMIT 200'); $st->execute([$az, $forn, $art]);
    return array_map('fp_riga', $st->fetchAll());
}
/** Ultimo prezzo trovato per ogni coppia articolo-fornitore richiesta (fornitori: tutti quelli con prezzi se vuoto). [articolo][fornitore] => riga + n. */
function fp_ultimi(int $az, array $articoli, array $fornitori = []): array
{
    $articoli = array_values(array_filter(array_map('intval', $articoli))); if (!$articoli) return [];
    $w = 'azienda_id = ' . $az . ' AND articolo_id IN (' . implode(',', $articoli) . ')' . ($fornitori ? ' AND fornitore_id IN (' . implode(',', array_map('intval', $fornitori)) . ')' : '');
    $O = [];
    foreach (db()->query("SELECT * FROM v_forn_prezzi WHERE $w ORDER BY data DESC, riga_id DESC") as $r) {
        $a = (int)$r['articolo_id']; $f = (int)$r['fornitore_id'];
        if (!isset($O[$a][$f])) $O[$a][$f] = fp_riga($r) + ['n' => 0];
        $O[$a][$f]['n']++;
    }
    return $O;
}
/**
 * Listino ricostruito di un fornitore: articoli con prezzi trovati, l'ultimo prezzo, quanti prezzi, minimo e massimo, se l'articolo è nel listino ufficiale in vigore
 * (e a che prezzo). $tutti = false: solo gli articoli fuori dal listino ufficiale (il listino ricostruito vero e proprio).
 */
function fp_ricostruito(int $az, int $forn, bool $tutti): array
{
    $uff = lif_voci($forn, gmdate('Y-m-d'));
    $st = db()->prepare('SELECT p.*, a.codice, a.descrizione FROM v_forn_prezzi p JOIN articoli a ON a.id = p.articolo_id WHERE p.azienda_id = ? AND p.fornitore_id = ? ORDER BY a.codice, p.data DESC, p.riga_id DESC');
    $st->execute([$az, $forn]); $O = [];
    foreach ($st as $r) {
        $a = (int)$r['articolo_id'];
        if (!isset($O[$a])) $O[$a] = ['articoloId' => $a, 'codice' => $r['codice'], 'descrizione' => $r['descrizione'], 'ultimo' => fp_riga($r), 'n' => 0, 'min' => null, 'max' => null,
            'ufficiale' => isset($uff[$a]) ? ['prezzo' => (float)$uff[$a]['prezzo'], 'listino' => $uff[$a]['listino']] : null];
        $p = (float)$r['prezzo']; $O[$a]['n']++; $O[$a]['min'] = $O[$a]['min'] === null ? $p : min($O[$a]['min'], $p); $O[$a]['max'] = $O[$a]['max'] === null ? $p : max($O[$a]['max'], $p);
    }
    return array_values(array_filter($O, fn($x) => $tutti || !$x['ufficiale']));
}
/** Prezzo da proporre: listino ufficiale in vigore, altrimenti l'ultimo del listino ricostruito. */
function fp_prezzo(int $az, int $art, int $forn, ?string $data = null): ?array
{
    if ($lp = listino_fornitore_prezzo($art, $forn, $data)) return ['prezzo' => $lp['prezzo'], 'origine' => 'listino', 'listino' => $lp['listino']];
    $u = fp_ultimi($az, [$art], [$forn])[$art][$forn] ?? null;
    return $u ? ['prezzo' => $u['prezzo'], 'origine' => 'ricostruito', 'data' => $u['data'], 'rif' => $u['rif'], 'fonteNome' => $u['fonteNome']] : null;
}
/** Fornitori con listini ricostruiti (prezzi trovati), con il numero di articoli. */
function fp_fornitori(int $az): array
{
    return array_map(fn($r) => ['id' => (int)$r['fornitore_id'], 'nome' => $r['ragione_sociale'], 'articoli' => (int)$r['n'], 'ultimo' => $r['u']],
        db()->query("SELECT p.fornitore_id, f.ragione_sociale, COUNT(DISTINCT p.articolo_id) n, MAX(p.data) u FROM v_forn_prezzi p JOIN fornitori f ON f.id = p.fornitore_id WHERE p.azienda_id = $az GROUP BY p.fornitore_id, f.ragione_sociale ORDER BY f.ragione_sociale")->fetchAll());
}
