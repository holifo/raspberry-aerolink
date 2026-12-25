<?php
# The aircraft drawings (webpanel/Lib/Silhouette.php): php scripts/dev/test_silhouette.php
require __DIR__ . '/../../webpanel/Lib/Silhouette.php';
use Lib\Silhouette;
$bad = 0;
function check($ok, $what) { global $bad; if (!$ok) { $bad++; echo "FAIL $what\n"; } }
function box($type) {
  preg_match_all('/(-?[\d.]+) (-?[\d.]+)/', Silhouette::path($type), $m);
  return array(min($m[1]), min($m[2]), max($m[1]), max($m[2]));
}
foreach (array('A320' => 'narrow', 'B738' => 'narrow', 'A21N' => 'narrow', 'B77W' => 'wide', 'A359' => 'wide', 'A388' => 'four', 'B744' => 'four', 'MD11' => 'four',
               'CRJ9' => 'rear', 'GLF5' => 'biz', 'AT76' => 'prop', 'DH8D' => 'prop', 'A400' => 'prop', 'C172' => 'light', 'DA42' => 'light', 'EC35' => 'heli',
               'R135' => 'four', 'P8' => 'narrow', 'A3ST' => 'wide', 'GA7C' => 'biz', 'DHC7' => 'prop', 'C421' => 'light', 'NH90' => 'heli') as $t => $k) {
  check(Silhouette::kind($t) === $k, "$t is $k, not " . var_export(Silhouette::kind($t), true));
}
foreach (array('', null, 'ZZZZ', '<b>', 'a320') as $t) {
  check(Silhouette::kind($t) === '' && Silhouette::path($t) === '', 'nothing is drawn for the unknown ' . var_export($t, true));
}
$n = 0;
foreach (Silhouette::types() as $t) {
  $n++;
  check(in_array(Silhouette::kind($t), Silhouette::KINDS, true), "$t has a kind the filter offers");
  check(preg_match('/^(M-?[\d.]+ -?[\d.]+(L-?[\d.]+ -?[\d.]+)+Z)+$/', Silhouette::path($t)) === 1, "$t draws");
  list($x0, $y0, $x1, $y1) = box($t);
  check($x0 >= 0 && $y0 >= 0 && $x1 <= 100 && $y1 <= 100, "$t stays in its square ($x0 $y0 $x1 $y1)");
  check(abs(($x0 + $x1) / 2 - 50) < 1, "$t is symmetrical");
}
check($n > 150, "$n types");
$len = function ($t) { $b = box($t); return $b[3] - $b[1]; };
check($len('A319') < $len('A320') && $len('A320') < $len('A321'), 'an A319 is shorter than an A320, and that shorter than an A321');
check($len('C172') < $len('A320') && $len('A320') < $len('A388'), 'bigger aircraft are drawn bigger');
echo $bad ? "$bad silhouette checks failed\n" : "silhouettes: $n types passed\n";
exit($bad ? 1 : 0);
