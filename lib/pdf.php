<?php
declare(strict_types=1);
/**
 * Generatore PDF minimo (A4, Helvetica, tabelle, immagini JPEG): nessuna libreria esterna.
 * Coordinate in punti dall'angolo in alto a sinistra.
 */
final class PdfSemplice
{
    public const W = 595.28, H = 841.89;
    public float $m = 34;            // margine
    public float $y = 34;            // posizione corrente (dall'alto)
    private array $pagine = [];      // contenuti delle pagine
    private int $p = -1;
    private array $img = [];         // immagini JPEG
    public string $piede = '';
    private const LW = [32 => 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];

    public function pagine(): int { return count($this->pagine); }
    public function nuovaPagina(): void { $this->pagine[] = ''; $this->p = count($this->pagine) - 1; $this->y = $this->m; }
    public function spazio(float $h): void { if ($this->p < 0 || $this->y + $h > self::H - $this->m - 16) $this->nuovaPagina(); }
    private function out(string $s): void { $this->pagine[$this->p] .= $s . "\n"; }
    private static function enc(string $s): string
    {
        $s = str_replace(['’', '‘', '“', '”', '–', '—', '…', '•'], ["'", "'", '"', '"', '-', '-', '...', '-'], $s);   // l'euro passa dalla conversione (0x80 in Windows-1252)
        $s = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s) ?: preg_replace('/[^\x20-\x7e]/', '?', $s);
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s);
    }
    public function larghezza(string $s, float $size, bool $b = false): float
    {
        $s = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s) ?: $s; $w = 0;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) { $c = ord($s[$i]); $w += self::LW[$c] ?? 556; }
        return $w * $size / 1000 * ($b ? 1.06 : 1);
    }
    private static function rgb(array $c): string { return sprintf('%.3f %.3f %.3f', $c[0] / 255, $c[1] / 255, $c[2] / 255); }
    public function testo(float $x, float $y, string $s, float $size = 9, bool $b = false, array $col = [30, 41, 50], string $al = 'L', float $w = 0): void
    {
        if ($s === '') return;
        if ($al !== 'L') { $tw = $this->larghezza($s, $size, $b); $x += $al === 'R' ? $w - $tw : ($w - $tw) / 2; }
        $this->out(sprintf('BT /%s %.2f Tf %s rg %.2f %.2f Td (%s) Tj ET', $b ? 'F2' : 'F1', $size, self::rgb($col), $x, self::H - $y - $size * 0.8, self::enc($s)));
    }
    public function rett(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $bordo = null, float $lw = 0.5): void
    {
        $r = sprintf('%.2f %.2f %.2f %.2f re', $x, self::H - $y - $h, $w, $h);
        if ($fill && $bordo) $this->out(sprintf('%s rg %s RG %.2f w %s B', self::rgb($fill), self::rgb($bordo), $lw, $r));
        elseif ($fill) $this->out(sprintf('%s rg %s f', self::rgb($fill), $r));
        elseif ($bordo) $this->out(sprintf('%s RG %.2f w %s S', self::rgb($bordo), $lw, $r));
    }
    /** Cerchio (centro x, y dall'alto, raggio): vuoto, pieno o con bordo. */
    public function cerchio(float $cx, float $cy, float $r, ?array $fill = null, ?array $bordo = [40, 60, 90], float $lw = 0.8): void
    {
        $k = 0.5523 * $r; $y = self::H - $cy;
        $p = sprintf('%.2f %.2f m %.2f %.2f %.2f %.2f %.2f %.2f c %.2f %.2f %.2f %.2f %.2f %.2f c %.2f %.2f %.2f %.2f %.2f %.2f c %.2f %.2f %.2f %.2f %.2f %.2f c',
            $cx + $r, $y, $cx + $r, $y + $k, $cx + $k, $y + $r, $cx, $y + $r, $cx - $k, $y + $r, $cx - $r, $y + $k, $cx - $r, $y,
            $cx - $r, $y - $k, $cx - $k, $y - $r, $cx, $y - $r, $cx + $k, $y - $r, $cx + $r, $y - $k, $cx + $r, $y);
        if ($fill && $bordo) $this->out(sprintf('%s rg %s RG %.2f w %s B', self::rgb($fill), self::rgb($bordo), $lw, $p));
        elseif ($fill) $this->out(sprintf('%s rg %s f', self::rgb($fill), $p));
        elseif ($bordo) $this->out(sprintf('%s RG %.2f w %s S', self::rgb($bordo), $lw, $p));
    }
    public function linea(float $x1, float $y1, float $x2, float $y2, array $col = [200, 208, 214], float $lw = 0.5): void
    {
        $this->out(sprintf('%s RG %.2f w %.2f %.2f m %.2f %.2f l S', self::rgb($col), $lw, $x1, self::H - $y1, $x2, self::H - $y2));
    }
    /** Testo su più righe dentro una larghezza; restituisce l'altezza usata. */
    public function aCapo(string $s, float $w, float $size): array
    {
        $righe = [];
        foreach (preg_split('/\R/', $s) as $par) {
            $cur = '';
            foreach (preg_split('/\s+/', trim($par)) as $p) {
                $prova = $cur === '' ? $p : "$cur $p";
                if ($this->larghezza($prova, $size) <= $w || $cur === '') $cur = $prova; else { $righe[] = $cur; $cur = $p; }
            }
            $righe[] = $cur;
        }
        return $righe;
    }
    public function paragrafo(string $s, float $size = 9, bool $b = false, array $col = [30, 41, 50], float $x = 0, float $w = 0): void
    {
        $x = $x ?: $this->m; $w = $w ?: self::W - 2 * $this->m;
        foreach ($this->aCapo($s, $w, $size) as $r) { $this->spazio($size + 3); $this->testo($x, $this->y, $r, $size, $b, $col); $this->y += $size + 3; }
    }
    /**
     * Tabella: $col = [[titolo, larghezza, 'L'|'R'|'C'], ...]; $righe = [[cella, ...] | ['_tipo'=>'sub'|'tot', 'celle'=>[...]]]
     */
    public function tabella(array $col, array $righe, float $size = 8.2, ?array $testata = [46, 82, 104]): void
    {
        $x0 = $this->m; $rh = $size + 6;
        $head = function () use ($col, $x0, $rh, $size, $testata) {
            if (!$testata) return;
            $x = $x0; $tot = array_sum(array_column($col, 1));
            $this->rett($x0, $this->y, $tot, $rh, $testata);
            foreach ($col as [$t, $w, $al]) { $this->testo($x + 3, $this->y + 3, $t, $size, true, [255, 255, 255], $al, $w - 6); $x += $w; }
            $this->y += $rh;
        };
        $this->spazio($rh * 2); $head();
        $tot = array_sum(array_column($col, 1)); $alt = false;
        foreach ($righe as $r) {
            $tipo = is_array($r) && isset($r['_tipo']) ? $r['_tipo'] : ''; $celle = $tipo ? $r['celle'] : $r;
            if (!empty($r['_span'])) {   // una sola cella su tutta la larghezza
                $ll = $this->aCapo((string)$celle[0], $tot - 6, $size); $h = $rh + (count($ll) - 1) * ($size + 2);
                if ($this->y + $h > self::H - $this->m - 16) { $this->nuovaPagina(); $head(); }
                $this->rett($x0, $this->y, $tot, $h, $tipo === 'tot' ? [244, 236, 214] : [232, 238, 244]);
                foreach ($ll as $k => $l) $this->testo($x0 + 3, $this->y + 3 + $k * ($size + 2), $l, $size, true);
                $this->y += $h; $this->linea($x0, $this->y, $x0 + $tot, $this->y, [222, 228, 232], 0.4); continue;
            }
            // altezza della riga (testi lunghi a capo nella prima colonna)
            $linee = []; $maxL = 1;
            foreach ($col as $i => [$t, $w, $al]) { $linee[$i] = $this->aCapo((string)($celle[$i] ?? ''), $w - 6, $size); $maxL = max($maxL, count($linee[$i])); }
            $h = $rh + ($maxL - 1) * ($size + 2);
            if ($this->y + $h > self::H - $this->m - 16) { $this->nuovaPagina(); $head(); }
            if ($tipo === 'sub') $this->rett($x0, $this->y, $tot, $h, [232, 238, 244]);
            elseif ($tipo === 'tot') $this->rett($x0, $this->y, $tot, $h, [244, 236, 214]);
            elseif ($alt) $this->rett($x0, $this->y, $tot, $h, [247, 249, 250]);
            $alt = !$alt;
            $x = $x0;
            foreach ($col as $i => [$t, $w, $al]) {
                foreach ($linee[$i] as $k => $l) $this->testo($x + 3, $this->y + 3 + $k * ($size + 2), $l, $size, $tipo !== '' || ($i === 0 && !empty($r['_b0'])), [30, 41, 50], $al, $w - 6);
                $x += $w;
            }
            $this->y += $h;
            $this->linea($x0, $this->y, $x0 + $tot, $this->y, [222, 228, 232], 0.4);
        }
        $this->y += 4;
    }
    public function jpeg(string $file, float $x, float $y, float $w): float
    {
        $info = @getimagesize($file);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) return 0;
        $k = 'I' . (count($this->img) + 1);
        $this->img[$k] = ['dati' => file_get_contents($file), 'w' => $info[0], 'h' => $info[1], 'cs' => ($info['channels'] ?? 3) === 4 ? 'DeviceCMYK' : (($info['channels'] ?? 3) === 1 ? 'DeviceGray' : 'DeviceRGB')];
        $h = $w * $info[1] / $info[0];
        $this->out(sprintf('q %.2f 0 0 %.2f %.2f %.2f cm /%s Do Q', $w, $h, $x, self::H - $y - $h, $k));
        return $h;
    }
    public function output(): string
    {
        $n = count($this->pagine);
        foreach ($this->pagine as $i => &$c) {   // piè di pagina
            $f = $this->piede . ($this->piede !== '' ? '   ·   ' : '') . 'Pagina ' . ($i + 1) . ' di ' . $n;
            $c .= sprintf("BT /F1 7.5 Tf 0.45 0.5 0.55 rg %.2f %.2f Td (%s) Tj ET\n", $this->m, 18, self::enc($f));
        }
        unset($c);
        $o = []; $add = function (string $s) use (&$o) { $o[] = $s; return count($o); };
        $cat = $add(''); $pages = $add('');
        $f1 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $f2 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $xo = '';
        foreach ($this->img as $k => $im) { $id = $add("<< /Type /XObject /Subtype /Image /Width {$im['w']} /Height {$im['h']} /ColorSpace /{$im['cs']} /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($im['dati']) . " >>\nstream\n{$im['dati']}\nendstream"); $xo .= "/$k $id 0 R "; }
        $kids = [];
        foreach ($this->pagine as $c) {
            $z = gzcompress($c);
            $s = $add('<< /Length ' . strlen($z) . " /Filter /FlateDecode >>\nstream\n$z\nendstream");
            $kids[] = $add("<< /Type /Page /Parent $pages 0 R /MediaBox [0 0 " . self::W . ' ' . self::H . "] /Contents $s 0 R /Resources << /Font << /F1 $f1 0 R /F2 $f2 0 R >>" . ($xo ? " /XObject << $xo>>" : '') . ' >> >>');
        }
        $o[$cat - 1] = "<< /Type /Catalog /Pages $pages 0 R >>";
        $o[$pages - 1] = '<< /Type /Pages /Kids [' . implode(' ', array_map(fn($k) => "$k 0 R", $kids)) . '] /Count ' . count($kids) . ' >>';
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
        foreach ($o as $i => $s) { $off[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n$s\nendobj\n"; }
        $x = strlen($pdf);
        $pdf .= "xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n";
        foreach ($off as $v) $pdf .= sprintf("%010d 00000 n \n", $v);
        return $pdf . "trailer\n<< /Size " . (count($o) + 1) . " /Root $cat 0 R >>\nstartxref\n$x\n%%EOF";
    }
}
