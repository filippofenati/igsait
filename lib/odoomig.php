<?php
/**
 * v258: migrazione della contabilità da Project a Odoo (prova).
 * Passo 1 — tabelle di corrispondenza Project → Odoo, proposte dal programma con regole fisse (non intelligenza artificiale) e confermate dall'amministrazione:
 *   piano dei conti (in Odoo si tengono i codici e le descrizioni di Project; dal mastro il tipo di conto di Odoo), codici IVA (imposte di vendita e d'acquisto),
 *   registri IVA (giornali) e pagamenti (termini di pagamento).
 * Le proposte si calcolano ogni volta dalla copia di Project (prj_rec) e dalle imposte del database Odoo della migrazione: si salva solo la decisione dell'amministrazione
 *   (odoo_mig_mappa), nessuna copia dei dati. Su Odoo in questo passo si legge soltanto.
 * Database Odoo della migrazione: impostazioni odoo_mig_url / odoo_mig_db / odoo_mig_utente / odoo_mig_chiave (cifrata), separato dal collegamento normale (odoo_url / odoo_db)
 *   e dal database dimostrativo della prova. v341: qualsiasi server Odoo (Online o installato altrove), con utente e chiave propri.
 * v341: le decisioni non contengono mai numeri interni di Odoo: solo chiavi stabili (codice del conto, nome e uso dell'imposta, codice del giornale).
 *   Il numero interno si cerca nel database della migrazione al momento di scrivere e si tiene solo in odoo_mig_rif (per database).
 * v341: prima di scrivere, il controllo del database (om_controlla, solo lettura) deve essere riuscito per lo stesso indirizzo, database e utente.
 */
if (!defined('PREVISTO')) exit;

const OM_TIPI = ['conto' => 'Piano dei conti', 'iva' => 'Codici IVA', 'registro' => 'Registri IVA', 'pagamento' => 'Pagamenti', 'soggetto' => 'Clienti e fornitori'];
/** v258 (fase 2): archivi di Project per la migrazione, mandati dall'agente 1.5.1 solo con i campi e le righe che servono (prima nota dal 2026, scadenze tutte). */
const OM_DAL = '2026-01-01';
const OM_PRJ = [
    'teste' => ['min' => '1.5.1', 'campi' => ['ID', 'ID_DOC', 'ESERCIZIO', 'NUMMOV', 'DATAREG', 'DATACOMP', 'DATACOMIVA', 'DATARIF', 'NUMRIF', 'TIPODOC', 'PROTOCOLLO', 'DESCRIZION', 'CAUSALE', 'TIPOCAU',
        'CODREGIVA', 'CODPAG', 'CODICECF', 'IMPORTOLIT', 'IMPONIBILE', 'TOTIVA', 'TOTINDED', 'PROVVISOR', 'CANTIERE', 'ID_FE', 'CODVALUTA'], 'filtro' => [['DATAREG', 'da', OM_DAL]]],
    'righe' => ['min' => '1.5.1', 'campi' => ['ID', 'ID_TESTA', 'NUMRIGA', 'TIPORIGA', 'CODCONTO', 'CODICECF', 'DAREFLAG', 'IMPORTOLIT', 'CODREG', 'PARTANNO', 'PARTNUM', 'IDSCAD', 'CODIVA',
        'IMPONIBILE', 'SOLOIVA', 'CAUSALE', 'TIPOCAU', 'DATAREG', 'ESREG', 'DATACOMP', 'DATACOMIVA', 'PROVVISOR', 'CANTIERE'], 'filtro' => [['DATAREG', 'da', OM_DAL]]],
    'scadenze' => ['min' => '1.5.1', 'campi' => ['ID', 'ID_PNOTA', 'ID_RIGAPN', 'CODPAG', 'DATAFATT', 'NUMFATT', 'DATASCAD', 'CODCF', 'TIPO', 'PAGATO', 'GIAPAGATA', 'INSOLUTO', 'IMPEFF', 'IMPTOTFATT',
        'IMPORTOPAG', 'DATAPAG', 'PARTANNO', 'PARTNUM', 'CODBANCA', 'CANTIERE'], 'filtro' => []]];
const OM_TIPI_CONTO = ['asset_receivable' => 'Crediti v/clienti (partitario)', 'asset_cash' => 'Banca e cassa', 'asset_current' => 'Attivo circolante', 'asset_non_current' => 'Immobilizzazioni (non correnti)',
    'asset_prepayments' => 'Ratei e risconti attivi', 'asset_fixed' => 'Immobilizzazioni materiali', 'liability_payable' => 'Debiti v/fornitori (partitario)', 'liability_credit_card' => 'Carta di credito',
    'liability_current' => 'Passività correnti', 'liability_non_current' => 'Passività non correnti', 'equity' => 'Patrimonio netto', 'equity_unaffected' => 'Utile dell\'esercizio in corso',
    'equity_retained' => 'Utili portati a nuovo', 'income' => 'Ricavi', 'income_other' => 'Altri ricavi e proventi', 'expense' => 'Costi', 'expense_other' => 'Altri costi e oneri',
    'expense_depreciation' => 'Ammortamenti', 'expense_direct_cost' => 'Costo del venduto', 'off_balance' => 'Conti d\'ordine (fuori bilancio)'];

function om_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS odoo_mig_mappa (azienda_id INT NOT NULL, tipo VARCHAR(12) NOT NULL, codice VARCHAR(30) NOT NULL, decisione TEXT NULL, stato VARCHAR(12) NOT NULL DEFAULT 'confermata',
        nota VARCHAR(500) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(120) NOT NULL DEFAULT '', PRIMARY KEY (azienda_id, tipo, codice),
        CONSTRAINT fk_om_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE, CONSTRAINT ck_om_tipo CHECK (tipo IN ('conto', 'iva', 'registro', 'pagamento', 'soggetto')),
        CONSTRAINT ck_om_stato CHECK (stato IN ('confermata', 'da_decidere'))) $T");
}
/** v258 fase 2 (schema 167): clienti e fornitori nelle decisioni; prima nota 2026 e scadenze di Project nella copia (agente 1.5.1). */
function om_167(PDO $pdo): void
{
    if (tabella_esiste('odoo_mig_mappa')) { try { $pdo->exec('ALTER TABLE odoo_mig_mappa DROP CONSTRAINT ck_om_tipo'); } catch (Throwable $e) {}
        $pdo->exec("ALTER TABLE odoo_mig_mappa ADD CONSTRAINT ck_om_tipo CHECK (tipo IN ('conto', 'iva', 'registro', 'pagamento', 'soggetto'))"); }
    $pdo->exec("UPDATE prj_sync_tab SET attiva = 1, chiave = 'ID' WHERE tabella IN ('teste', 'righe', 'scadenze')");
}
/** Database Odoo della migrazione (di prova): le chiamate di questo file vanno lì. */
function om_odoo(): array
{
    $u = rtrim(impostazione('odoo_mig_url', ''), '/'); if ($u === '') throw new RuntimeException('Indica prima il database Odoo della migrazione (di prova).');
    $db = impostazione('odoo_mig_db', ''); $ut = impostazione('odoo_mig_utente', '');
    if ($db === '' || $ut === '') throw new RuntimeException('Indica database e utente del database Odoo della migrazione.');
    $GLOBALS['ODOO_ALT'] = ['url' => $u, 'db' => $db, 'utente' => $ut, 'chiave' => posta_decifra(impostazione('odoo_mig_chiave', '')), 'quiet' => true];   // v341: utente e chiave propri
    return $GLOBALS['ODOO_ALT'];
}
/** v341: impronta della destinazione (indirizzo, database, utente): il controllo vale solo per quella. */
function om_destinazione(): string { return rtrim(impostazione('odoo_mig_url', ''), '/') . '|' . impostazione('odoo_mig_db', '') . '|' . impostazione('odoo_mig_utente', ''); }
/** v341: indirizzi da non usare mai per la migrazione: collegamento normale e database dimostrativo della prova. */
function om_vietati(): array
{
    $V = [rtrim(impostazione('odoo_url', ''), '/'), rtrim(impostazione('odoo_prova_url', ''), '/'), rtrim((string)(config()['odoo_demo']['url'] ?? ''), '/')];
    return array_values(array_filter(array_map('strtolower', $V)));
}
function om_righe(string $tab): array
{
    $st = db()->prepare("SELECT dati FROM prj_rec WHERE tabella = ? AND eliminato IS NULL"); $st->execute([$tab]);
    return array_map(fn($r) => json_decode($r['dati'], true) ?: [], $st->fetchAll());
}
/** Livello del conto di Project (codice a 11 cifre: gruppo, sezione, mastro, sottomastro, conto). 5 = conto movimentabile. */
function om_livello(string $c): int { return substr($c, 8) !== '000' ? 5 : (substr($c, 6, 2) !== '00' ? 4 : (substr($c, 4, 2) !== '00' ? 3 : (substr($c, 2, 2) !== '00' ? 2 : 1))); }

/* ---------- piano dei conti ---------- */
function om_tipo_conto(array $d): array
{
    $c = (string)$d['CODICE']; $m = substr($c, 0, 6); $s = substr($c, 0, 4); $ds = mb_strtolower((string)$d['DESCRIZION']); $t = (string)($d['TIPOCONTO'] ?? '');
    if ($t === 'C') return ['asset_receivable', 'conto clienti di Project (partitario per cliente)', 0];
    if ($t === 'F') return ['liability_payable', 'conto fornitori di Project (partitario per fornitore)', 0];
    if ($c[0] . $c[1] === '05') return [null, 'conto di riepilogo o di apertura/chiusura: in Odoo non serve, apre e chiude gli esercizi da solo', 0];
    if ($c[0] . $c[1] === '03') return ['off_balance', 'conto d\'ordine', 0];
    if ($m === '011530') return preg_match('/banca|unicredit|credem|mps|bper|cassa|c\/c|conto ordinario/', $ds) ? ['asset_cash', 'disponibilità liquide: in Odoo avrà il suo giornale di banca o cassa', 0] : ['asset_current', 'tra le disponibilità liquide ma non è un conto di banca o cassa', 1];
    if ($s === '0105') return ['asset_current', 'crediti verso soci', 0];
    if ($m === '011010') return ['asset_fixed', 'immobilizzazioni materiali', 0];
    if ($m === '011005' || $m === '011015') return ['asset_non_current', 'immobilizzazioni immateriali o finanziarie', 0];
    if ($s === '0115') return ['asset_current', 'attivo circolante', 0];
    if ($s === '0120') return ['asset_prepayments', 'ratei e risconti attivi', 0];
    if ($m === '020540') return ['equity_retained', 'utili portati a nuovo', 0];
    if ($m === '020545') return ['equity', 'utile (perdita) d\'esercizio: in Odoo il risultato dell\'anno è calcolato; il conto serve per la destinazione dell\'utile', 1];
    if ($s === '0205') return ['equity', 'patrimonio netto', 0];
    if ($s === '0210' || $s === '0215') return ['liability_non_current', 'fondi rischi e TFR', 0];
    if ($s === '0220') return ['asset_fixed', 'fondo ammortamento: in Odoo sta tra le immobilizzazioni, in diminuzione (in Project è tra le passività)', 1];
    if ($m === '022515') return preg_match('/mutuo|finanziament/', $ds) ? ['liability_non_current', 'mutuo o finanziamento bancario', 1] : ['liability_current', 'debiti verso banche (conti anticipi)', 0];
    if ($s === '0225' || $s === '0230') return ['liability_current', $s === '0230' ? 'ratei e risconti passivi' : 'debiti', 0];
    if ($m === '040560') return ['expense_depreciation', 'ammortamenti e svalutazioni', 0];
    if (in_array($m, ['040580', '040585', '040590', '040595'], true)) return ['expense_other', 'oneri finanziari, rettifiche, straordinari o imposte', 0];
    if ($s === '0405') return ['expense', 'costi', 0];
    if ($m === '041005') return ['income', 'ricavi delle vendite e prestazioni', 0];
    if (in_array($m, ['041025', '041030', '041035', '041040'], true)) return ['income_other', 'altri ricavi, proventi finanziari o straordinari', 0];
    if ($s === '0410') return ['income', 'variazioni delle rimanenze e lavori interni', 1];
    return [null, 'mastro non riconosciuto dalle regole', 1];
}
/** v344: tipi di conto che il database di destinazione accetta (variano con la versione di Odoo: «Altri costi e oneri» c'è solo dalla 19). */
function om_tipi_target(): array
{
    static $T = null; if ($T !== null) return $T;
    try { om_odoo(); $F = odoo_exec('account.account', 'fields_get', [['account_type']], ['attributes' => ['selection']]);
        $T = []; foreach ((array)($F['account_type']['selection'] ?? []) as $x) $T[(string)$x[0]] = OM_TIPI_CONTO[(string)$x[0]] ?? (string)$x[1]; } catch (Throwable $e) { $T = []; }
    return $T;
}
/** v344: se il tipo proposto non c'è nella versione di Odoo di destinazione, il tipo più vicino che c'è. */
const OM_TIPI_RIPIEGO = ['expense_other' => 'expense', 'income_other' => 'income', 'expense_direct_cost' => 'expense', 'asset_prepayments' => 'asset_current', 'liability_credit_card' => 'liability_current'];
function om_conti(int $az): array
{
    $D = om_decisioni($az, 'conto'); $G = []; $O = []; $TT = om_tipi_target();
    foreach (om_righe('conti') as $d) if (om_livello((string)$d['CODICE']) < 5) $G[(string)$d['CODICE']] = (string)$d['DESCRIZION'];
    foreach (om_righe('conti') as $d) {
        $c = (string)$d['CODICE']; if (om_livello($c) < 5) continue;
        [$tipo, $perche, $dubbio] = om_tipo_conto($d);
        if ($tipo && $TT && !isset($TT[$tipo]) && isset(OM_TIPI_RIPIEGO[$tipo], $TT[OM_TIPI_RIPIEGO[$tipo]])) { $perche .= ' · in questa versione di Odoo il tipo «' . OM_TIPI_CONTO[$tipo] . '» non c\'è: ' . OM_TIPI_CONTO[OM_TIPI_RIPIEGO[$tipo]]; $tipo = OM_TIPI_RIPIEGO[$tipo]; }
        $p = ['azione' => $tipo ? 'crea' : 'ignora', 'codice' => $c, 'nome' => trim((string)$d['DESCRIZION']), 'tipo' => $tipo, 'riconciliabile' => in_array($tipo, ['asset_receivable', 'liability_payable'], true) ? 1 : 0];
        $O[] = ['codice' => $c, 'descrizione' => trim((string)$d['DESCRIZION']), 'mastro' => $G[substr($c, 0, 6) . '00000'] ?? '', 'sottomastro' => $G[substr($c, 0, 8) . '000'] ?? '',
            'tipoProject' => (string)($d['TIPOCONTO'] ?? ''), 'nascosto' => !empty($d['NASCOSTO']) ? 1 : 0, 'proposta' => $p, 'perche' => $perche, 'dubbio' => $dubbio] + om_stato($D[$c] ?? null, $p, $dubbio);
    }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}

/* ---------- codici IVA ---------- */
/** Imposte del database Odoo della migrazione (anche quelle non attive). */
function om_imposte(): array
{
    om_odoo(); static $T = null; if ($T !== null) return $T;
    $T = odoo_exec('account.tax', 'search_read', [[]], ['fields' => ['name', 'amount', 'amount_type', 'type_tax_use', 'active', 'l10n_it_exempt_reason'], 'context' => ['active_test' => false]]);
    return $T;
}
function om_trova(array $T, string $uso, float $al, string $nome): ?array
{
    foreach ($T as $t) if ($t['type_tax_use'] === $uso && abs((float)$t['amount'] - $al) < 0.001 && $t['name'] === $nome) return ['id' => (int)$t['id'], 'nome' => $t['name'], 'attiva' => (int)$t['active']];
    return null;
}
function om_trova_natura(array $T, string $uso, string $nat): ?array
{
    foreach ($T as $t) if ($t['type_tax_use'] === $uso && (float)$t['amount'] == 0.0 && $t['l10n_it_exempt_reason'] === $nat && !str_contains($t['name'], 'EU') && !str_contains($t['name'], 'EX') && !str_contains($t['name'], 'OSS')) return ['id' => (int)$t['id'], 'nome' => $t['name'], 'attiva' => (int)$t['active']];
    return null;
}
/** v341: imposta del database della migrazione per nome e uso (vendite/acquisti): deve essere una sola. */
function om_imposta_nome(array $T, string $nome, string $uso): array
{
    $f = array_values(array_filter($T, fn($t) => $t['name'] === $nome && $t['type_tax_use'] === $uso));
    if (count($f) !== 1) throw new RuntimeException(count($f) ? "più imposte «{$nome}» ({$uso}) in Odoo" : "imposta «{$nome}» ({$uso}) non trovata in questo database Odoo");
    return ['id' => (int)$f[0]['id'], 'active' => !empty($f[0]['active'])];
}
/** Proposta per un codice IVA di Project: imposta di vendita e d'acquisto di Odoo da usare o da creare. */
function om_iva_proposta(array $d, array $T): array
{
    $al = round((float)($d['ALIQUOTA'] ?? 0), 2); $ds = (string)($d['DESCRIZION'] ?? ''); $dl = mb_strtolower($ds); $nat = (string)($d['PA_NATURA'] ?? ''); $n = (int)$al;
    $crea = fn(string $uso, string $come) => ['azione' => 'crea', 'uso' => $uso, 'aliquota' => $al, 'natura' => $nat, 'nome' => trim($d['CODICE'] . ' ' . $ds), 'come' => $come];
    $usa = fn(?array $x, string $uso, string $come) => $x ? ['azione' => 'usa', 'nome' => $x['nome'], 'uso' => $uso, 'come' => $come] : $crea($uso, $come);   // v341: per nome e uso, mai il numero interno
    $ind = preg_match('/indet\.?\s*(\d+)%/', $dl, $m) ? (int)$m[1] : 0;
    if (!empty($d['SPLIT_PAY']) || str_contains($dl, 'split payment')) return [$usa(om_trova($T, 'sale', 0, "$n% SP"), 'sale', 'scissione dei pagamenti (split payment)'), null, 0, 'split payment: solo vendite'];
    if (preg_match('/lato vend|vend\.\s*art|_ven$/', $dl) || (str_starts_with((string)$d['CODICE'], '¥') && str_starts_with($nat, 'N6')) || preg_match('/^0[6]\d$/', (string)$d['CODICE'])) {
        $nn = $nat ?: (preg_match('/^0?6(\d)$/', ltrim((string)$d['CODICE'], '¥0'), $mm) ? 'N6.' . $mm[1] : '');
        $x = null; foreach ($T as $t) if ($t['type_tax_use'] === 'sale' && $t['l10n_it_exempt_reason'] === $nn && str_contains($t['name'], 'RC')) { $x = ['id' => (int)$t['id'], 'nome' => $t['name'], 'attiva' => (int)$t['active']]; break; }
        return [$x ? $usa($x, 'sale', "inversione contabile lato vendita ($nn)") : $crea('sale', "inversione contabile lato vendita ($nn)"), null, $x ? 0 : 1, "inversione contabile, vendite ($nn)"]; }
    if (preg_match('/invers\.?\s*cont\.?\s*acq|reverse charge/', $dl)) {
        $nn = preg_match('/art\.?\s*74/', $dl) ? 'N6.1' : (preg_match('/subap/', $dl) ? 'N6.3' : (preg_match('/lett\.?\s*c|elett/', $dl) ? 'N6.5' : (preg_match('/manut/', $dl) ? 'N6.7' : '')));
        if (preg_match('/cee/', $dl)) return [null, $usa(om_trova($T, 'purchase', $al, "$n% G RC"), 'purchase', 'acquisto intracomunitario con inversione contabile'), 1, 'acquisti CEE: verificare se beni (G) o servizi (S)'];
        $x = $nn ? om_trova($T, 'purchase', $al, "$n% RC $nn") : null;
        return [null, $x ? $usa($x, 'purchase', "inversione contabile acquisti ($nn)") : $crea('purchase', 'inversione contabile acquisti' . ($nn ? " ($nn)" : '')), $x ? 0 : 1, 'inversione contabile, acquisti']; }
    if ($al > 0 && ($ind || preg_match('/deroga|beni strument|leasing|monofase|extra ue|12,6/', $dl) || !in_array($n, [4, 5, 10, 22], true) || $al != $n))
        return [null, $crea('purchase', $ind ? "IVA $n% indetraibile al $ind%" : 'come ' . $n . '% acquisti, con la particolarità «' . $ds . '»'), 1, 'imposta particolare: va creata in Odoo; la commercialista indica come trattarla'];
    if ($al > 0) return [$usa(om_trova($T, 'sale', $al, "$n%"), 'sale', "IVA $n% vendite"), $usa(om_trova($T, 'purchase', $al, "$n% G"), 'purchase', "IVA $n% acquisti (beni)"), 0, 'aliquota ordinaria; per gli acquisti di servizi Odoo ha anche la versione «S»'];
    if ($nat !== '') { $vs = om_trova_natura($T, 'sale', $nat); $ac = om_trova_natura($T, 'purchase', $nat);
        return [$usa($vs, 'sale', "operazione $nat"), $usa($ac, 'purchase', "operazione $nat"), $vs && $ac ? 0 : 1, "natura $nat della fattura elettronica" . ($vs && $ac ? '' : ': in Odoo manca, va creata con la natura e il riferimento di legge')]; }
    return [null, null, 1, 'aliquota 0 senza natura della fattura elettronica: da decidere'];
}
function om_iva(int $az): array
{
    $D = om_decisioni($az, 'iva'); $T = om_imposte(); $O = [];
    foreach (om_righe('aliquote') as $d) {
        [$v, $a, $dubbio, $perche] = om_iva_proposta($d, $T); $p = ['vendita' => $v, 'acquisto' => $a];
        $O[] = ['codice' => (string)$d['CODICE'], 'descrizione' => trim((string)$d['DESCRIZION']), 'aliquota' => (float)($d['ALIQUOTA'] ?? 0), 'natura' => (string)($d['PA_NATURA'] ?? ''),
            'nascosto' => !empty($d['NASCOSTO']) ? 1 : 0, 'proposta' => $p, 'perche' => $perche, 'dubbio' => $dubbio] + om_stato($D[(string)$d['CODICE']] ?? null, $p, $dubbio);
    }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}

/* ---------- registri IVA e giornali ---------- */
/** v343: giornali del database della migrazione (codice, nome, tipo); vuoto se non raggiungibile. */
function om_giornali(): array
{
    static $G = null; if ($G !== null) return $G;
    try { om_odoo(); $G = array_map(fn($x) => ['codice' => (string)$x['code'], 'nome' => (string)$x['name'], 'tipo' => (string)$x['type']],
        odoo_exec('account.journal', 'search_read', [[]], ['fields' => ['code', 'name', 'type'], 'order' => 'id'])); } catch (Throwable $e) { $G = []; }
    return $G;
}
/** v343: giornali di servizio della migrazione (non sono registri di Project): scritture di prima nota e apertura dei conti. */
const OM_GIORNALI_SERVIZIO = ['_PN' => 'Giornale delle scritture di prima nota (operazioni varie)', '_APE' => 'Giornale dell\'apertura dei conti al 1/1/2026'];
/** v343: proposte sui giornali che ci sono nel database di destinazione (nessun codice fisso di una particolare installazione di Odoo). */
function om_registri(int $az): array
{
    $D = om_decisioni($az, 'registro'); $O = []; $G = om_giornali();
    $per = fn(string $tipo, array $cod = []) => array_values(array_filter($G, fn($g) => $g['tipo'] === $tipo && (!$cod || in_array($g['codice'], $cod, true))));
    $usa = function (array $L, string $perche, array $crea) { return $L ? [['azione' => 'usa', 'giornale' => $L[0]['codice'], 'nome' => $L[0]['nome']], count($L) > 1 ? 1 : 0, $perche . (count($L) > 1 ? ' (ce n\'è più di uno: scegli)' : '')]
        : [['azione' => 'crea'] + $crea, 1, $perche . ': nel database non c\'è, va creato']; };
    $R = ['RV' => $usa($per('sale'), 'registro vendite → giornale delle vendite', ['tipo' => 'sale', 'giornale' => 'VEN', 'nome' => 'Vendite']),
        'RA' => $usa($per('purchase'), 'registro acquisti → giornale degli acquisti', ['tipo' => 'purchase', 'giornale' => 'ACQ', 'nome' => 'Acquisti']),
        'RL' => $usa($per('general', ['TAX', 'LIQ', 'LIQIVA']), 'liquidazione IVA → giornale delle liquidazioni', ['tipo' => 'general', 'giornale' => 'LIQ', 'nome' => 'Liquidazioni IVA']),
        'RE' => [['azione' => 'crea', 'tipo' => 'purchase', 'giornale' => 'ACEE', 'nome' => 'Acquisti CEE'], 1, 'in Odoo gli acquisti CEE si distinguono dalle imposte: un registro sezionale serve solo se la commercialista lo vuole'],
        'RS' => [['azione' => 'crea', 'tipo' => 'purchase', 'giornale' => 'AEST', 'nome' => 'Acquisti servizi estero'], 1, 'come sopra, per i servizi dall\'estero'],
        'RC' => [['azione' => 'crea', 'tipo' => 'sale', 'giornale' => 'ACEEV', 'nome' => 'Integrazione IVA acquisti CEE'], 1, 'lato vendite degli acquisti CEE (integrazione): Odoo lo fa con le imposte in inversione contabile; il sezionale serve solo se richiesto'],
        'RM' => [['azione' => 'crea', 'tipo' => 'sale', 'giornale' => 'RCV', 'nome' => 'Integrazione IVA inversione contabile'], 1, 'lato vendite dell\'inversione contabile interna: come sopra'],
        'RT' => [['azione' => 'crea', 'tipo' => 'sale', 'giornale' => 'ESTV', 'nome' => 'Integrazione IVA servizi estero'], 1, 'lato vendite dei servizi dall\'estero: come sopra'],
        '01' => [['azione' => 'crea', 'tipo' => 'sale', 'giornale' => 'RIC', 'nome' => 'Ricevute'], 1, 'registro delle ricevute: da capire se si usa ancora'],
        '_PN' => $usa(array_merge($per('general', ['MISC', 'VARIE']), array_values(array_filter($per('general'), fn($g) => !in_array($g['codice'], ['MISC', 'VARIE', 'CABA', 'CAMBI', 'EXCH', 'TAX', 'LIQ', 'LIQIVA', 'APE'], true)))),
            'scritture di prima nota → giornale delle operazioni varie', ['tipo' => 'general', 'giornale' => 'MISC', 'nome' => 'Operazioni varie']),
        '_APE' => $usa($per('general', ['APE']), 'apertura dei conti → giornale proprio, così le quadrature separano apertura e movimenti', ['tipo' => 'general', 'giornale' => 'APE', 'nome' => 'Apertura dei conti'])];
    $righe = array_map(fn($d) => ['codice' => (string)$d['CODICE'], 'descrizione' => trim((string)$d['DESCRIZION'])], om_righe('registri'));
    foreach (OM_GIORNALI_SERVIZIO as $c => $n) $righe[] = ['codice' => $c, 'descrizione' => $n];
    foreach ($righe as $x) { $c = $x['codice']; [$p, $dubbio, $perche] = $R[$c] ?? [['azione' => 'ignora'], 1, 'registro non previsto dalle regole'];
        $O[] = ['codice' => $c, 'descrizione' => $x['descrizione'], 'servizio' => isset(OM_GIORNALI_SERVIZIO[$c]) ? 1 : 0, 'proposta' => $p, 'perche' => $perche, 'dubbio' => $dubbio] + om_stato($D[$c] ?? null, $p, $dubbio); }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}
/** v343: id del giornale di servizio creato o abbinato dalla fase «giornali». */
function om_giornale_servizio(string $db, string $c): int
{
    $id = (int)(om_rif($db, 'giornale')[$c] ?? 0);
    if (!$id) throw new RuntimeException('Manca il ' . mb_strtolower(OM_GIORNALI_SERVIZIO[$c]) . ': conferma la riga nella scheda Registri IVA e premi «Crea in Odoo di prova» lì.');
    return $id;
}
/** v343: somme dare/avere per conto, uguali con Odoo 17-18 (read_group a dizionari) e con Odoo 19 e successivi (read_group a elenchi). */
function om_somme_conti(array $dom): array
{
    static $serie = null; if ($serie === null) { $v = odoo_rpc('common', 'version', [], 20); $serie = (int)($v['server_version_info'][0] ?? 0); }
    $O = [];
    if ($serie >= 19) { foreach (odoo_exec('account.move.line', 'read_group', [$dom, ['account_id'], ['debit:sum', 'credit:sum']]) as $g) $O[] = [is_array($g[0]) ? (int)$g[0][0] : (int)$g[0], (float)$g[1], (float)$g[2]]; }
    else foreach (odoo_exec('account.move.line', 'read_group', [$dom, ['account_id', 'debit:sum', 'credit:sum'], ['account_id']], ['lazy' => false]) as $g) $O[] = [(int)($g['account_id'][0] ?? 0), (float)($g['debit'] ?? 0), (float)($g['credit'] ?? 0)];
    return $O;
}

/* ---------- pagamenti ---------- */
const OM_MODO = ['B' => 'bonifico', 'R' => 'ricevuta bancaria', 'D' => 'rimessa diretta', 'V' => 'vaglia/contanti', 'G' => 'carta', 'A' => 'assegno', 'E' => 'effetto'];
/** Termine di pagamento di Odoo dai dati della condizione di Project: rate, giorni dalla data fattura o fine mese, giorno fisso. Confronto con i giorni scritti nella descrizione. */
function om_pagamento_proposta(array $d): array
{
    $n = max(1, (int)($d['NUMERORA'] ?? 1)); $g1 = (int)($d['GGPRIMARA'] ?? 0); $ogni = (int)($d['OGNINGIOR'] ?? 0); $fm = ($d['PARTENZA'] ?? '') === 'F'; $fisso = (int)($d['GIORNOF1'] ?? 0);
    $acc = (float)($d['ACCONTO'] ?? 0); $righe = []; $gg = [];
    if ($acc > 0) $righe[] = ['percentuale' => $acc, 'giorni' => 0, 'fineMese' => 0, 'giorno' => 0];
    $quota = round((100 - $acc) / $n, 4);
    for ($i = 0; $i < $n; $i++) { $g = $g1 + $i * $ogni; $gg[] = $g; $righe[] = ['percentuale' => $i === $n - 1 ? round(100 - $acc - $quota * ($n - 1), 4) : $quota, 'giorni' => $g, 'fineMese' => $fm ? 1 : 0, 'giorno' => $fisso]; }
    preg_match_all('/(\d{1,3})\s*(?=\/|gg|g\.g|giorni|\s*gg)/i', (string)$d['DESCRIZION'], $m); $scritti = array_map('intval', $m[1] ?? []);
    if (!$scritti && preg_match_all('/\b(\d{2,3})\b(?!\s*%)/', (string)$d['DESCRIZION'], $m2)) $scritti = array_map('intval', $m2[1]);
    $scritti = array_values(array_filter($scritti, fn($x) => $x >= 7 && $x <= 365));
    $dubbio = $scritti && $scritti !== $gg ? 1 : 0;
    if (preg_match('/acconto\s*(\d+)%/i', (string)$d['DESCRIZION'], $ma) && (float)$ma[1] != $acc) $dubbio = 1;
    $accVuoto = !empty($d['ACCPERC']) && $acc <= 0; if ($accVuoto) $dubbio = 1;
    $nome = trim((string)$d['DESCRIZION']);
    return [['azione' => 'crea', 'nome' => $nome, 'righe' => $righe, 'modo' => OM_MODO[$d['TIPOPAG'] ?? ''] ?? (string)($d['TIPOPAG'] ?? ''), 'codiceFE' => (string)($d['PA_CODPAG'] ?? '')],
        $dubbio, $accVuoto && !$scritti ? 'in Project è segnato un acconto in percentuale ma senza la percentuale: quanto è l\'acconto?' : ($dubbio ? 'la descrizione (' . implode('/', $scritti) . ' gg' . (isset($ma[1]) ? ', acconto ' . $ma[1] . '%' : '') . ') non coincide con i dati di Project (' . implode('/', $gg) . ' gg' . ($fm ? ' fine mese' : '') . ($acc ? ", acconto $acc%" : '') . '): quali sono giusti?' . ($accVuoto ? ' (in Project l\'acconto in percentuale non ha il valore)' : '')
            : 'dai dati di Project: ' . ($acc ? "acconto $acc%, " : '') . $n . ($n === 1 ? ' rata a ' : ' rate a ') . implode('/', $gg) . ' gg' . ($fm ? ' fine mese' : ' data fattura') . ($fisso ? ", il giorno $fisso" : ''))];
}
function om_pagamenti(int $az): array
{
    $D = om_decisioni($az, 'pagamento'); $O = [];
    foreach (om_righe('pagament') as $d) { [$p, $dubbio, $perche] = om_pagamento_proposta($d);
        if (!empty($d['NASCOSTO']) || !empty($d['BLOCCO'])) { $p = ['azione' => 'ignora'] + $p; $perche = 'nascosto o bloccato in Project: non si porta'; $dubbio = 0; }
        $O[] = ['codice' => (string)$d['CODICE'], 'descrizione' => trim((string)$d['DESCRIZION']), 'proposta' => $p, 'perche' => $perche, 'dubbio' => $dubbio] + om_stato($D[(string)$d['CODICE']] ?? null, $p, $dubbio); }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}

/* ---------- clienti e fornitori ---------- */
/** Saldi di Project (archivio saldi: esercizio, mese 0 = apertura, 1-12, 13 = chiusura; dare/avere per conto e per cliente o fornitore). */
function om_saldi(): array { static $S = null; return $S ??= om_righe('saldi'); }
function om_piva_ok(string $p): bool
{
    if (!preg_match('/^\d{11}$/', $p)) return false; $s = 0;
    for ($i = 0; $i < 11; $i++) { $c = (int)$p[$i]; if ($i % 2) { $c *= 2; if ($c > 9) $c -= 9; } $s += $c; }
    return $s % 10 === 0;
}
function om_soggetti(int $az): array
{
    $D = om_decisioni($az, 'soggetto'); $U = []; $AP = [];
    foreach (om_saldi() as $x) { $cf = (string)($x['CLIFOR'] ?? ''); if ($cf === '' || !in_array((string)($x['ESERCIZIO'] ?? ''), ['2025', '2026'], true)) continue; $U[$cf] = 1;
        if ($x['ESERCIZIO'] === '2026' && (int)$x['MESE'] === 0) $AP[$cf] = ($AP[$cf] ?? 0) + (float)$x['DARER'] - (float)$x['AVERER']; }
    foreach (om_righe('scadenze') as $x) if (empty($x['PAGATO']) && !empty($x['CODCF'])) $U[(string)$x['CODCF']] = 1;
    $PAG = []; foreach (om_righe('pagament') as $p) $PAG[(string)$p['CODICE']] = (string)$p['DESCRIZION'];
    $IB = []; foreach (om_righe('banclist') as $b) if (!empty($b['CODICECF']) && !isset($IB[$b['CODICECF']])) $IB[$b['CODICECF']] = trim(($b['ISO'] ?? 'IT') . ($b['CIN_UE'] ?? '') . ($b['CIN'] ?? '') . ($b['ABICAB'] ?? '') . ($b['CONTOCORR'] ?? ''));
    $A = []; foreach (om_righe('anagrafe') as $d) if (isset($U[(string)$d['CODICE']])) $A[(string)$d['CODICE']] = $d;
    $chiave = fn($d) => ($p = preg_replace('/^IT/i', '', preg_replace('/\s+/', '', (string)($d['PARTIVA'] ?? '')))) !== '' ? 'p' . $p : (($c = strtoupper(trim((string)($d['CODFISCALE'] ?? '')))) !== '' ? 'c' . $c : 'k' . $d['CODICE']);
    $G = []; foreach ($A as $c => $d) $G[$chiave($d)][] = $c;
    $O = [];
    foreach ($A as $c => $d) {
        $iso = strtoupper((string)($d['ISOSTATO'] ?? $d['CODICEISO'] ?? 'IT')) ?: 'IT'; $it = $iso === 'IT';
        $piva = preg_replace('/^IT/i', '', preg_replace('/\s+/', '', (string)($d['PARTIVA'] ?? ''))); $cfisc = strtoupper(trim((string)($d['CODFISCALE'] ?? '')));
        $cli = $c[0] === 'C'; $sdi = strtoupper(trim((string)($d['PA_UFFICIO'] ?? ''))); $pec = trim((string)($d['EMAILPEC'] ?? ''));
        $gr = $G[$chiave($d)]; $princ = $gr[0];
        $prob = [];
        if (!$piva && !$cfisc) $prob[] = 'senza partita IVA né codice fiscale';
        if ($piva && $it && !om_piva_ok($piva)) $prob[] = "partita IVA $piva non valida (cifra di controllo)";
        if ($cfisc && $it && !preg_match('/^([A-Z0-9]{16}|\d{11})$/', $cfisc)) $prob[] = "codice fiscale $cfisc non valido";
        if ($cli && $it && $sdi === '' && $pec === '') $prob[] = 'cliente senza codice destinatario né PEC per la fattura elettronica';
        if (trim((string)($d['INDIRIZZO'] ?? '')) === '' || trim((string)($d['LOCALITA'] ?? '')) === '') $prob[] = 'indirizzo incompleto';
        if (!empty($d['PAG']) && !isset($PAG[$d['PAG']])) $prob[] = "pagamento {$d['PAG']} non trovato tra i pagamenti";
        $nome = trim(trim((string)$d['DESCRIZION']) . ' ' . trim((string)($d['SUPRAGSOC'] ?? '')));
        $p = ['azione' => $princ === $c ? 'crea' : 'unisci', 'in' => $princ, 'nome' => $nome, 'piva' => $piva ? ($it ? 'IT' : '') . $piva : '', 'cf' => $cfisc, 'personaFisica' => !empty($d['PERSFIS']) ? 1 : 0,
            'via' => trim((string)($d['INDIRIZZO'] ?? '')), 'cap' => (string)($d['CAP'] ?? ''), 'citta' => trim((string)($d['LOCALITA'] ?? '')), 'prov' => (string)($d['PROV'] ?? ''), 'nazione' => $iso,
            'email' => trim((string)($d['EMAIL'] ?? '')), 'pec' => $pec, 'sdi' => $sdi, 'telefono' => trim((string)($d['TELEFONO'] ?? '')), 'pagamento' => (string)($d['PAG'] ?? ''),
            'conto' => (string)($d['CONTRPART'] ?? ''), 'iban' => $IB[$c] ?? '', 'ruolo' => $cli ? 'cliente' : 'fornitore'];
        $perche = ($princ !== $c ? "stessa partita IVA o codice fiscale di $princ: in Odoo un solo contatto, cliente e fornitore insieme" . ($prob ? '; ' : '') : '') . ($prob ? implode('; ', $prob) : ($princ === $c ? 'dati completi' : ''));
        $O[] = ['codice' => $c, 'descrizione' => $nome, 'ruolo' => $p['ruolo'], 'piva' => $piva, 'cf' => $cfisc, 'fe' => $sdi !== '' ? "codice $sdi" : ($pec !== '' ? 'PEC' : ''), 'pagamento' => $p['pagamento'] ? $p['pagamento'] . ' ' . ($PAG[$p['pagamento']] ?? '') : '',
            'apertura' => round($AP[$c] ?? 0, 2), 'proposta' => $p, 'perche' => $perche, 'dubbio' => $prob ? 1 : 0] + om_stato($D[$c] ?? null, $p, $prob ? 1 : 0);
    }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}
/* ---------- quadrature: situazione di partenza di Project ---------- */
/** Saldi di apertura 2026 e movimenti 2026 per conto (dall'archivio saldi di Project): il riferimento che Odoo dovrà ritrovare. */
function om_quadrature(): array
{
    $N = []; foreach (om_righe('conti') as $d) $N[(string)$d['CODICE']] = trim((string)$d['DESCRIZION']);
    $C = []; $M = array_fill(0, 13, ['dare' => 0.0, 'avere' => 0.0]); $P = [];
    foreach (om_saldi() as $x) { if (($x['ESERCIZIO'] ?? '') !== '2026') continue; $k = (string)$x['CODCONTO']; $m = (int)$x['MESE']; if ($m < 0 || $m > 12) continue;
        $C[$k] ??= ['apertura' => 0.0, 'dare' => 0.0, 'avere' => 0.0, 'partner' => []];
        $d = (float)$x['DARER']; $a = (float)$x['AVERER'];
        if ($m === 0) $C[$k]['apertura'] += $d - $a; else { $C[$k]['dare'] += $d; $C[$k]['avere'] += $a; }
        $M[$m]['dare'] += $d; $M[$m]['avere'] += $a;
        if (!empty($x['CLIFOR'])) $C[$k]['partner'][$x['CLIFOR']] = 1; }
    ksort($C); $O = []; $tot = ['apertura' => 0.0, 'dare' => 0.0, 'avere' => 0.0];
    foreach ($C as $k => $v) { $O[] = ['conto' => $k, 'descrizione' => $N[$k] ?? '', 'apertura' => round($v['apertura'], 2), 'dare' => round($v['dare'], 2), 'avere' => round($v['avere'], 2),
        'saldo' => round($v['apertura'] + $v['dare'] - $v['avere'], 2), 'partner' => count($v['partner'])];
        $tot['apertura'] += $v['apertura']; $tot['dare'] += $v['dare']; $tot['avere'] += $v['avere']; }
    $od = null;   // v260: stessi totali letti da Odoo di prova (giornale APE = apertura), per conto
    try { $db = impostazione('odoo_mig_db', ''); $RC = $db !== '' && tabella_esiste('odoo_mig_rif') ? array_flip(om_rif($db, 'conto')) : [];
        if ($RC && om_rif($db, 'mov')) { om_odoo(); $od = [];
            $jA = om_giornale_servizio($db, '_APE');   // v343: il giornale di apertura scelto nei registri, non un codice fisso
            foreach (['=' => true, '!=' => false] as $op => $ape)
                foreach (om_somme_conti([['parent_state', '=', 'posted'], ['date', '>=', '2026-01-01'], ['date', '<=', '2026-12-31'], ['journal_id', $op, $jA]]) as $g) {
                    $aid = $g[0]; $k = $RC[$aid] ?? ('odoo ' . $aid);
                    $od[$k] ??= ['apertura' => 0.0, 'dare' => 0.0, 'avere' => 0.0];
                    if ($ape) $od[$k]['apertura'] += (float)$g[1] - (float)$g[2]; else { $od[$k]['dare'] += (float)$g[1]; $od[$k]['avere'] += (float)$g[2]; } } } }
    catch (Throwable $e) { $od = ['_errore' => $e->getMessage()]; }
    if (is_array($od) && !isset($od['_errore'])) { $vis = array_column($O, null, 'conto');
        foreach ($O as &$c) { $x = $od[$c['conto']] ?? ['apertura' => 0.0, 'dare' => 0.0, 'avere' => 0.0]; $c['odoo'] = ['apertura' => round($x['apertura'], 2), 'dare' => round($x['dare'], 2), 'avere' => round($x['avere'], 2), 'saldo' => round($x['apertura'] + $x['dare'] - $x['avere'], 2)]; $c['diff'] = round($c['odoo']['saldo'] - $c['saldo'], 2); } unset($c);
        foreach ($od as $k => $x) if (!isset($vis[$k]) && (abs($x['apertura']) > 0.005 || abs($x['dare']) > 0.005 || abs($x['avere']) > 0.005)) $O[] = ['conto' => $k, 'descrizione' => 'solo in Odoo', 'apertura' => 0, 'dare' => 0, 'avere' => 0, 'saldo' => 0, 'partner' => 0,
            'odoo' => ['apertura' => round($x['apertura'], 2), 'dare' => round($x['dare'], 2), 'avere' => round($x['avere'], 2), 'saldo' => round($x['apertura'] + $x['dare'] - $x['avere'], 2)], 'diff' => round($x['apertura'] + $x['dare'] - $x['avere'], 2)]; }
    $prj = []; foreach (['teste', 'righe', 'scadenze'] as $t) { $st = db()->prepare("SELECT righe, sincronizzato FROM prj_sync_tab WHERE tabella = ?"); $st->execute([$t]); $prj[$t] = $st->fetch() ?: null; }
    return ['odoo' => is_array($od) ? (isset($od['_errore']) ? ['errore' => $od['_errore']] : ['ok' => 1, 'diversi' => count(array_filter($O, fn($c) => abs($c['diff'] ?? 0) > 0.005))]) : null, 'conti' => $O, 'totali' => array_map(fn($x) => round($x, 2), $tot), 'mesi' => array_map(fn($x) => ['dare' => round($x['dare'], 2), 'avere' => round($x['avere'], 2)], $M), 'archivi' => $prj];
}

/* ---------- fase 3: creazione nel database Odoo della migrazione (solo di prova) ---------- */
/** v260 (schema 168): id di Odoo delle cose create, per database (prova o reale hanno id diversi). */
function om_168(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS odoo_mig_rif (db VARCHAR(100) NOT NULL, tipo VARCHAR(16) NOT NULL, codice VARCHAR(40) NOT NULL, odoo_id INT NOT NULL, aggiornato DATETIME NOT NULL,
        PRIMARY KEY (db, tipo, codice)) $T");
}
/** v341 (schema 207): le decisioni non tengono più numeri interni di Odoo. Conti abbinati: resta il codice del conto di Odoo (se manca, la riga torna da decidere);
 *  imposte da usare: restano nome e uso. Nulla si cancella: il numero tolto resta scritto nella nota della riga. */
function om_207(PDO $pdo): void
{
    if (!tabella_esiste('odoo_mig_mappa')) return;
    $up = $pdo->prepare('UPDATE odoo_mig_mappa SET decisione = ?, stato = ?, nota = ? WHERE azienda_id = ? AND tipo = ? AND codice = ?');
    foreach ($pdo->query("SELECT * FROM odoo_mig_mappa WHERE tipo IN ('conto', 'iva') AND decisione IS NOT NULL")->fetchAll() as $r) {
        $d = json_decode((string)$r['decisione'], true); if (!is_array($d)) continue; $vec = []; $stato = $r['stato'];
        if ($r['tipo'] === 'conto' && array_key_exists('odooId', $d)) { $vec[] = 'id ' . (int)$d['odooId'];
            if (($d['azione'] ?? '') === 'usa' && trim((string)($d['odooCodice'] ?? '')) === '') $stato = 'da_decidere';
            unset($d['odooId']); }
        if ($r['tipo'] === 'iva') foreach (['vendita', 'acquisto'] as $l) if (is_array($d[$l] ?? null)) {
            if (array_key_exists('id', $d[$l])) $vec[] = "$l id " . (int)$d[$l]['id'];
            unset($d[$l]['id'], $d[$l]['attivare']); }
        if (!$vec) continue;
        $nota = trim($r['nota'] . ' [v341: tolto il numero interno di Odoo del vecchio database: ' . implode(', ', $vec) . ($stato !== $r['stato'] ? '; abbinamento da rifare' : '') . ']');
        $up->execute([json_encode($d, JSON_UNESCAPED_UNICODE), $stato, mb_substr($nota, 0, 500), $r['azienda_id'], $r['tipo'], $r['codice']]);
    }
}
function om_rif(string $db, string $tipo): array
{
    $st = db()->prepare('SELECT codice, odoo_id FROM odoo_mig_rif WHERE db = ? AND tipo = ?'); $st->execute([$db, $tipo]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
}
function om_rif_salva(string $db, string $tipo, string $codice, int $id): void
{
    db()->prepare('INSERT INTO odoo_mig_rif (db, tipo, codice, odoo_id, aggiornato) VALUES (?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE odoo_id = VALUES(odoo_id), aggiornato = VALUES(aggiornato)')->execute([$db, $tipo, $codice, $id]);
}
/** v346: campo del numero di conto (IBAN) del conto bancario del contatto: acc_number fino a Odoo 18, account_number dopo. */
function om_campo_iban(): string
{
    static $c = null; if ($c !== null) return $c;
    $F = odoo_exec('res.partner.bank', 'fields_get', [['acc_number', 'account_number']], ['attributes' => ['type']]);
    return $c = isset($F['account_number']) ? 'account_number' : 'acc_number';
}
/** v345: il record di Odoo è nato dalla migrazione (non c'era prima)? Per i giornali creati prima della v345 vale il codice proposto «crea» e la data di creazione dopo il database. */
function om_rif_creati(string $db, string $tipo, string $codice): bool
{
    $st = db()->prepare('SELECT 1 FROM odoo_mig_rif WHERE db = ? AND tipo = ? AND codice = ?'); $st->execute([$db, $tipo . '_creato', $codice]); return (bool)$st->fetchColumn();
}
/** Si scrive solo nel database della migrazione, mai in quello del collegamento normale. */
function om_db_scrittura(): string
{
    $A = om_odoo();
    if ($A['db'] === '' || $A['db'] === impostazione('odoo_db', '') || in_array(strtolower(rtrim($A['url'], '/')), om_vietati(), true)) throw new RuntimeException('Scrittura rifiutata: il database della migrazione coincide con quello del collegamento normale o con quello dimostrativo.');
    $K = json_decode(impostazione('odoo_mig_controllo', ''), true);   // v341: serve il controllo riuscito per questa destinazione
    if (!is_array($K) || ($K['destinazione'] ?? '') !== om_destinazione() || empty($K['ok'])) throw new RuntimeException('Scrittura bloccata: prima premi «Controlla il database» e verifica che sia tutto a posto.');
    return $A['db'];
}
/** v341: controllo del database della migrazione, solo in lettura. Ogni voce: ok, avviso (si può procedere) o blocco (non si scrive finché non si risolve). */
const OM_CAMPI = ['res.partner' => ['name', 'ref', 'is_company', 'street', 'zip', 'city', 'state_id', 'country_id', 'email', 'phone', 'vat', 'customer_rank', 'supplier_rank', 'bank_ids',
        'property_payment_term_id', 'property_supplier_payment_term_id', 'property_account_receivable_id', 'property_account_payable_id', 'l10n_it_codice_fiscale', 'l10n_it_pec_email', 'l10n_it_pa_index'],
    'account.account' => ['code', 'name', 'account_type', 'reconcile'], 'account.tax' => ['name', 'amount', 'type_tax_use', 'active', 'description', 'l10n_it_exempt_reason', 'invoice_repartition_line_ids', 'refund_repartition_line_ids'],
    'account.tax.repartition.line' => ['repartition_type', 'factor_percent', 'use_in_tax_closing', 'account_id', 'document_type'], 'account.journal' => ['name', 'code', 'type'],
    'account.payment.term.line' => ['value', 'value_amount', 'nb_days', 'delay_type', 'days_next_month'],
    'account.move' => ['move_type', 'journal_id', 'date', 'ref', 'partner_id', 'invoice_date', 'invoice_origin', 'invoice_payment_term_id', 'payment_reference', 'invoice_line_ids', 'line_ids', 'state'],
    'account.move.line' => ['account_id', 'partner_id', 'name', 'debit', 'credit', 'balance', 'date_maturity', 'tax_ids', 'price_unit', 'quantity', 'reconciled', 'move_id', 'parent_state'],
    'res.company' => ['tax_calculation_rounding_method'], 'res.partner.bank' => ['partner_id']];   // v346: il campo dell'IBAN si sceglie con om_campo_iban
const OM_MODULI = ['account', 'l10n_it', 'l10n_it_edi', 'l10n_it_edi_sdicoop', 'l10n_it_fatturapa', 'l10n_it_fatturapa_out', 'l10n_it_fatturapa_in', 'l10n_it_sdi_channel', 'l10n_it_fiscalcode',
    'l10n_it_pec', 'account_reconcile_oca', 'l10n_it_riba_oca', 'l10n_it_vat_registries', 'account_edi_proxy_client', 'fetchmail', 'mail'];
function om_controlla(string $chi): array
{
    $P = []; $voce = function (string $nome, string $esito, string $testo) use (&$P) { $P[] = ['voce' => $nome, 'esito' => $esito, 'testo' => mb_substr($testo, 0, 600)]; };
    $fine = function () use (&$P, $chi) { $ok = !array_filter($P, fn($p) => $p['esito'] === 'blocco');
        $K = ['destinazione' => om_destinazione(), 'ok' => $ok ? 1 : 0, 'quando' => gmdate('Y-m-d H:i:s'), 'chi' => $chi, 'voci' => $P];
        prova_imposta('odoo_mig_controllo', json_encode($K, JSON_UNESCAPED_UNICODE)); registra('om_controlla', ($ok ? 'riuscito' : 'bloccato') . ': ' . om_destinazione()); return $K; };
    try { $A = om_odoo(); } catch (Throwable $e) { $voce('Impostazioni', 'blocco', $e->getMessage()); return $fine(); }
    if ((string)$A['chiave'] === '') { $voce('Impostazioni', 'blocco', 'Manca la chiave API.'); return $fine(); }
    if (in_array(strtolower($A['url']), om_vietati(), true) || $A['db'] === impostazione('odoo_db', '')) { $voce('Destinazione', 'blocco', 'Coincide con il collegamento normale o con il database dimostrativo.'); return $fine(); }
    $voce('Destinazione', 'ok', "{$A['url']} · database {$A['db']} · utente {$A['utente']}");
    try { $v = odoo_rpc('common', 'version', [], 20); $voce('Odoo raggiungibile', 'ok', 'versione ' . ($v['server_version'] ?? '?') . (isset($v['server_serie']) ? ' (serie ' . $v['server_serie'] . ')' : '')); }
    catch (Throwable $e) { $voce('Odoo raggiungibile', 'blocco', $e->getMessage()); return $fine(); }
    try { $uid = odoo_uid(); $voce('Accesso con utente e chiave', 'ok', 'utente n. ' . $uid); } catch (Throwable $e) { $voce('Accesso con utente e chiave', 'blocco', $e->getMessage()); return $fine(); }
    $prova = function (string $nome, callable $f) use ($voce) { try { $f(); } catch (Throwable $e) { $voce($nome, 'blocco', 'lettura non riuscita: ' . $e->getMessage()); } };
    $prova('Aziende', function () use ($voce, $uid) {
        $C = odoo_exec('res.company', 'search_read', [[]], ['fields' => ['name', 'vat', 'currency_id']]);
        $U = odoo_exec('res.users', 'read', [[$uid]], ['fields' => ['company_id', 'company_ids']])[0] ?? [];
        $t = implode('; ', array_map(fn($c) => $c['name'] . ($c['vat'] ? ' (' . $c['vat'] . ')' : '') . ' · ' . ($c['currency_id'][1] ?? ''), $C)) . ' · azienda dell\'utente: ' . ($U['company_id'][1] ?? '?');
        $voce('Aziende', count($C) === 1 ? 'ok' : 'blocco', count($C) === 1 ? $t : 'Più aziende nel database: va deciso in quale scrivere prima di procedere. ' . $t);
        foreach ($C as $c) if (($c['currency_id'][1] ?? '') !== 'EUR') $voce('Valuta', 'blocco', $c['name'] . ': valuta ' . ($c['currency_id'][1] ?? '?') . ' (serve EUR)'); });
    $prova('Moduli installati', function () use ($voce) {
        $M = odoo_exec('ir.module.module', 'search_read', [[['name', 'in', OM_MODULI]]], ['fields' => ['name', 'state', 'latest_version']]); $I = [];
        foreach ($M as $m) if ($m['state'] === 'installed') $I[] = $m['name'];
        $voce('Moduli installati', in_array('account', $I, true) && in_array('l10n_it', $I, true) ? 'ok' : 'blocco', $I ? implode(', ', $I) : 'nessuno di quelli controllati');
        $nI = odoo_exec('ir.module.module', 'search_count', [[['state', '=', 'installed']]]); $voce('Moduli in tutto', 'ok', $nI . ' moduli installati'); });
    $prova('Campi usati dalla migrazione', function () use ($voce) { $man = [];
        foreach (OM_CAMPI as $mod => $F) { try { $G = odoo_exec($mod, 'fields_get', [$F], ['attributes' => ['type']]); } catch (Throwable $e) { $man[] = "$mod (modello non trovato)"; continue; }
            foreach ($F as $f) if (!isset($G[$f])) $man[] = "$mod.$f"; }
        $voce('Campi usati dalla migrazione', $man ? 'blocco' : 'ok', $man ? 'Mancano: ' . implode(', ', $man) . '. Vanno abbinati ai campi di questo Odoo prima di scrivere.' : 'tutti presenti'); });
    $prova('Piano dei conti e imposte di base', function () use ($voce) {
        $nc = odoo_exec('account.account', 'search_count', [[]]);
        $T = odoo_exec('account.tax', 'search_read', [[['name', 'in', ['22%', '22% G', '0%', '0% G', '10%', '10% G', '4%', '4% G']]]], ['fields' => ['name', 'type_tax_use'], 'context' => ['active_test' => false]]);
        $tro = array_map(fn($t) => $t['name'] . '|' . $t['type_tax_use'], $T); $man = [];
        foreach (['22%|sale', '22% G|purchase', '0%|sale', '0% G|purchase'] as $k) if (!in_array($k, $tro, true)) $man[] = str_replace(['|sale', '|purchase'], [' (vendite)', ' (acquisti)'], $k);
        $voce('Piano dei conti e imposte di base', $nc > 0 && !$man ? 'ok' : 'blocco', "$nc conti" . ($man ? '; imposte di partenza mancanti: ' . implode(', ', $man) . ' (le regole le usano per creare le imposte particolari)' : '; imposte di partenza presenti')); });
    $prova('Registrazioni già presenti', function () use ($voce) {
        $n = odoo_exec('account.move', 'search_count', [[]]); $p = odoo_exec('res.partner', 'search_count', [[]]);
        $voce('Registrazioni già presenti', $n ? 'avviso' : 'ok', "$n registrazioni e $p contatti già nel database" . ($n ? ': non è vuoto, le quadrature confronteranno anche queste' : '')); });
    $prova('Posta in uscita', function () use ($voce) {
        $m = odoo_exec('ir.mail_server', 'search_read', [[]], ['fields' => ['name', 'smtp_host', 'active']]);
        $voce('Posta in uscita', $m ? 'avviso' : 'ok', $m ? 'server di posta configurati: ' . implode(', ', array_map(fn($x) => $x['name'] . ' (' . $x['smtp_host'] . ')', $m)) . '. Il gestionale scrive con notifiche ed email spente.' : 'nessun server di posta configurato'); });
    $prova('Fattura elettronica e SDI', function () use ($voce) { $t = [];
        foreach (['account_edi_proxy_client.user' => ['proxy_type', 'edi_mode'], 'sdi.channel' => ['name', 'channel_type']] as $mod => $F) {
            try { $R = odoo_exec($mod, 'search_read', [[]], ['fields' => $F]); } catch (Throwable $e) { continue; }
            foreach ($R as $r) $t[] = $mod . ': ' . implode(' ', array_map(fn($f) => is_array($r[$f] ?? '') ? ($r[$f][1] ?? '') : (string)($r[$f] ?? ''), $F)); }
        $prod = array_filter($t, fn($x) => str_contains($x, ' prod'));
        $voce('Fattura elettronica e SDI', $prod ? 'blocco' : ($t ? 'avviso' : 'ok'), $t ? implode('; ', $t) . ($prod ? '. Iscrizione SDI in produzione: non si scrive finché non è disattivata.' : '. La migrazione non invia nulla allo SDI.') : 'nessun canale SDI configurato. La migrazione non invia nulla allo SDI.'); });
    return $fine();
}
/** Righe confermate di una tabella di corrispondenza (le proposte non viste e quelle da decidere restano fuori). */
function om_confermate(int $az, string $tipo, array &$n): array
{
    $O = []; $pr = !empty($GLOBALS['OM_PROPOSTE']);   // v260: con il via dell'amministratore anche le proposte non toccate valgono come confermate
    foreach (om_elenco($az, $tipo) as $r) { if ($r['stato'] === 'confermata' || ($pr && $r['stato'] === 'proposta')) $O[] = $r; else $n[$r['stato'] === 'da_decidere' ? 'da_decidere' : 'non_confermate']++; }
    return $O;
}
/** IVA indetraibile al X%: la quota indetraibile senza conto (va a costo con la riga) e fuori dalla liquidazione. Rieseguibile: se c'è già non cambia nulla. */
function om_indetraibile(int $id, string $desc, string $uso): void
{
    if ($uso !== 'purchase' || !preg_match('/indet\.?\s*(\d+)%/i', $desc, $m)) return; $x = (float)$m[1];
    $t = odoo_exec('account.tax', 'read', [[$id]], ['fields' => ['invoice_repartition_line_ids', 'refund_repartition_line_ids']])[0]; $W = [];   // fatture e note di credito nella stessa scrittura (Odoo vuole lo stesso numero di righe)
    foreach (['invoice' => 'invoice_repartition_line_ids', 'refund' => 'refund_repartition_line_ids'] as $dt => $fld) {
        $L = odoo_exec('account.tax.repartition.line', 'read', [$t[$fld]], ['fields' => ['repartition_type', 'use_in_tax_closing', 'factor_percent']]);
        $tax = array_values(array_filter($L, fn($l) => $l['repartition_type'] === 'tax'));
        if (array_filter($tax, fn($l) => !$l['use_in_tax_closing'])) continue;   // già fatto
        if (!$tax) continue;
        $cmd = $x >= 100 ? [[1, $tax[0]['id'], ['factor_percent' => 100, 'account_id' => false, 'use_in_tax_closing' => false]]]
            : [[1, $tax[0]['id'], ['factor_percent' => 100 - $x]], [0, 0, ['repartition_type' => 'tax', 'document_type' => $dt, 'factor_percent' => $x, 'use_in_tax_closing' => false]]];
        $W[$fld] = $cmd;
    }
    if ($W) odoo_exec('account.tax', 'write', [[$id], $W]);
}
/** Conti IVA usati da Project nel 2026 per codice IVA e lato (V vendite, A acquisti) e, per l'inversione contabile, il conto dell'integrazione. */
function om_conti_iva(): array
{
    $T = []; foreach (om_righe('teste') as $t) if (in_array((string)($t['TIPOCAU'] ?? ''), ['1', '2', '3', '4'], true)) $T[(int)$t['ID']] = in_array((string)$t['TIPOCAU'], ['1', '2'], true) ? 'V' : 'A';
    $A = []; $X = []; $byT = [];
    foreach (om_righe('righe') as $r) { $id = (int)$r['ID_TESTA']; if (!isset($T[$id])) continue; $tr = (string)($r['TIPORIGA'] ?? '');
        if ($tr === '2' && !empty($r['CODIVA'])) { $k = $r['CODIVA'] . '|' . $T[$id]; $A[$k][$r['CODCONTO']] = ($A[$k][$r['CODCONTO']] ?? 0) + 1; $byT[$id][] = $k; }
        if ($tr === '4') $byT4[$id][] = (string)$r['CODCONTO']; }
    foreach ($byT4 ?? [] as $id => $cc) foreach (array_unique($byT[$id] ?? []) as $k) foreach ($cc as $c) $X[$k][$c] = ($X[$k][$c] ?? 0) + 1;
    $top = fn($m) => array_map(fn($v) => (string)array_search(max($v), $v, true), $m);
    return [$top($A), $top($X)];
}
/** Fattura di Odoo da una registrazione di Project, o il motivo per cui non si può (si lascia la scrittura). */
function om_fattura(array $t, array $R, array $C, array $S, array $I, array $G): array|string
{
    $tc = (string)$t['TIPOCAU']; $vend = in_array($tc, ['1', '2'], true); $nc = in_array($tc, ['2', '4'], true);
    $tipo = $vend ? ($nc ? 'out_refund' : 'out_invoice') : ($nc ? 'in_refund' : 'in_invoice');
    $p = $S[(string)($t['CODICECF'] ?? '')] ?? 0; if (!$p) return 'cliente o fornitore non in Odoo';
    $j = $G[(string)($t['CODREGIVA'] ?? '')] ?? 0; if (!$j) return 'registro IVA ' . ($t['CODREGIVA'] ?? '?') . ' senza giornale';
    $righe = array_values(array_filter($R, fn($r) => ($r['TIPORIGA'] ?? '') === '1' && round((float)$r['IMPORTOLIT'], 2) != 0.0));
    $iva = array_values(array_filter($R, fn($r) => ($r['TIPORIGA'] ?? '') === '2'));
    if (!$righe || !$iva) return 'senza righe di costo o ricavo o senza IVA';
    if (array_filter($R, fn($r) => !in_array((string)($r['TIPORIGA'] ?? ''), ['0', '1', '2', '4'], true))) return 'righe di tipo particolare (ritenute o altro)';
    $lato = $vend ? 'V' : 'A'; $codici = array_values(array_unique(array_column($iva, 'CODIVA')));
    foreach ($codici as $c) if (empty($I["$c|$lato"])) return "codice IVA $c non collegato a un'imposta di Odoo";
    // verso normale della riga: costi in dare sulle fatture d'acquisto, ricavi in avere su quelle di vendita (rovesciato per le note di credito)
    $norm = ($vend xor $nc) ? 'A' : 'D';
    $imp = fn($r) => round((float)$r['IMPORTOLIT'], 2) * (($r['DAREFLAG'] ?? '') === $norm ? 1 : -1);
    $tassa = [];   // riga → codice IVA
    if (count($codici) === 1) foreach ($righe as $i => $r) $tassa[$i] = $codici[0];
    else {   // più aliquote: ogni gruppo di righe deve fare esattamente l'imponibile di un codice (al massimo 14 righe)
        if (count($righe) > 14) return 'più aliquote IVA su troppe righe per abbinarle con certezza';
        $basi = []; foreach ($iva as $v) $basi[$v['CODIVA']] = round(($basi[$v['CODIVA']] ?? 0) + (float)$v['IMPONIBILE'], 2);
        $libere = array_keys($righe);
        foreach ($basi as $cod => $b) { $trov = null; $n = count($libere);
            for ($m = 1; $m < (1 << $n) && $trov === null; $m++) { $sum = 0.0; $sel = []; for ($k = 0; $k < $n; $k++) if ($m & (1 << $k)) { $sum += $imp($righe[$libere[$k]]); $sel[] = $libere[$k]; } if (abs(abs($sum) - abs($b)) < 0.005) $trov = $sel; }
            if ($trov === null) return 'più aliquote IVA: le righe non si abbinano con certezza agli imponibili';
            foreach ($trov as $i) $tassa[$i] = $cod; $libere = array_values(array_diff($libere, $trov)); }
        if ($libere) return 'più aliquote IVA: restano righe senza aliquota';
    }
    $L = [];
    foreach ($righe as $i => $r) { if (!isset($C[$r['CODCONTO']])) return "conto {$r['CODCONTO']} non in Odoo";
        $L[] = [0, 0, ['name' => mb_substr(trim((string)($t['DESCRIZION'] ?? '')) ?: 'riga', 0, 250), 'account_id' => $C[$r['CODCONTO']], 'quantity' => 1, 'price_unit' => $imp($r), 'tax_ids' => [[6, 0, [$I[$tassa[$i] . "|$lato"]]]]]]; }
    $atteso = [];   // dare - avere per conto, come in Project (tutte le righe, IVA e integrazione comprese)
    foreach ($R as $r) { $v = round((float)$r['IMPORTOLIT'], 2); if ($v == 0.0) continue; if (!isset($C[$r['CODCONTO']])) return "conto {$r['CODCONTO']} non in Odoo";
        $atteso[$C[$r['CODCONTO']]] = round(($atteso[$C[$r['CODCONTO']]] ?? 0) + $v * (($r['DAREFLAG'] ?? '') === 'D' ? 1 : -1), 2); }
    $rif = trim((string)($t['NUMRIF'] ?? ''));
    return ['v' => ['move_type' => $tipo, 'journal_id' => $j, 'partner_id' => $p, 'invoice_date' => substr((string)($t['DATARIF'] ?: $t['DATAREG']), 0, 10), 'date' => substr((string)$t['DATAREG'], 0, 10),
        'ref' => mb_substr(($vend ? 'Project ' . ($t['CAUSALE'] ?? '') . ' n. ' : '') . $rif, 0, 120), 'payment_reference' => mb_substr($rif, 0, 120), 'invoice_origin' => 'Project ' . (int)$t['ID'], 'invoice_line_ids' => $L, 'invoice_payment_term_id' => false], 'atteso' => $atteso];
}
/** Confronto conto per conto tra la fattura in bozza di Odoo e la registrazione di Project: '' se coincidono, altrimenti la prima differenza. */
function om_confronta_righe(int $mid, array $atteso): string
{
    $got = [];
    foreach (odoo_exec('account.move.line', 'search_read', [[['move_id', '=', $mid]]], ['fields' => ['account_id', 'debit', 'credit']]) as $l) { $a = (int)$l['account_id'][0]; $got[$a] = round(($got[$a] ?? 0) + (float)$l['debit'] - (float)$l['credit'], 2); }
    foreach ($atteso + $got as $a => $_) { $d = round(($got[$a] ?? 0) - ($atteso[$a] ?? 0), 2); if (abs($d) > 0.005) return "importi diversi sul conto (id Odoo $a): Odoo " . number_format($got[$a] ?? 0, 2, ',', '.') . ', Project ' . number_format($atteso[$a] ?? 0, 2, ',', '.'); }
    return '';
}
function om_esegui(int $az, string $fase, bool $conProposte = false): array
{
    $GLOBALS['OM_PROPOSTE'] = $conProposte; $GLOBALS['OM_MAX'] ??= 300;
    @set_time_limit(900); $db = om_db_scrittura();
    // v347: una fase alla volta: due giri sovrapposti (per esempio un giro ripreso mentre il precedente è ancora in corso) creerebbero doppioni
    if ((int)db()->query("SELECT GET_LOCK('igsa_om_esegui', 0)")->fetchColumn() !== 1) throw new RuntimeException('C\'è già una fase della migrazione in corso: attendi che finisca.');
    @ignore_user_abort(true);   // se chi l'ha lanciata si disconnette, la fase finisce e registra quello che ha creato
    $n = ['creati' => 0, 'gia' => 0, 'aggiornati' => 0, 'da_decidere' => 0, 'non_confermate' => 0, 'non_portati' => 0, 'errori' => []];
    $err = function (string $c, Throwable $e) use (&$n) { if (count($n['errori']) < 200) $n['errori'][] = $c . ': ' . mb_substr($e->getMessage(), 0, 300); };
    switch ($fase) {
    case 'conti':
        $R = om_rif($db, 'conto'); $nuovi = [];
        foreach (om_confermate($az, 'conto', $n) as $r) { $d = $r['decisione'];
            if (($d['azione'] ?? '') === 'usa') {   // v324: conto di Project abbinato a un conto di Odoo esistente (v341: per codice, cercato nel database della migrazione)
                $oc = trim((string)($d['odooCodice'] ?? '')); if ($oc === '') { $err($r['codice'], new RuntimeException('abbinamento senza codice del conto di Odoo')); continue; }
                $f = odoo_exec('account.account', 'search_read', [[['code', '=', $oc]]], ['fields' => ['id']]);
                if (count($f) !== 1) { $err($r['codice'], new RuntimeException(count($f) ? "più conti con il codice $oc in Odoo" : "conto $oc non trovato in questo database Odoo")); continue; }
                $oid = (int)$f[0]['id'];
                if (($R[$r['codice']] ?? 0) !== $oid) { om_rif_salva($db, 'conto', $r['codice'], $oid); $n['abbinati'] = ($n['abbinati'] ?? 0) + 1; } else $n['gia']++;
                continue; }
            if (($d['azione'] ?? '') !== 'crea' || empty($d['tipo'])) { $n['non_portati']++; continue; }
            if (isset($R[$r['codice']])) { $n['gia']++; continue; }
            $nuovi[$r['codice']] = ['code' => $r['codice'], 'name' => mb_substr((string)$d['nome'], 0, 120), 'account_type' => $d['tipo'], 'reconcile' => !empty($d['riconciliabile'])]; }
        $es = []; if ($nuovi) foreach (array_chunk(array_keys($nuovi), 200) as $ch) foreach (odoo_exec('account.account', 'search_read', [[['code', 'in', $ch]]], ['fields' => ['code']]) as $x) $es[$x['code']] = (int)$x['id'];
        foreach ($es as $c => $id) { om_rif_salva($db, 'conto', $c, $id); unset($nuovi[$c]); $n['gia']++; }
        foreach (array_chunk($nuovi, 100, true) as $ch) {
            try { $ids = odoo_exec('account.account', 'create', [array_values($ch)]); foreach (array_keys($ch) as $i => $c) { om_rif_salva($db, 'conto', $c, (int)$ids[$i]); $n['creati']++; } }
            catch (Throwable $e) { foreach ($ch as $c => $v) { try { om_rif_salva($db, 'conto', $c, (int)odoo_exec('account.account', 'create', [$v])); $n['creati']++; } catch (Throwable $e2) { $err($c, $e2); } } }
        }
        break;
    case 'imposte':
        db()->prepare("DELETE FROM odoo_mig_rif WHERE db = ? AND tipo = 'iva' AND odoo_id = 1")->execute([$db]);   // v260: id sbagliati del primo giro (copy restituisce un elenco); si ritrovano per nome
        $R = om_rif($db, 'iva'); $T = om_imposte(); $base = function (string $uso, float $al) use ($T) {
            foreach ($T as $t) if ($t['type_tax_use'] === $uso && abs((float)$t['amount'] - $al) < 0.001 && in_array($t['name'], $uso === 'sale' ? ["$al%", (int)$al . '%'] : [(int)$al . '% G'], true)) return (int)$t['id'];
            foreach ($T as $t) if ($t['type_tax_use'] === $uso && (float)$t['amount'] == 0.0 && in_array($t['name'], $uso === 'sale' ? ['0%'] : ['0% G'], true)) return (int)$t['id'];
            return 0; };
        foreach (om_confermate($az, 'iva', $n) as $r) foreach (['vendita' => 'sale', 'acquisto' => 'purchase'] as $lato => $uso) {
            $d = $r['decisione'][$lato] ?? null; if (!$d) continue; $k = $r['codice'] . ($lato === 'vendita' ? '|V' : '|A');
            if (isset($R[$k])) { $n['gia']++; continue; }
            try {
                if ($d['azione'] === 'usa') { $x = om_imposta_nome($T, (string)($d['nome'] ?? ''), $uso);   // v341: cercata per nome e uso nel database della migrazione
                    if (!$x['active']) { odoo_exec('account.tax', 'write', [[(int)$x['id']], ['active' => true]]); $n['aggiornati']++; } else $n['gia']++; om_rif_salva($db, 'iva', $k, (int)$x['id']); continue; }
                $al = (float)$r['aliquota']; $b = $base($uso, $al > 0 ? (float)(int)$al : 0.0); if (!$b) throw new RuntimeException('nessuna imposta di partenza da copiare');
                $nome = mb_substr($r['codice'] . ' ' . $r['descrizione'], 0, 60);
                $f = odoo_exec('account.tax', 'search_read', [[['name', '=', $nome], ['type_tax_use', '=', $uso]]], ['fields' => ['id'], 'context' => ['active_test' => false]]);
                if ($f) { om_indetraibile((int)$f[0]['id'], $r['descrizione'], $uso); om_rif_salva($db, 'iva', $k, (int)$f[0]['id']); $n['gia']++; continue; }
                $def = ['name' => $nome, 'amount' => $al, 'active' => true, 'description' => mb_substr((string)($d['come'] ?? ''), 0, 200)] + ($r['natura'] !== '' && $al == 0.0 ? ['l10n_it_exempt_reason' => $r['natura']] : []);
                $c = odoo_exec('account.tax', 'copy', [$b], ['default' => $def]); $id = (int)(is_array($c) ? ($c[0] ?? 0) : $c);   // copy restituisce un elenco di id
                if (!$id) throw new RuntimeException('Odoo non ha restituito la nuova imposta');
                om_indetraibile($id, $r['descrizione'], $uso);
                om_rif_salva($db, 'iva', $k, $id); $n['creati']++;
            } catch (Throwable $e) { $err($k, $e); }
        }
        break;
    case 'giornali':
        $R = om_rif($db, 'giornale');
        foreach (om_confermate($az, 'registro', $n) as $r) { $d = $r['decisione'];
            if (!in_array($d['azione'] ?? '', ['usa', 'crea'], true)) { $n['non_portati']++;
                // v345: registro passato a «non si porta» dopo che la migrazione ne aveva creato il giornale: si archivia (resta recuperabile), solo se vuoto e nato dalla migrazione
                $jid = (int)($R[$r['codice']] ?? 0); if (!$jid) continue;
                try { $J = odoo_exec('account.journal', 'read', [[$jid]], ['fields' => ['code', 'active', 'create_date']])[0] ?? null;
                    if (!$J) { db()->prepare("DELETE FROM odoo_mig_rif WHERE db = ? AND tipo = 'giornale' AND codice = ?")->execute([$db, $r['codice']]); continue; }
                    if (odoo_exec('account.move', 'search_count', [[['journal_id', '=', $jid]]])) { $err($r['codice'], new RuntimeException("il giornale {$J['code']} ha già registrazioni: non si archivia")); continue; }
                    $cr = om_rif_creati($db, 'giornale', $r['codice']); if (!$cr) { $err($r['codice'], new RuntimeException("il giornale {$J['code']} c'era già in Odoo: non si archivia")); continue; }
                    odoo_exec('account.journal', 'write', [[$jid], ['active' => false]]);
                    db()->prepare("DELETE FROM odoo_mig_rif WHERE db = ? AND tipo = 'giornale' AND codice = ?")->execute([$db, $r['codice']]); $n['archiviati'] = ($n['archiviati'] ?? 0) + 1;
                } catch (Throwable $e) { $err($r['codice'], $e); }
                continue; }
            if (isset($R[$r['codice']])) { $n['gia']++; continue; }
            try { $f = odoo_exec('account.journal', 'search_read', [[['code', '=', $d['giornale']]]], ['fields' => ['id']]);
                if ($f) { om_rif_salva($db, 'giornale', $r['codice'], (int)$f[0]['id']); $n['gia']++; continue; }
                if ($d['azione'] === 'usa') throw new RuntimeException("giornale {$d['giornale']} non trovato in Odoo");
                $jn = (int)odoo_exec('account.journal', 'create', [['name' => $d['nome'], 'code' => $d['giornale'], 'type' => $d['tipo']]]); om_rif_salva($db, 'giornale', $r['codice'], $jn); om_rif_salva($db, 'giornale_creato', $r['codice'], $jn); $n['creati']++;
            } catch (Throwable $e) { $err($r['codice'], $e); } }
        break;
    case 'pagamenti':
        $R = om_rif($db, 'pagamento');
        foreach (om_confermate($az, 'pagamento', $n) as $r) { $d = $r['decisione']; if (($d['azione'] ?? '') !== 'crea') { $n['non_portati']++; continue; }
            if (isset($R[$r['codice']])) { $n['gia']++; continue; }
            $L = array_map(fn($x) => [0, 0, ['value' => 'percent', 'value_amount' => (float)$x['percentuale'], 'nb_days' => (int)$x['giorni']]
                + ($x['giorno'] ? ['delay_type' => 'days_end_of_month_on_the', 'days_next_month' => (string)$x['giorno']] : ['delay_type' => $x['fineMese'] ? 'days_after_end_of_month' : 'days_after'])], $d['righe']);
            try { om_rif_salva($db, 'pagamento', $r['codice'], (int)odoo_exec('account.payment.term', 'create', [['name' => mb_substr($r['codice'] . ' ' . $d['nome'], 0, 120), 'line_ids' => $L]])); $n['creati']++; }
            catch (Throwable $e) { $err($r['codice'], $e); } }
        break;
    case 'soggetti':
        $R = om_rif($db, 'soggetto'); $C = om_rif($db, 'conto'); $P = om_rif($db, 'pagamento');
        $pr = []; foreach (odoo_exec('res.country.state', 'search_read', [[['country_id.code', '=', 'IT']]], ['fields' => ['code']]) as $x) $pr[$x['code']] = (int)$x['id'];
        $na = []; foreach (odoo_exec('res.country', 'search_read', [[]], ['fields' => ['code']]) as $x) $na[$x['code']] = (int)$x['id'];
        $L = om_confermate($az, 'soggetto', $n); $grp = [];
        foreach ($L as $r) $grp[$r['decisione']['in'] ?? $r['codice']][] = $r;
        // contatti già in Odoo con lo stesso riferimento (un giro interrotto a metà): si ricollegano invece di crearli di nuovo
        $refs = []; foreach ($grp as $princ => $G) if (!isset($R[$princ])) $refs[] = implode(', ', array_column($G, 'codice'));
        foreach (array_chunk($refs, 300) as $ch) foreach (odoo_exec('res.partner', 'search_read', [[['ref', 'in', $ch]]], ['fields' => ['ref'], 'context' => ['active_test' => false]]) as $x)
            foreach (array_map('trim', explode(',', (string)$x['ref'])) as $c) { if (!isset($R[$c])) { om_rif_salva($db, 'soggetto', $c, (int)$x['id']); $R[$c] = (int)$x['id']; } }
        $coda = []; $fatti = 0; $max = (int)($GLOBALS['OM_MAX'] ?? 300);
        $scrivi = function () use (&$coda, &$n, $db, $err) {   // a gruppi di 40 (Odoo Online limita le richieste); se il gruppo fallisce, uno per uno
            if (!$coda) return; $V = array_column($coda, 'v');
            try { $ids = odoo_exec('res.partner', 'create', [$V]); foreach ($coda as $i => $q) { foreach ($q['cod'] as $c) om_rif_salva($db, 'soggetto', $c, (int)$ids[$i]); $n['creati']++; } }
            catch (Throwable $e) { foreach ($coda as $q) { try { $id = 0;
                try { $id = (int)odoo_exec('res.partner', 'create', [$q['v']]); }
                catch (Throwable $e1) { $m = $e1->getMessage(); $v = $q['v'];   // dato rifiutato da Odoo: si crea senza quel dato e lo si segnala
                    if (preg_match('/fiscal/i', $m) && !empty($v['l10n_it_codice_fiscale'])) { unset($v['l10n_it_codice_fiscale']); $cosa = 'codice fiscale'; }
                    elseif (preg_match('/vat|iva|partita/i', $m) && !empty($v['vat'])) { unset($v['vat']); $cosa = 'partita IVA'; }
                    else throw $e1;
                    try { $id = (int)odoo_exec('res.partner', 'create', [$v]); }
                    catch (Throwable $e3) { if ($cosa === 'codice fiscale' && !empty($v['vat']) && preg_match('/vat|iva|partita/i', $e3->getMessage())) { unset($v['vat']); $id = (int)odoo_exec('res.partner', 'create', [$v]); $cosa .= ' e partita IVA'; } else throw $e3; }
                    $err($q['cod'][0] . " (creato senza $cosa, rifiutato da Odoo)", $e1); }
                foreach ($q['cod'] as $c) om_rif_salva($db, 'soggetto', $c, $id); $n['creati']++; } catch (Throwable $e2) { $err($q['cod'][0], $e2); } } }
            $coda = []; };
        foreach ($grp as $princ => $G) {
            if (isset($R[$princ])) { $n['gia'] += count($G); continue; }
            if ($fatti++ >= $max) { $n['restano'] = ($n['restano'] ?? 0) + 1; continue; }
            $p = null; foreach ($G as $r) if ($r['codice'] === $princ) $p = $r['decisione']; $p ??= $G[0]['decisione'];
            $cli = array_filter($G, fn($r) => $r['decisione']['ruolo'] === 'cliente'); $for = array_filter($G, fn($r) => $r['decisione']['ruolo'] === 'fornitore');
            $v = ['name' => $p['nome'], 'ref' => implode(', ', array_column($G, 'codice')), 'is_company' => empty($p['personaFisica']), 'street' => $p['via'], 'zip' => $p['cap'], 'city' => $p['citta'],
                'country_id' => $na[$p['nazione']] ?? ($na['IT'] ?? false), 'email' => $p['email'] ?: false, 'phone' => $p['telefono'] ?: false,
                'l10n_it_codice_fiscale' => $p['cf'] ?: false, 'l10n_it_pec_email' => $p['pec'] ?: false, 'l10n_it_pa_index' => preg_match('/^[A-Z0-9]{6,7}$/', $p['sdi']) ? $p['sdi'] : false,
                'customer_rank' => $cli ? 1 : 0, 'supplier_rank' => $for ? 1 : 0];
            if ($p['nazione'] === 'IT' && isset($pr[$p['prov']])) $v['state_id'] = $pr[$p['prov']];
            foreach ($cli as $r) { $d = $r['decisione']; if (isset($P[$d['pagamento']])) $v['property_payment_term_id'] = $P[$d['pagamento']]; if (isset($C[$d['conto']])) $v['property_account_receivable_id'] = $C[$d['conto']]; }
            foreach ($for as $r) { $d = $r['decisione']; if (isset($P[$d['pagamento']])) $v['property_supplier_payment_term_id'] = $P[$d['pagamento']]; if (isset($C[$d['conto']])) $v['property_account_payable_id'] = $C[$d['conto']]; }
            if (preg_match('/^IT\d{2}[A-Z]\d{10}[A-Z0-9]{12}$/', (string)$p['iban'])) $v['bank_ids'] = [[0, 0, [om_campo_iban() => $p['iban']]]];   // v346: nome del campo secondo la versione di Odoo
            if ($p['piva']) $v['vat'] = $p['piva'];
            $coda[] = ['v' => $v, 'cod' => array_column($G, 'codice')]; if (count($coda) >= 40) $scrivi();
        }
        $scrivi();
        break;
    case 'movimenti':
        // registrazioni di prima nota 2026 di Project come scritture contabili in Odoo, una per registrazione, riga per riga (conto, cliente o fornitore, dare, avere);
        // l'apertura (causale BA) nel giornale APE senza i conti di riepilogo 05 (in Odoo non servono: le righe patrimoniali quadrano da sole)
        $C = om_rif($db, 'conto'); $S = om_rif($db, 'soggetto'); $R = om_rif($db, 'mov'); $max = (int)($GLOBALS['OM_MAX'] ?? 300);
        $jM = om_giornale_servizio($db, '_PN'); $jA = om_giornale_servizio($db, '_APE');   // v343: giornali scelti nei registri (parametri), non codici fissi
        $T = []; foreach (om_righe('teste') as $t) $T[(int)$t['ID']] = $t;
        $RG = []; foreach (om_righe('righe') as $r) $RG[(int)$r['ID_TESTA']][] = $r;
        uksort($T, fn($a, $b) => strcmp(($T[$a]['DATAREG'] ?? '') . sprintf('%012d', $a), ($T[$b]['DATAREG'] ?? '') . sprintf('%012d', $b)));
        $coda = []; $fatti = 0;
        $righeOdoo = function (array $t, array $RR, bool $ape, array &$man) use ($C, $S) { $L = [];
            foreach ($RR as $r) {
                $imp = round((float)($r['IMPORTOLIT'] ?? 0), 2); if ($imp == 0.0) continue; $cod = (string)$r['CODCONTO'];
                if (!isset($C[$cod])) { if ($ape && str_starts_with($cod, '05')) continue; $man[] = $cod; continue; }
                $dare = ($r['DAREFLAG'] ?? '') === 'D'; if ($imp < 0) { $imp = -$imp; $dare = !$dare; }
                $L[] = [0, 0, ['account_id' => $C[$cod], 'partner_id' => !empty($r['CODICECF']) && isset($S[$r['CODICECF']]) ? $S[$r['CODICECF']] : false,
                    'name' => mb_substr(trim((string)($t['DESCRIZION'] ?? '')) ?: ('Project ' . ($t['CAUSALE'] ?? '')), 0, 250), 'debit' => $dare ? $imp : 0, 'credit' => $dare ? 0 : $imp]];
            }
            return $L; };
        // apertura: in Project sono più registrazioni BA, ognuna contro il conto di riepilogo 05; senza quel conto quadrano solo insieme → una sola scrittura di apertura
        $BA = array_keys(array_filter($T, fn($t) => ($t['CAUSALE'] ?? '') === 'BA'));
        if ($BA && !array_filter($BA, fn($i) => isset($R[(string)$i]))) { $man = []; $L = [];
            foreach ($BA as $i) $L = array_merge($L, $righeOdoo($T[$i], $RG[$i] ?? [], true, $man));
            if ($man) $err('apertura', new RuntimeException('conti non creati in Odoo: ' . implode(', ', array_unique($man))));
            else { try { $mid = (int)odoo_exec('account.move', 'create', [['move_type' => 'entry', 'journal_id' => $jA, 'date' => '2026-01-01', 'ref' => 'Apertura dei conti 2026 (Project, ' . count($BA) . ' registrazioni BA)', 'line_ids' => $L]]);
                odoo_exec('account.move', 'action_post', [[$mid]]); foreach ($BA as $i) { om_rif_salva($db, 'mov', (string)$i, $mid); $R[(string)$i] = $mid; } $n['creati']++; } catch (Throwable $e) { $err('apertura', $e); } } }
        $scrivi = function () use (&$coda, &$n, $db, $err) {
            if (!$coda) return;
            try { $ids = odoo_exec('account.move', 'create', [array_column($coda, 'v')]); odoo_exec('account.move', 'action_post', [$ids]);
                foreach ($coda as $i => $q) { om_rif_salva($db, 'mov', $q['k'], (int)$ids[$i]); $n['creati']++; } }
            catch (Throwable $e) { foreach ($coda as $q) { try { $id = (int)odoo_exec('account.move', 'create', [$q['v']]); odoo_exec('account.move', 'action_post', [[$id]]); om_rif_salva($db, 'mov', $q['k'], $id); $n['creati']++; }
                catch (Throwable $e2) { $err('registrazione ' . $q['k'], $e2); } } }
            $coda = []; };
        foreach ($T as $id => $t) {
            if (isset($R[(string)$id])) { $n['gia']++; continue; }
            if (empty($RG[$id])) { $n['non_portati']++; continue; }
            if ($fatti >= $max) { $n['restano'] = ($n['restano'] ?? 0) + 1; continue; }
            $ape = ($t['CAUSALE'] ?? '') === 'BA'; if ($ape) { $n['errori'][] = "registrazione $id: apertura non creata (vedi sopra)"; continue; }
            $man = []; $L = $righeOdoo($t, $RG[$id], false, $man);
            if ($man) { $err("registrazione $id", new RuntimeException('conti non creati in Odoo: ' . implode(', ', array_unique($man)))); continue; }
            if (!$L) { $n['non_portati']++; continue; }
            $fatti++;
            $coda[] = ['k' => (string)$id, 'v' => ['move_type' => 'entry', 'journal_id' => $ape ? $jA : $jM, 'date' => substr((string)$t['DATAREG'], 0, 10),
                'ref' => mb_substr(trim('Project ' . ($t['CAUSALE'] ?? '') . ' n. ' . ($t['NUMMOV'] ?? '') . (!empty($t['NUMRIF']) ? ' doc. ' . $t['NUMRIF'] : '') . (!empty($t['PROTOCOLLO']) ? ' prot. ' . $t['PROTOCOLLO'] : '')), 0, 120),
                'line_ids' => $L]];
            if (count($coda) >= 25) $scrivi();
        }
        $scrivi();
        break;
    case 'pulizia':
        // dopo un giro interrotto: fatture in Odoo senza corrispondenza (da rifare) e scritture registrate ma non più in Odoo (da ricreare con la fase movimenti)
        $F = array_flip(array_filter(om_rif($db, 'fat'))); $M = om_rif($db, 'mov');
        // v341: si toccano solo registrazioni nate dalla migrazione (origine o riferimento «Project …»): quelle messe da altri nel database restano
        $nostra = [['ref', '=like', 'Project %'], ['ref', '=like', 'Apertura dei conti 2026 (Project%'], ['invoice_origin', '=like', 'Project %']];
        foreach (odoo_exec('account.move', 'search_read', [[['move_type', '!=', 'entry'], ['invoice_origin', '=like', 'Project %']]], ['fields' => ['state']]) as $y) if (!isset($F[(int)$y['id']])) {
            try { if ($y['state'] === 'posted') odoo_exec('account.move', 'button_draft', [[(int)$y['id']]]); odoo_exec('account.move', 'unlink', [[(int)$y['id']]]); $n['aggiornati']++; } catch (Throwable $e) { $err('fattura ' . $y['id'], $e); } }
        // registrazioni registrate in Odoo che il gestionale non riconosce (doppioni lasciati da un giro interrotto): si tolgono
        $noti = array_flip(array_values($M)); $tutte = odoo_exec('account.move', 'search', [array_merge([['state', '=', 'posted'], '|', '|'], $nostra)]);
        $extra = array_values(array_filter(array_map('intval', $tutte), fn($i) => !isset($noti[$i])));
        foreach (array_chunk($extra, 50) as $ch) { try { odoo_exec('account.move', 'button_draft', [$ch]); odoo_exec('account.move', 'unlink', [$ch]); $n['aggiornati'] += count($ch); }
            catch (Throwable $e) { foreach ($ch as $o) { try { odoo_exec('account.move', 'button_draft', [[$o]]); odoo_exec('account.move', 'unlink', [[$o]]); $n['aggiornati']++; } catch (Throwable $e2) { try { odoo_exec('account.move', 'button_cancel', [[$o]]); $n['aggiornati']++; } catch (Throwable $e3) { $err("registrazione Odoo $o", $e3); } } } } }
        // v348: bozze nate dalla migrazione e non registrate nel gestionale (un giro interrotto tra creazione e registrazione): doppioni, si tolgono
        $bozze = array_values(array_filter(array_map('intval', odoo_exec('account.move', 'search', [array_merge([['state', '=', 'draft'], '|', '|'], $nostra)])), fn($i) => !isset($noti[$i]) && !isset($F[$i])));
        foreach (array_chunk($bozze, 50) as $ch) { try { odoo_exec('account.move', 'unlink', [$ch]); $n['aggiornati'] += count($ch); } catch (Throwable $e) { $err('bozze ' . implode(',', $ch), $e); } }
        $vive = []; foreach (array_chunk(array_values(array_unique($M)), 2000) as $ch) foreach (odoo_exec('account.move', 'search_read', [[['id', 'in', $ch], ['state', '=', 'posted']]], ['fields' => ['id']]) as $y) $vive[(int)$y['id']] = 1;
        $del = db()->prepare("DELETE FROM odoo_mig_rif WHERE db = ? AND tipo IN ('mov', 'fat') AND codice = ?");
        foreach ($M as $c => $mid) if (!isset($vive[$mid])) { $del->execute([$db, $c]); $n['non_portati']++; }
        break;
    case 'apertura_partite':
        // il saldo di apertura di ogni cliente e fornitore diventa una riga per fattura aperta al 1/1/2026 (dallo scadenzario di Project),
        // solo se lo scadenzario dà esattamente lo stesso saldo; altrimenti resta il saldo unico e il soggetto va nell'elenco da verificare
        $C = om_rif($db, 'conto'); $S = om_rif($db, 'soggetto'); $M = om_rif($db, 'mov');
        $ba = []; $mid = 0; foreach (om_righe('teste') as $t) if (($t['CAUSALE'] ?? '') === 'BA') $mid = $M[(string)$t['ID']] ?? $mid; if (!$mid) errore('Apertura non trovata in Odoo.');
        $baId = []; foreach (om_righe('teste') as $t) if (($t['CAUSALE'] ?? '') === 'BA') $baId[(int)$t['ID']] = 1;
        foreach (om_righe('righe') as $r) if (isset($baId[(int)$r['ID_TESTA']]) && !empty($r['CODICECF'])) { $k = $r['CODCONTO'] . '|' . $r['CODICECF']; $ba[$k] = round(($ba[$k] ?? 0) + (float)$r['IMPORTOLIT'] * (($r['DAREFLAG'] ?? '') === 'D' ? 1 : -1), 2); }
        $sc = []; $tot = [];   // partite aperte al 1/1/2026 per soggetto
        foreach (om_righe('scadenze') as $x) { if (substr((string)($x['DATAFATT'] ?? '9999'), 0, 10) >= '2026-01-01') continue; $dp = substr((string)($x['DATAPAG'] ?? ''), 0, 10);
            if (!empty($x['PAGATO']) && $dp !== '' && $dp < '2026-01-01') continue; $cf = (string)($x['CODCF'] ?? ''); if ($cf === '') continue;
            $v = round((float)($x['IMPEFF'] ?? 0), 2) * ($cf[0] === 'C' ? 1 : -1); $pk = ($x['PARTANNO'] ?? '') . '/' . trim((string)($x['PARTNUM'] ?? ''));
            $sc[$cf][$pk] ??= ['v' => 0.0, 'num' => trim((string)($x['NUMFATT'] ?? '')), 'data' => substr((string)($x['DATAFATT'] ?? ''), 0, 10), 'scad' => substr((string)($x['DATASCAD'] ?? ''), 0, 10)];
            $sc[$cf][$pk]['v'] = round($sc[$cf][$pk]['v'] + $v, 2); $sc[$cf][$pk]['scad'] = min($sc[$cf][$pk]['scad'] ?: '9999', substr((string)($x['DATASCAD'] ?? ''), 0, 10) ?: '9999'); $tot[$cf] = round(($tot[$cf] ?? 0) + $v, 2); }
        $lines = odoo_exec('account.move.line', 'search_read', [[['move_id', '=', $mid], ['partner_id', '!=', false]]], ['fields' => ['account_id', 'partner_id', 'debit', 'credit', 'name']]);
        if (array_filter($lines, fn($l) => str_starts_with((string)$l['name'], '[P'))) { $n['gia'] = count($lines); break; }   // già fatto
        $SR = []; foreach ($S as $cod => $pid) $SR[$pid][] = $cod; $CR = array_flip($C); $cmd = []; $n['verificare'] = [];
        foreach ($lines as $l) { $acc = $CR[(int)$l['account_id'][0]] ?? ''; $pid = (int)$l['partner_id'][0]; $bal = round((float)$l['debit'] - (float)$l['credit'], 2);
            $cods = array_values(array_filter($SR[$pid] ?? [], fn($c) => isset($ba["$acc|$c"])));
            if (count($cods) !== 1) { $n['non_portati']++; continue; } $cf = $cods[0];
            if (abs(($tot[$cf] ?? 0) - $bal) > 0.004) { if (count($n['verificare']) < 400) $n['verificare'][] = "$cf: saldo " . number_format($bal, 2, ',', '.') . ', scadenzario ' . number_format($tot[$cf] ?? 0, 2, ',', '.'); $n['non_confermate']++; continue; }
            $somma = round(array_sum(array_map(fn($it) => abs($it['v']) < 0.005 ? 0 : $it['v'], $sc[$cf])), 2);
            if (abs($somma - $bal) > 0.004) { $n['non_confermate']++; if (count($n['verificare']) < 400) $n['verificare'][] = "$cf: arrotondamenti dello scadenzario"; continue; }
            $cmd[] = [2, $l['id']];
            foreach ($sc[$cf] as $pk => $it) { if (abs($it['v']) < 0.005) continue;
                $cmd[] = [0, 0, ['account_id' => $l['account_id'][0], 'partner_id' => $pid, 'name' => mb_substr("[P$pk] Fattura {$it['num']} del " . ($it['data'] ? date('d/m/Y', strtotime($it['data'])) : '?'), 0, 250), 'debit' => $it['v'] > 0 ? $it['v'] : 0, 'credit' => $it['v'] < 0 ? -$it['v'] : 0]
                    + ($it['scad'] && $it['scad'] !== '9999' ? ['date_maturity' => $it['scad']] : [])]; }
            $n['creati']++; }
        if ($cmd) { odoo_exec('account.move', 'button_draft', [[$mid]]); try { odoo_exec('account.move', 'write', [[$mid], ['line_ids' => $cmd]]); } finally { odoo_exec('account.move', 'action_post', [[$mid]]); } }
        break;
    case 'abbinamenti':
        // pagamenti e fatture della stessa partita (anno/numero di Project) dello stesso cliente o fornitore si abbinano in Odoo; resta aperto solo ciò che è aperto in Project
        $C = om_rif($db, 'conto'); $S = om_rif($db, 'soggetto'); $M = om_rif($db, 'mov'); $t0 = microtime(true);
        $cfC = []; foreach (om_righe('conti') as $d) if (in_array((string)($d['TIPOCONTO'] ?? ''), ['C', 'F'], true) && isset($C[$d['CODICE']])) $cfC[$d['CODICE']] = $C[$d['CODICE']];
        $MT = []; foreach ($M as $tid => $m) $MT[$m][] = (int)$tid;
        $att = [];   // per registrazione di Odoo: righe di Project sui conti clienti/fornitori con la loro partita
        foreach (om_righe('righe') as $r) { if (!isset($cfC[$r['CODCONTO']]) || ($r['CAUSALE'] ?? '') === 'BA') continue; $v = round((float)$r['IMPORTOLIT'], 2); if ($v == 0.0) continue;
            $m = $M[(string)$r['ID_TESTA']] ?? 0; if (!$m) continue;
            $att[$m][] = ['a' => $cfC[$r['CODCONTO']], 'p' => $S[$r['CODICECF'] ?? ''] ?? 0, 'v' => $v * (($r['DAREFLAG'] ?? '') === 'D' ? 1 : -1), 'k' => ($r['PARTANNO'] ?? '') . '/' . trim((string)($r['PARTNUM'] ?? ''))]; }
        $G = []; $off = 0;
        do { $L = odoo_exec('account.move.line', 'search_read', [[['account_id', 'in', array_values($cfC)], ['parent_state', '=', 'posted']]], ['fields' => ['move_id', 'account_id', 'partner_id', 'balance', 'name', 'reconciled'], 'limit' => 5000, 'offset' => $off, 'order' => 'id']);
            foreach ($L as $l) { $m = (int)$l['move_id'][0]; $a = (int)$l['account_id'][0]; $p = (int)($l['partner_id'][0] ?? 0); $b = round((float)$l['balance'], 2); $k = null;
                if (preg_match('/^\[P([^\]]*)\]/', (string)$l['name'], $mm)) $k = $mm[1];
                elseif (!empty($att[$m])) foreach ($att[$m] as $i => $x) if ($x['a'] === $a && $x['p'] === $p && abs($x['v'] - $b) < 0.005) { $k = $x['k']; unset($att[$m][$i]); break; }
                if ($k === null || $k === '/' || $k === '0/' || !$p) continue;
                $G["$p|$a|$k"][] = ['id' => (int)$l['id'], 'b' => $b, 'r' => !empty($l['reconciled'])]; }
            $off += 5000; } while (count($L) === 5000);
        foreach ($G as $key => $L) {
            $aperte = array_values(array_filter($L, fn($x) => !$x['r'])); if (count($aperte) < 2) { $n['gia']++; continue; }
            if (!array_filter($aperte, fn($x) => $x['b'] > 0) || !array_filter($aperte, fn($x) => $x['b'] < 0)) { $n['non_portati']++; continue; }
            if (microtime(true) - $t0 > 35) { $n['restano'] = ($n['restano'] ?? 0) + 1; continue; }
            try { odoo_exec('account.move.line', 'reconcile', [array_column($aperte, 'id')]); $n['creati']++; } catch (Throwable $e) { $err("partita $key", $e); }
        }
        break;
    case 'imposte_conti':
        // le imposte di Odoo registrano sui conti IVA di Project (quelli usati nel 2026 per ogni codice IVA e lato): così i saldi restano uguali
        $C = om_rif($db, 'conto'); $I = om_rif($db, 'iva'); [$acc, $integr] = om_conti_iva();
        $perTassa = [];
        foreach ($I as $k => $tid) { [$cod, $lato] = explode('|', $k); $m = $acc["$cod|$lato"] ?? null; if (!$m) continue;
            $perTassa[$tid][] = ['k' => $k, 'iva' => $m, 'int' => $integr["$cod|$lato"] ?? null]; }
        foreach ($perTassa as $tid => $U) {
            $iv = array_unique(array_column($U, 'iva')); $in = array_unique(array_filter(array_column($U, 'int')));
            if (count($iv) > 1 || count($in) > 1) { $err('imposta ' . implode(', ', array_column($U, 'k')), new RuntimeException('codici IVA di Project con conti diversi sulla stessa imposta di Odoo: ' . implode(', ', array_merge($iv, $in)))); continue; }
            if (!isset($C[$iv[0]]) || ($in && !isset($C[$in[0]]))) { $err('imposta ' . $U[0]['k'], new RuntimeException('conto IVA non creato in Odoo')); continue; }
            try { $t = odoo_exec('account.tax', 'read', [[$tid]], ['fields' => ['invoice_repartition_line_ids', 'refund_repartition_line_ids']])[0]; $W = [];
                foreach (['invoice_repartition_line_ids', 'refund_repartition_line_ids'] as $fld) { $cmd = [];
                    foreach (odoo_exec('account.tax.repartition.line', 'read', [$t[$fld]], ['fields' => ['repartition_type', 'factor_percent', 'use_in_tax_closing', 'account_id']]) as $l) {
                        if ($l['repartition_type'] !== 'tax' || !$l['use_in_tax_closing']) continue;
                        $dest = (float)$l['factor_percent'] < 0 ? ($in ? $C[$in[0]] : null) : $C[$iv[0]]; if ($dest && (int)($l['account_id'][0] ?? 0) !== $dest) $cmd[] = [1, $l['id'], ['account_id' => $dest]]; }
                    if ($cmd) $W[$fld] = $cmd; }
                if ($W) { odoo_exec('account.tax', 'write', [[$tid], $W]); $n['aggiornati']++; } else $n['gia']++;
            } catch (Throwable $e) { $err("imposta $tid", $e); }
        }
        break;
    case 'fatture':
        // le registrazioni di fatture (causali di tipo 1-4) diventano fatture di Odoo con le imposte; la fattura sostituisce la scrittura solo se Odoo
        // produce gli stessi importi conto per conto di Project, altrimenti resta la scrittura e la registrazione va nell'elenco da vedere
        $C = om_rif($db, 'conto'); $S = om_rif($db, 'soggetto'); $I = om_rif($db, 'iva'); $G = om_rif($db, 'giornale'); $M = om_rif($db, 'mov'); $F = om_rif($db, 'fat');
        $max = (int)($GLOBALS['OM_MAX'] ?? 150); $fatti = 0; $n['diversi'] = 0;
        static $giro = false; if (!$giro) { $giro = true; try { odoo_exec('res.company', 'write', [[1], ['tax_calculation_rounding_method' => 'round_globally']]); } catch (Throwable $e) {} }   // IVA calcolata sul totale per aliquota, come Project
        $T = []; foreach (om_righe('teste') as $t) if (in_array((string)($t['TIPOCAU'] ?? ''), ['1', '2', '3', '4'], true)) $T[(int)$t['ID']] = $t;
        $RG = []; foreach (om_righe('righe') as $r) if (isset($T[(int)$r['ID_TESTA']])) $RG[(int)$r['ID_TESTA']][] = $r;
        $coda = [];
        // a gruppi di 25: una chiamata per creare, una per leggere le righe, una per registrare, una per togliere le scritture sostituite
        $lotto = function () use (&$coda, &$n, &$M, $db, $err, $T, $RG, $C, $S, $I, $G) {
            if (!$coda) return; $ids = $coda; $coda = [];
            $orig = array_map(fn($i) => "Project $i", $ids); $gia = [];
            foreach (odoo_exec('account.move', 'search_read', [[['invoice_origin', 'in', $orig]]], ['fields' => ['state', 'invoice_origin']]) as $y) $gia[(int)substr($y['invoice_origin'], 8)][] = $y;
            $nuove = []; $vecchie = [];
            foreach ($ids as $id) {
                $post = array_values(array_filter($gia[$id] ?? [], fn($y) => $y['state'] === 'posted'));
                if ($post) { $vecchie[] = [$id, $M[(string)$id], (int)$post[0]['id']]; continue; }   // giro interrotto a metà: la fattura c'è già
                if (!empty($gia[$id])) odoo_exec('account.move', 'unlink', [array_map(fn($y) => (int)$y['id'], $gia[$id])]);
                $x = om_fattura($T[$id], $RG[$id] ?? [], $C, $S, $I, $G);
                if (is_string($x)) { $n['diversi']++; if (count($n['errori']) < 200) $n['errori'][] = "registrazione $id ({$T[$id]['CAUSALE']} {$T[$id]['NUMRIF']}): resta scrittura — $x"; om_rif_salva($db, 'fat', (string)$id, 0); continue; }
                $nuove[$id] = $x;
            }
            if ($nuove) {
                try { $nid = odoo_exec('account.move', 'create', [array_column(array_values($nuove), 'v')]); $map = array_combine(array_keys($nuove), array_map('intval', $nid)); }
                catch (Throwable $e) { $map = []; foreach ($nuove as $id => $x) { try { $map[$id] = (int)odoo_exec('account.move', 'create', [$x['v']]); } catch (Throwable $e2) { $err("registrazione $id", $e2); om_rif_salva($db, 'fat', (string)$id, 0); } } }
                if (!$map) return;
                $got = []; foreach (odoo_exec('account.move.line', 'search_read', [[['move_id', 'in', array_values($map)]]], ['fields' => ['move_id', 'account_id', 'debit', 'credit']]) as $l) { $m = (int)$l['move_id'][0]; $a = (int)$l['account_id'][0]; $got[$m][$a] = round(($got[$m][$a] ?? 0) + (float)$l['debit'] - (float)$l['credit'], 2); }
                $ok = []; $no = [];
                foreach ($map as $id => $mid) { $diff = ''; $at = $nuove[$id]['atteso']; $g = $got[$mid] ?? [];
                    foreach ($at + $g as $a => $_) { $d = round(($g[$a] ?? 0) - ($at[$a] ?? 0), 2); if (abs($d) > 0.005) { $diff = "importi diversi sul conto (id Odoo $a): Odoo " . number_format($g[$a] ?? 0, 2, ',', '.') . ', Project ' . number_format($at[$a] ?? 0, 2, ',', '.'); break; } }
                    if ($diff === '') $ok[$id] = $mid; else { $no[] = $mid; $n['diversi']++; if (count($n['errori']) < 200) $n['errori'][] = "registrazione $id ({$T[$id]['CAUSALE']} {$T[$id]['NUMRIF']}): resta scrittura — $diff"; om_rif_salva($db, 'fat', (string)$id, 0); } }
                if ($no) odoo_exec('account.move', 'unlink', [$no]);
                if ($ok) { try { odoo_exec('account.move', 'action_post', [array_values($ok)]); }
                    catch (Throwable $e) { foreach ($ok as $id => $mid) { try { odoo_exec('account.move', 'action_post', [[$mid]]); }   // una non si registra (es. totale negativo): resta la scrittura per quella
                        catch (Throwable $e2) { odoo_exec('account.move', 'unlink', [[$mid]]); unset($ok[$id]); $n['diversi']++; if (count($n['errori']) < 200) $n['errori'][] = "registrazione $id ({$T[$id]['CAUSALE']} {$T[$id]['NUMRIF']}): resta scrittura — " . mb_substr($e2->getMessage(), 0, 160); om_rif_salva($db, 'fat', (string)$id, 0); } } }
                    foreach ($ok as $id => $mid) $vecchie[] = [$id, $M[(string)$id], $mid]; }
            }
            if (!$vecchie) return;
            $old = array_values(array_unique(array_filter(array_map(fn($v) => $v[1] !== $v[2] ? $v[1] : 0, $vecchie))));
            if ($old) { $vive = array_map(fn($y) => (int)$y['id'], odoo_exec('account.move', 'search_read', [[['id', 'in', $old]]], ['fields' => ['id']]));
                if ($vive) { try { odoo_exec('account.move', 'button_draft', [$vive]); odoo_exec('account.move', 'unlink', [$vive]); }
                    catch (Throwable $e) { foreach ($vive as $o) { try { odoo_exec('account.move', 'button_draft', [[$o]]); odoo_exec('account.move', 'unlink', [[$o]]); } catch (Throwable $e2) { try { odoo_exec('account.move', 'button_cancel', [[$o]]); } catch (Throwable $e3) { $err("scrittura $o", $e3); } } } } } }
            foreach ($vecchie as [$id, , $mid]) { om_rif_salva($db, 'mov', (string)$id, $mid); om_rif_salva($db, 'fat', (string)$id, $mid); $M[(string)$id] = $mid; $n['creati']++; }
        };
        ksort($T); $t0 = microtime(true);
        foreach ($T as $id => $t) {
            if (isset($F[(string)$id])) { $n['gia']++; continue; }
            if (!isset($M[(string)$id])) { $n['non_portati']++; continue; }
            if ($fatti >= $max || microtime(true) - $t0 > 35) { $n['restano'] = ($n['restano'] ?? 0) + 1; continue; }   // il server chiude le richieste lunghe: si lavora a tempo
            $fatti++;
            $coda[] = $id;
            if (count($coda) >= 25) $lotto();
        }
        $lotto();
        break;
    default: errore('Fase non valida.');
    }
    $n['errori_n'] = count($n['errori']);
    return $n;
}

/* ---------- decisioni ---------- */
function om_decisioni(int $az, string $tipo): array
{
    $st = db()->prepare('SELECT * FROM odoo_mig_mappa WHERE azienda_id = ? AND tipo = ?'); $st->execute([$az, $tipo]); $O = [];
    foreach ($st as $r) $O[$r['codice']] = $r; return $O;
}
/** Stato di una riga: proposta (non ancora vista), confermata (decisione salvata) o da decidere (dubbio o rimandata). */
function om_stato(?array $d, array $p, int $dubbio): array
{
    if (!$d) return ['stato' => $dubbio ? 'da_decidere' : 'proposta', 'decisione' => $p, 'nota' => '', 'chi' => ''];
    return ['stato' => $d['stato'], 'decisione' => $d['decisione'] !== null ? (json_decode($d['decisione'], true) ?: $p) : $p, 'nota' => $d['nota'], 'chi' => $d['aggiornato_da'] . ' ' . $d['aggiornato']];
}
function om_elenco(int $az, string $tipo): array
{
    return ['conto' => 'om_conti', 'iva' => 'om_iva', 'registro' => 'om_registri', 'pagamento' => 'om_pagamenti', 'soggetto' => 'om_soggetti'][$tipo]($az);
}
/** Salva decisioni: [{codice, decisione (null = la proposta), stato, nota}]. */
function om_salva(int $az, string $tipo, array $righe, string $chi): int
{
    if (!isset(OM_TIPI[$tipo])) errore('Tipo non valido.');
    $ok = array_column(om_elenco($az, $tipo), null, 'codice'); $n = 0;
    $st = db()->prepare('INSERT INTO odoo_mig_mappa (azienda_id, tipo, codice, decisione, stato, nota, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE decisione = VALUES(decisione), stato = VALUES(stato), nota = VALUES(nota), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)');
    foreach ($righe as $r) {
        $c = (string)($r['codice'] ?? ''); if (!isset($ok[$c])) continue;
        $stato = ($r['stato'] ?? '') === 'da_decidere' ? 'da_decidere' : 'confermata';
        $dec = $r['decisione'] ?? null;
        if ($tipo === 'conto' && is_array($dec) && trim((string)($dec['odooCodice'] ?? '')) !== '')   // v324: abbinato a un conto che c'è già in Odoo (non si crea); v341: solo il codice
            $dec = ['azione' => 'usa', 'codice' => $c, 'odooCodice' => mb_substr(trim((string)$dec['odooCodice']), 0, 40), 'nome' => mb_substr(trim((string)($dec['nome'] ?? $ok[$c]['descrizione'])), 0, 120), 'tipo' => null];
        elseif ($tipo === 'conto' && is_array($dec)) { $t = (string)($dec['tipo'] ?? ''); $TT = om_tipi_target(); if ($t !== '' && !isset(($TT ?: OM_TIPI_CONTO)[$t])) errore("Tipo di conto non valido per $c" . ($TT ? ' in questo database Odoo.' : '.'));
            $dec = ['azione' => $t === '' ? 'ignora' : 'crea', 'codice' => $c, 'nome' => mb_substr(trim((string)($dec['nome'] ?? $ok[$c]['descrizione'])), 0, 120) ?: $ok[$c]['descrizione'], 'tipo' => $t ?: null,
                'riconciliabile' => in_array($t, ['asset_receivable', 'liability_payable'], true) || !empty($dec['riconciliabile']) ? 1 : 0]; }
        elseif ($tipo === 'registro' && is_array($dec)) { $az0 = (string)($dec['azione'] ?? '');   // v343: giornale per codice (usa uno esistente o crea), mai il numero interno
            $gc = strtoupper(trim((string)($dec['giornale'] ?? ''))); $gn = mb_substr(trim((string)($dec['nome'] ?? '')), 0, 60); $gt = (string)($dec['tipo'] ?? '');
            if ($az0 === 'ignora' && isset(OM_GIORNALI_SERVIZIO[$c])) errore("Il giornale di servizio $c serve: scegline uno o crealo.");
            if ($az0 === 'ignora') $dec = ['azione' => 'ignora'];
            elseif (!in_array($az0, ['usa', 'crea'], true) || !preg_match('/^[A-Z0-9]{1,5}$/', $gc)) errore("Registro $c: codice del giornale non valido (da 1 a 5 lettere o cifre).");
            elseif ($az0 === 'usa') $dec = ['azione' => 'usa', 'giornale' => $gc, 'nome' => $gn];
            else { if (!in_array($gt, ['sale', 'purchase', 'general'], true) || $gn === '') errore("Registro $c: per creare il giornale servono nome e tipo."); $dec = ['azione' => 'crea', 'tipo' => $gt, 'giornale' => $gc, 'nome' => $gn]; } }
        elseif ($tipo === 'iva' && is_array($dec)) foreach (['vendita' => 'sale', 'acquisto' => 'purchase'] as $l => $u) { $x = $dec[$l] ?? null;   // v341: imposta per nome e uso, mai il numero interno
            if (!is_array($x)) { $dec[$l] = null; continue; }
            $dec[$l] = ($x['azione'] ?? '') === 'usa' ? ['azione' => 'usa', 'nome' => mb_substr(trim((string)($x['nome'] ?? '')), 0, 120), 'uso' => $u, 'come' => mb_substr((string)($x['come'] ?? ''), 0, 200)]
                : ['azione' => 'crea', 'uso' => $u, 'aliquota' => (float)($x['aliquota'] ?? $ok[$c]['aliquota']), 'natura' => (string)($x['natura'] ?? $ok[$c]['natura']), 'nome' => mb_substr((string)($x['nome'] ?? ''), 0, 120), 'come' => mb_substr((string)($x['come'] ?? ''), 0, 200)];
            if ($dec[$l]['azione'] === 'usa' && $dec[$l]['nome'] === '') errore("Imposta senza nome per $c."); }
        $st->execute([$az, $tipo, $c, $dec === null ? null : json_encode($dec, JSON_UNESCAPED_UNICODE), $stato, mb_substr(trim((string)($r['nota'] ?? '')), 0, 500), $chi]); $n++;
    }
    return $n;
}
function om_riepilogo(int $az): array
{
    $O = [];
    foreach (array_keys(OM_TIPI) as $t) { try { $L = om_elenco($az, $t); $c = array_count_values(array_column($L, 'stato')); $O[$t] = ['totale' => count($L)] + $c; } catch (Throwable $e) { $O[$t] = ['errore' => $e->getMessage()]; } }
    return $O;
}
function om_api(string $a): void
{
    $u = richiedi_amministratore(); $az = AZ();
    switch ($a) {
        case 'om_dati':
            $t = (string)($_GET['tipo'] ?? '');
            $K = json_decode(impostazione('odoo_mig_controllo', ''), true);
            $cfg = ['url' => impostazione('odoo_mig_url', ''), 'db' => impostazione('odoo_mig_db', ''), 'utente' => impostazione('odoo_mig_utente', ''), 'chiave' => impostazione('odoo_mig_chiave', '') !== '',
                'controllo' => is_array($K) && ($K['destinazione'] ?? '') === om_destinazione() ? $K : null];   // v341: il controllo vale solo per la destinazione attuale
            $creati = []; if ($cfg['db'] !== '' && tabella_esiste('odoo_mig_rif')) { $st = db()->prepare('SELECT tipo, COUNT(*) FROM odoo_mig_rif WHERE db = ? GROUP BY tipo'); $st->execute([$cfg['db']]); $creati = array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR)); }
            if ($t === '') json_out(['cfg' => $cfg, 'tipi' => OM_TIPI, 'tipiConto' => ($cfg['url'] && $cfg['chiave'] ? om_tipi_target() : []) ?: OM_TIPI_CONTO, 'riepilogo' => $cfg['url'] && $cfg['db'] && $cfg['utente'] && $cfg['chiave'] ? om_riepilogo($az) : null, 'creati' => (object)$creati]);
            if ($t === 'quadra') json_out(om_quadrature());
            if (!isset(OM_TIPI[$t])) errore('Tipo non valido.');
            if ($t === 'registro') { try { json_out(['righe' => om_elenco($az, 'registro'), 'giornali' => om_giornali()]); } catch (RuntimeException $e) { errore($e->getMessage()); } }   // v343
            if ($t === 'conto') {   // v324: tabella di transcodifica: per ogni conto di Project il conto abbinato in Odoo e l'elenco dei conti di Odoo
                $R = om_elenco($az, 'conto'); $rif = $cfg['db'] !== '' ? om_rif($cfg['db'], 'conto') : []; $CO = [];
                try { om_odoo(); foreach (odoo_exec('account.account', 'search_read', [[]], ['fields' => ['code', 'name', 'account_type'], 'order' => 'code']) as $x) $CO[] = ['id' => (int)$x['id'], 'codice' => (string)$x['code'], 'nome' => (string)$x['name'], 'tipo' => (string)$x['account_type']]; }
                catch (Throwable $e) { $CO = null; }
                foreach ($R as &$r) $r['odooId'] = $rif[$r['codice']] ?? null; unset($r);
                json_out(['righe' => $R, 'contiOdoo' => $CO]);
            }
            try { json_out(['righe' => om_elenco($az, $t), 'imposte' => $t === 'iva' ? array_map(fn($x) => ['nome' => $x['name'], 'etichetta' => $x['name'] . ' (' . ($x['type_tax_use'] === 'sale' ? 'vendite' : ($x['type_tax_use'] === 'purchase' ? 'acquisti' : $x['type_tax_use'])) . ')' . ($x['active'] ? '' : ' · non attiva'), 'uso' => $x['type_tax_use']], om_imposte()) : null]); }
            catch (RuntimeException $e) { errore($e->getMessage()); }
        case 'om_cfg':   // v341: indirizzo di qualsiasi server Odoo (https), database, utente e chiave propri; mai il collegamento normale né il database dimostrativo
            $in = input(); $url = rtrim(trim((string)($in['url'] ?? '')), '/'); $url = rtrim(preg_replace('#/(odoo|web)(/.*)?$#i', '', $url), '/');
            if ($url !== '' && !preg_match('#^https://[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+(:\d{2,5})?$#i', $url)) errore('Indirizzo non valido: scrivi solo l\'indirizzo https del server Odoo, per esempio https://nome.dominio.it');
            if ($url !== '' && in_array(strtolower($url), om_vietati(), true)) errore('Per la migrazione usa un database diverso da quello del collegamento normale e da quello dimostrativo.');
            $db = trim((string)($in['db'] ?? '')); if ($db === '' && preg_match('#^https://([a-z0-9\-]+)\.odoo\.com$#i', $url, $m)) $db = strtolower($m[1]);   // su Odoo Online il database ha il nome dell'indirizzo
            if ($url !== '' && $db === '') errore('Indica il nome del database Odoo.');
            if ($db !== '' && (!preg_match('/^[A-Za-z0-9_.\-]{1,100}$/', $db) || $db === impostazione('odoo_db', ''))) errore('Nome del database non valido o uguale a quello del collegamento normale.');
            $ut = trim((string)($in['utente'] ?? '')); if (mb_strlen($ut) > 150) errore('Utente troppo lungo.');
            $set = db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)');
            foreach (['odoo_mig_url' => $url, 'odoo_mig_db' => $url === '' ? '' : $db, 'odoo_mig_utente' => $ut] as $k => $v) $set->execute([$k, $v]);
            $k = trim((string)($in['chiave'] ?? ''));
            if ($k !== '') { if (!preg_match('/^[A-Za-z0-9_\-]{20,200}$/', $k)) errore('La chiave non sembra una chiave API di Odoo.'); $set->execute(['odoo_mig_chiave', posta_cifra($k)]); registra('om_chiave', 'impostata'); }
            if (!empty($in['togliChiave'])) { $set->execute(['odoo_mig_chiave', '']); registra('om_chiave', 'tolta'); }
            registra('om_cfg', "$url · $db · $ut"); json_out(['ok' => true]);
        case 'om_controlla':   // v341: controllo del database della migrazione (solo lettura)
            json_out(['ok' => true, 'controllo' => om_controlla($u['username'])]);
        case 'om_esegui':
            $in = input(); $f = (string)($in['fase'] ?? ''); try { $r = om_esegui($az, $f, !empty($in['proposte'])); } catch (RuntimeException $e) { errore($e->getMessage()); }
            registra('om_esegui', $f . ': ' . json_encode(array_diff_key($r, ['errori' => 1]))); json_out(['ok' => true, 'fase' => $f, 'esito' => $r]);
        case 'om_salva':
            $in = input(); $n = om_salva($az, (string)($in['tipo'] ?? ''), (array)($in['righe'] ?? []), $u['username']); registra('om_salva', ($in['tipo'] ?? '') . ": $n"); json_out(['ok' => true, 'salvate' => $n]);
    }
}
