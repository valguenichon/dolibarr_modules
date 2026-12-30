<?php
/* Statistiques Bancaires - fonctions de calcul et d'affichage. SPDX-License-Identifier: GPL-3.0-or-later */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

/** Échapper toute donnée affichée dans du HTML/SVG. */
function bsm_h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Formater une somme entière de centimes selon le style français. */
function bsm_money($cents, $currency)
{
    return number_format(((int) $cents) / 100, 2, ',', ' ').' '.bsm_h($currency);
}

/**
 * Partager exactement des centimes sur les catégories d'une ligne, sans inflation des totaux.
 * Le reliquat des divisions est réparti de manière stable (ordre croissant d'identifiant).
 * @param int $cents Somme positive ou nulle en centimes
 * @param array $keys Identifiants de catégories normalisés, un seul élément « non_classe » si aucune catégorie.
 * @return array<string,int>
 */
function bsm_split_cents($cents, $keys)
{
    $cents = max(0, (int) $cents);
    $keys = array_values(array_unique(array_map('strval', $keys)));
    if (!$keys) {
        $keys = array('non_classe');
    }
    sort($keys, SORT_STRING);
    $n = count($keys);
    $base = intdiv($cents, $n);
    $remain = $cents % $n;
    $result = array();
    foreach ($keys as $key) {
        $result[$key] = $base + ($remain-- > 0 ? 1 : 0);
    }
    return $result;
}

/** Constituer et mettre à jour les agrégats à partir d'une ligne bancaire unique. */
function bsm_add_transaction(&$summary, $line, $catlabels, $excluded = array())
{
    $amount = (float) $line['amount'];
    if (abs($amount) < 0.00000001) {
        return;
    }
    $cents = (int) round(abs($amount) * 100);
    if ($cents <= 0) {
        return;
    }
    $month = (int) substr($line['date'], 5, 2);
    if ($month < 1 || $month > 12) {
        return;
    }
    $side = $amount > 0 ? 'in' : 'out';
    $ids = array_keys($line['categories']);
    // Répartir avant filtrage pour ne pas transférer la part exclue aux autres catégories.
    $parts = array_diff_key(bsm_split_cents($cents, $ids), $excluded);
    if (!$parts) return;
    $retained = array_sum($parts);
    $summary[$side] += $retained;
    $summary['monthly'][$month][$side] += $retained;
    $summary['count']++;
    if (!$ids) $summary['uncategorized_count']++;
    if (count($ids) > 1) $summary['multitag_count']++;
    foreach ($parts as $id => $part) {
        if (!isset($summary['categories'][$id])) {
            $summary['categories'][$id] = array(
                'label' => $id === 'non_classe' ? 'Non classé' : (isset($catlabels[$id]) ? $catlabels[$id] : 'Catégorie #'.$id),
                'in' => 0, 'out' => 0, 'count' => 0,
            );
        }
        $summary['categories'][$id][$side] += $part;
        $summary['categories'][$id]['count']++;
    }
}

/**
 * Agréger une écriture, et conserver seulement la page demandée des lignes non classées.
 * La sélection utilise EXACTEMENT les mêmes contrôles que les totaux : pas d'écart
 * entre le nombre « Non classé » et les lignes proposées à la catégorisation.
 */
function bsm_register_transaction(&$summary, $line, $catlabels, &$uncategorizedRows, $offset, $limit, $excluded = array())
{
    $previousUncategorized = $summary['uncategorized_count'];
    bsm_add_transaction($summary, $line, $catlabels, $excluded);
    if ((int) $limit > 0 && $summary['uncategorized_count'] > $previousUncategorized) {
        $currentIndex = $summary['uncategorized_count'] - 1;
        if ($currentIndex >= (int) $offset && $currentIndex < (int) $offset + (int) $limit) {
            $uncategorizedRows[] = $line;
        }
    }
}

/** Date lisible pour l'écran détaillé. */
function bsm_fr_date($date)
{
    $date = (string) $date;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m)) {
        return $m[3].'/'.$m[2].'/'.$m[1];
    }
    return $date;
}

/** Préparer 12 mois et les totaux (en centimes). */
function bsm_empty_summary()
{
    $summary = array('in' => 0, 'out' => 0, 'count' => 0, 'multitag_count' => 0, 'uncategorized_count' => 0, 'monthly' => array(), 'categories' => array());
    for ($i = 1; $i <= 12; $i++) {
        $summary['monthly'][$i] = array('in' => 0, 'out' => 0);
    }
    return $summary;
}

/** Trier les catégories selon le montant d'un côté, sans altérer les données. */
function bsm_top_categories($categories, $side)
{
    $rows = array();
    foreach ($categories as $id => $data) {
        if ($data[$side] > 0) {
            $data['id'] = (string) $id;
            $rows[] = $data;
        }
    }
    usort($rows, function ($a, $b) use ($side) {
        if ($a[$side] === $b[$side]) {
            return strcmp($a['label'], $b['label']);
        }
        return ($a[$side] > $b[$side]) ? -1 : 1;
    });
    return $rows;
}

/** SVG accessible : aucun script, aucune ressource hébergée ailleurs. */
function bsm_donut($rows, $side, $currency, $uncategorizedUrl = '', $palette = array())
{
    $total = 0;
    foreach ($rows as $row) {
        $total += $row[$side];
    }
    if (!$total) {
        echo '<p class="bsm-empty">Aucune opération pour cette période.</p>';
        return;
    }
    $colors = array('#326bb3', '#77aa2f', '#c36b2b', '#9655a6', '#009b95', '#d65771', '#827447', '#567c9d', '#bc5090', '#678344');
    $circ = 2 * M_PI * 54;
    $offset = 0.0;
    echo '<div class="bsm-donut-layout"><svg class="bsm-donut" viewBox="0 0 140 140" role="img" aria-label="Répartition par catégorie">';
    echo '<circle cx="70" cy="70" r="54" fill="none" stroke="#dce2e7" stroke-width="24"/>';
    foreach ($rows as $i => $row) {
        $len = $circ * $row[$side] / $total;
        $color = isset($palette[(string) $row['id']]) ? $palette[(string) $row['id']] : $colors[$i % count($colors)];
        printf('<circle cx="70" cy="70" r="54" fill="none" stroke="%s" stroke-width="24" stroke-dasharray="%.5f %.5f" stroke-dashoffset="%.5f" transform="rotate(-90 70 70)"><title>%s : %s</title></circle>',
            bsm_h($color), $len, $circ - $len, -$offset, bsm_h($row['label']), bsm_h(bsm_money($row[$side], $currency)));
        $offset += $len;
    }
    echo '<circle cx="70" cy="70" r="35" fill="var(--bsm-card-bg, #fff)"/>';
    echo '<text x="70" y="66" text-anchor="middle" class="bsm-svg-label">TOTAL</text>';
    echo '<text x="70" y="82" text-anchor="middle" class="bsm-svg-total">'.bsm_h(number_format($total / 100, 0, ',', ' ')).'</text>';
    echo '</svg><div class="bsm-legend">';
    foreach ($rows as $i => $row) {
        $percent = 100 * $row[$side] / $total;
        $displayLabel = bsm_h($row['label']);
        if (isset($row['id']) && $row['id'] === 'non_classe' && $uncategorizedUrl !== '') {
            $displayLabel = '<a href="'.bsm_h($uncategorizedUrl).'">'.$displayLabel.'</a>';
        }
        echo '<div class="bsm-legend-entry"><span class="bsm-dot" style="background:'.bsm_h(isset($palette[(string) $row['id']]) ? $palette[(string) $row['id']] : $colors[$i % count($colors)]).'">' . '</span><span class="bsm-legend-name">'.$displayLabel.'</span><strong>'.bsm_h(bsm_money($row[$side], $currency)).'</strong><span class="bsm-muted">'.number_format($percent, 1, ',', ' ').'%</span></div>';
    }
    echo '</div></div>';
}

/** Valeurs d'une catégorie absente d'une des deux années. */
function bsm_zero_category($label = '')
{
    return array('label' => (string) $label, 'in' => 0, 'out' => 0, 'count' => 0);
}

/** Union des catégories, triée une seule fois, pour tableau et export cohérents. */
function bsm_combined_categories($primary, $compared = null)
{
    $first = $primary['categories'];
    $second = $compared !== null ? $compared['categories'] : array();
    $keys = array_unique(array_merge(array_keys($first), array_keys($second)));
    $rows = array();
    foreach ($keys as $id) {
        $label = isset($first[$id]) ? $first[$id]['label'] : $second[$id]['label'];
        $rows[] = array(
            'id' => (string) $id,
            'label' => $label,
            'primary' => isset($first[$id]) ? $first[$id] : bsm_zero_category($label),
            'compared' => isset($second[$id]) ? $second[$id] : bsm_zero_category($label),
        );
    }
    usort($rows, function ($a, $b) {
        $cmp = strcasecmp($a['label'], $b['label']);
        return $cmp ? $cmp : strcmp($a['id'], $b['id']);
    });
    return $rows;
}

/** Préserver les précautions contre les formules des tableurs dans l'export CSV. */
function bsm_csv_label($value)
{
    $value = (string) $value;
    return preg_match('/^[\s\x00-\x1f]*[=+@\-]/u', $value) ? "'".$value : $value;
}

/** CSV : valeurs décimales indépendantes de la locale, sans symbole monétaire. */
function bsm_csv_number($cents)
{
    return number_format(((int) $cents) / 100, 2, '.', '');
}

function bsm_metric_value($summary, $key, $currency)
{
    if ($key === 'count') return (string) ((int) $summary['count']);
    if ($key === 'balance') return bsm_money($summary['in'] - $summary['out'], $currency);
    return bsm_money($summary[$key], $currency);
}

/** Écart de solde = année principale moins année de comparaison. */
function bsm_delta($cents, $currency)
{
    $n = (int) $cents;
    $cls = $n > 0 ? 'bsm-delta-plus' : ($n < 0 ? 'bsm-delta-minus' : '');
    return '<span class="'.bsm_h($cls).'">'.($n > 0 ? '+' : ($n < 0 ? '−' : '')).bsm_money(abs($n), $currency).'</span>';
}

/**
 * Attribuer une couleur stable aux mêmes catégories entre les deux diagrammes
 * d'une même famille (recettes ou dépenses), indépendamment du tri annuel.
 */
function bsm_comparison_palette($primaryRows, $comparedRows, $side)
{
    $totals = array();
    foreach (array($primaryRows, $comparedRows) as $set) {
        foreach ($set as $row) {
            $key = (string) $row['id'];
            if (!isset($totals[$key])) $totals[$key] = array('amount' => 0, 'label' => $row['label']);
            $totals[$key]['amount'] += (int) $row[$side];
        }
    }
    uasort($totals, function ($a, $b) {
        if ($a['amount'] === $b['amount']) return strcasecmp($a['label'], $b['label']);
        return $a['amount'] > $b['amount'] ? -1 : 1;
    });
    $colors = array('#326bb3', '#77aa2f', '#c36b2b', '#9655a6', '#009b95', '#d65771', '#827447', '#567c9d', '#bc5090', '#678344', '#6067b4', '#6f9a55');
    $palette = array();
    $idx = 0;
    foreach ($totals as $key => $_row) {
        $palette[(string) $key] = $colors[$idx % count($colors)];
        $idx++;
    }
    return $palette;
}
