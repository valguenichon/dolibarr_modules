<?php
// SPDX-License-Identifier: GPL-3.0-or-later
if (!defined('DOL_DOCUMENT_ROOT')) exit;

// Keep the v1 signed TTC totals intact. Detail amounts are unsigned cents.
function bcb_install_vat($db, $engine)
{
    $table = MAIN_DB_PREFIX.'bank_category_vat';
    return $db->query("CREATE TABLE IF NOT EXISTS $table (
        lineid integer NOT NULL PRIMARY KEY, revision varchar(32) NOT NULL, detail text NOT NULL)".$engine)
        && $db->query("SELECT lineid,revision,detail FROM $table WHERE 1=0");
}

function bcb_vat_details($db, $ids, $lock)
{
    $sql = 'SELECT lineid,revision,detail FROM '.MAIN_DB_PREFIX.'bank_category_vat WHERE lineid IN ('
        .implode(',',array_map('intval',$ids)).') ORDER BY lineid'.($lock?' FOR UPDATE':'');
    $res = bcb_query($db,$sql);
    $out = [];
    while ($r = $db->fetch_object($res)) $out[(int)$r->lineid] = [$r->revision,$r->detail];
    return $out;
}

// Distribute each rate's tax independently. Highest fractional remainders win ties in entry order.
function bcb_vat_compute($detail, $labels)
{
    $lines = $detail['lines'] ?? null;
    $overrides = $detail['overrides'] ?? null;
    if (!is_array($lines) || !$lines || count($lines)>250 || !is_array($overrides)
        || array_keys($lines)!==range(0,count($lines)-1)) throw new RuntimeException('Détail HT invalide.');
    $groups = $seen = $taxes = $totals = [];
    $grand = 0;
    foreach ($lines as $i=>$line) {
        if (!is_array($line) || array_keys($line)!==[0,1,2] || !is_int($line[0]) || !isset($labels[$line[0]])
            || !is_int($line[1]) || $line[1]<=0 || !in_array($line[2],[0,210,550,1000,2000],true)
            || isset($seen[$line[0]][$line[2]])) throw new RuntimeException('Vérifiez les catégories, les bases HT et les taux.');
        [$cat,$net,$rate] = $line;
        // Bound the products used by the integer remainder calculation on 64-bit PHP.
        if (PHP_INT_SIZE<8 || $net>5000000000-$grand) throw new RuntimeException('Montant hors limite pour la saisie HT.');
        $grand += $net;
        $groups[$rate][$i] = $net;
        $seen[$cat][$rate] = true;
    }
    if (array_diff_key($overrides,$groups)) throw new RuntimeException('Taux sans base HT.');
    foreach ($groups as $rate=>$bases) {
        $base = array_sum($bases);
        $expected = intdiv($base*$rate+5000,10000);
        $tax = array_key_exists($rate,$overrides) ? $overrides[$rate] : $expected;
        if (!is_int($tax) || $tax<0 || (!$rate && $tax) || abs($tax-$expected)>count($bases)) {
            throw new RuntimeException('Vérifiez le total de TVA du taux '.($rate/100).' %.');
        }
        $left = $tax;
        $remainders = [];
        foreach ($bases as $i=>$net) {
            $taxes[$i] = intdiv($net*$tax,$base);
            $remainders[$i] = ($net*$tax)%$base;
            $left -= $taxes[$i];
        }
        uksort($remainders,static function($a,$b) use ($remainders) {
            return ($remainders[$b]<=>$remainders[$a]) ?: ($a<=>$b);
        });
        foreach (array_keys($remainders) as $i) {
            if (!$left) break;
            $taxes[$i]++;
            $left--;
        }
    }
    foreach ($lines as $i=>list($cat,$net)) $totals[$cat] = ($totals[$cat]??0)+$net+$taxes[$i];
    ksort($totals,SORT_NUMERIC);
    ksort($taxes,SORT_NUMERIC);
    ksort($overrides,SORT_NUMERIC);
    return [$totals,['lines'=>$lines,'overrides'=>$overrides,'taxes'=>$taxes]];
}
