<?php
/** Run with: php tests/tax-matrix.php (no WordPress installation required). */
require dirname(__DIR__).'/tax-validation.php';
function item(string $rate,float $price,float $qty=1): array { return ['description'=>'Testposition','rate'=>$rate,'price'=>$price,'qty'=>$qty]; }
$cases=[
 '19 Prozent'=>[[item('19',100)],119.00],
 '7 Prozent'=>[[item('7',100)],107.00],
 '0 Prozent'=>[[item('0',100)],100.00],
 'Kleinunternehmer'=>[[item('small',100)],100.00],
 'Steuerbefreit §4'=>[[item('exempt',100)],100.00],
 'Gemischt 19 und 7'=>[[item('19',100),item('7',100)],226.00],
 'Gemischt 19 und steuerbefreit'=>[[item('19',100),item('exempt',100)],219.00],
 'Gemischt 19 und 7 und steuerbefreit'=>[[item('19',100),item('7',100),item('exempt',100)],326.00],
 'Kleinunternehmer und §4'=>[[item('small',100),item('exempt',100)],200.00],
 'Positionsrundung'=>[[item('19',0.03,3)],0.11],
];
$errors=0;
foreach($cases as $label=>[$rows,$expected]) {
    $actual=ktr_tax_preflight($rows)['totals']['gross'];
    $ok=abs($actual-$expected)<0.001;
    echo ($ok?'PASS':'FAIL')." | $label | $actual | erwartet $expected\n";
    if(!$ok)$errors++;
}
foreach (['Kleinunternehmer plus 19 Prozent'=>[item('small',100),item('19',100)], 'Kleinunternehmer plus 7 Prozent'=>[item('small',100),item('7',100)], 'Kleinunternehmer plus 0 Prozent'=>[item('small',100),item('0',100)], 'Negative Menge'=>[item('19',100,-1)], 'Unbekannte Kategorie'=>[item('other',100)]] as $label=>$rows) {
    try {ktr_tax_preflight($rows);echo "FAIL | $label wurde akzeptiert\n";$errors++;}
    catch(RuntimeException $e){echo "PASS | $label wurde abgewiesen\n";}
}
exit($errors?1:0);
