<?php
// carica solo le funzioni ep_ pure da elenchi.php
$src = file_get_contents('/home/claude/webapp/previsto/lib/elenchi.php');
$src = preg_replace('/^<\?php/', '', $src);
// estrai costanti e funzioni pure
preg_match_all('/^(const EP_[A-Z_]+ *=.*?;\s*$|function ep_(num|codice|um|analizza|righe_testo)\b.*?^\}|function ep_um.*$)/ms', $src, $m);
eval(implode("\n", $m[0]));
$out = [];
foreach (array_slice($argv,1) as $f) { $a = ep_analizza(ep_righe_testo(file_get_contents($f))); $out[basename($f,'.txt')] = $a; }
echo json_encode($out, JSON_UNESCAPED_UNICODE);
