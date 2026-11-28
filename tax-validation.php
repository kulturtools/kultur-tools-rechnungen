<?php
/** Invoice VAT preflight, shared by the XML export and the regression tests. */
if (!function_exists('ktr_tax_preflight')) {
function ktr_tax_preflight(array $rows): array {
    if (!$rows) throw new RuntimeException('Die Rechnung enthält keine Positionen.');
    $categories = ['19'=>['S',19], '7'=>['S',7], '0'=>['Z',0], 'small'=>['E',0], 'exempt'=>['E',0]];
    $groups = []; $totals = ['net'=>0.0, 'vat'=>0.0, 'gross'=>0.0];
    $hasSmall=false; $hasExempt=false;
    foreach ($rows as $i=>$row) {
        $rate=(string)($row['rate']??'');
        if (!isset($categories[$rate])) throw new RuntimeException('Unbekannte Steuerkategorie in Position '.($i+1));
        $qty=(float)($row['qty']??0); $price=(float)($row['price']??-1);
        if (!is_finite($qty) || !is_finite($price) || $qty<=0 || $price<0 || trim((string)($row['description']??''))==='') {
            throw new RuntimeException('Ungültige Position '.($i+1));
        }
        $net=array_key_exists('net_amount',$row)?(float)$row['net_amount']:round($qty*$price,2);
        if (!is_finite($net) || $net>999999999999.99) throw new RuntimeException('Positionsbetrag außerhalb des zulässigen Bereichs.');
        $vat=round($net*$categories[$rate][1]/100,2);
        $groups[$rate]['net']=round(($groups[$rate]['net']??0)+$net,2);
        $groups[$rate]['vat']=round(($groups[$rate]['vat']??0)+$vat,2);
        $totals['net']=round($totals['net']+$net,2);
        $totals['vat']=round($totals['vat']+$vat,2);
        $hasSmall=$hasSmall||$rate==='small'; $hasExempt=$hasExempt||$rate==='exempt';
    }
    if ($hasSmall && (isset($groups['19']) || isset($groups['7']))) throw new RuntimeException('§ 19 UStG kann im regulären Kleinunternehmerprofil nicht mit 7 % oder 19 % Umsatzsteuer für eigene Leistungen kombiniert werden. Sonderfälle benötigen eine gesonderte steuerliche Prüfung.');
    if ($hasSmall && isset($groups['0'])) throw new RuntimeException('§ 19 UStG zusammen mit 0 % erfordert einen nachgewiesenen Rechtsgrund für den Nullsteuersatz. Dieser kann derzeit nicht strukturiert erfasst werden.');
    $totals['gross']=round($totals['net']+$totals['vat'],2);
    return ['groups'=>$groups,'totals'=>$totals];
}
}
