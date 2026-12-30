<?php
/*
 * Statistiques Bancaires – affichage et export CSV des écritures par catégorie.
 * Données bancaires en lecture seule. Préférences personnelles facultatives.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

$res = 0;
if (!$res && file_exists(__DIR__.'/../main.inc.php')) $res = @include __DIR__.'/../main.inc.php';
if (!$res && file_exists(__DIR__.'/../../main.inc.php')) $res = @include __DIR__.'/../../main.inc.php';
if (!$res && file_exists(__DIR__.'/../../../main.inc.php')) $res = @include __DIR__.'/../../../main.inc.php';
if (!$res) die('Impossible de charger Dolibarr.');

require_once __DIR__.'/lib/bankstats.lib.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';

$langs->loadLangs(array('banks', 'categories', 'statistiquesbancaires@statistiquesbancaires'));

// Les données sont financières : exiger les droits natifs de consultation ET de catégories.
if (!$user->hasRight('banque', 'lire') || !$user->hasRight('categorie', 'lire')) {
    accessforbidden();
}

$year = (int) GETPOST('year', 'int');
$currentYear = (int) date('Y');
if (!$year) $year = $currentYear;
if ($year < 1990 || $year > 2100) $year = $currentYear;
// La seconde année n'est chargée que sur demande (aucune comparaison par défaut).
$compare = ((int) GETPOST('compare', 'int') === 1);
$compareYear = (int) GETPOST('compare_year', 'int');
$defaultCompareYear = $year > 1990 ? $year - 1 : $year + 1;
if ($compareYear < 1990 || $compareYear > 2100) $compareYear = $defaultCompareYear;
$sameYearAdjusted = $compare && ($compareYear === $year);
if ($compareYear === $year) $compareYear = $defaultCompareYear;
$accountId = (int) GETPOST('account', 'int');
$includeTransfers = ((int) GETPOST('transfers', 'int') === 1);
$export = GETPOST('export', 'alpha') === 'csv';
// La liste « Non classé » est consultable sans droit de modification bancaire.
$uncategorizedView = GETPOST('view', 'alpha') === 'uncategorized';
// La page de détail ne traite qu'une seule année, y compris lorsqu'on vient du comparatif.
if ($uncategorizedView) $compare = false;
$uncategorizedPage = max(1, min(100000, (int) GETPOST('page', 'int')));
$uncategorizedPageSize = 50;
$uncategorizedRows = array();
$uncategorizedOffset = ($uncategorizedPage - 1) * $uncategorizedPageSize;

// Tous les comptes ouverts/clos de l'entité courante; pas de lecture hors de l'entité.
$accountEntities = function_exists('getEntity') ? getEntity('bank_account') : (string) ((int) $conf->entity);
$sql = 'SELECT a.rowid, a.label, a.currency_code FROM '.MAIN_DB_PREFIX.'bank_account AS a';
$sql .= ' WHERE a.entity IN ('.$accountEntities.') ORDER BY a.label, a.rowid';
$resql = $db->query($sql);
if (!$resql) {
    dol_print_error($db);
    exit;
}
$accounts = array();
while ($obj = $db->fetch_object($resql)) {
    $accounts[(int) $obj->rowid] = array('label' => (string) $obj->label, 'currency' => strtoupper((string) $obj->currency_code) ?: $conf->currency);
}
if ($accountId !== 0 && !isset($accounts[$accountId])) {
    accessforbidden();
}
$currencyMap = array();
foreach ($accounts as $id => $acc) {
    if ($accountId === 0 || $accountId === $id) {
        $currencyMap[$acc['currency']] = 1;
    }
}
$currencies = array_keys($currencyMap);
$mixedCurrencies = count($currencies) > 1;
$currency = count($currencies) === 1 ? $currencies[0] : $conf->currency;

$summaries = array($year => bsm_empty_summary());
if ($compare) $summaries[$compareYear] = bsm_empty_summary();
$start = sprintf('%04d-01-01', $year);
$end = sprintf('%04d-01-01', $year + 1);
$compareStart = sprintf('%04d-01-01', $compareYear);
$compareEnd = sprintf('%04d-01-01', $compareYear + 1);

$categObj = new Categorie($db);
$catType = (int) $categObj->getMapId()[Categorie::TYPE_BANK_LINE];
$catEntities = getEntity('category');
$options = array('non_classe' => 'Non classé');
$result = $db->query('SELECT rowid, label FROM '.MAIN_DB_PREFIX.'categorie WHERE type = '.$catType
    .' AND entity IN ('.$catEntities.') ORDER BY label, rowid');
if (!$result) {
    dol_print_error($db);
    exit;
}
while ($cat = $db->fetch_object($result)) $options[(int) $cat->rowid] = $cat->label;

$prefKey = 'STATISTIQUESBANCAIRES_EXCLUSIONS';
$saved = array_intersect_key($options, array_flip(explode(',', (string) ($user->conf->$prefKey ?? ''))));
$excluded = $saved;
if (GETPOSTINT('filtered') === 1) {
    $values = GETPOST('exclude', 'array');
    $excluded = array_intersect_key($options, array_flip(array_filter((array) $values, 'is_scalar')));
}
$preferenceAction = $_SERVER['REQUEST_METHOD'] === 'POST' && !$export ? GETPOST('action', 'aZ09') : '';
if ($preferenceAction === 'restoreexclusions') $excluded = $saved;
if ($preferenceAction === 'saveexclusions' || $preferenceAction === 'clearexclusions') {
    if ($preferenceAction === 'clearexclusions') $excluded = array();
    require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
    $value = implode(',', array_keys($excluded));
    if (dol_set_user_param($db, $conf, $user, array($prefKey => $value)) > 0) {
        $saved = $excluded;
        setEventMessages($saved ? 'Exclusions mémorisées pour votre compte.' : 'Exclusions mémorisées effacées.', null, 'mesgs');
    } else {
        setEventMessages('Impossible de mémoriser les exclusions.', null, 'errors');
    }
}
$exclusionParams = array('filtered' => 1, 'exclude' => array_keys($excluded));

if (!$mixedCurrencies && count($accounts)) {
    $sql = 'SELECT b.rowid, COALESCE(b.dateo, b.datev) AS txdate, b.amount, b.label AS transaction_label, a.rowid AS account_id, a.label AS account_label, c.rowid AS category_id, c.label AS category_label';
    $sql .= ' FROM '.MAIN_DB_PREFIX.'bank AS b';
    $sql .= ' INNER JOIN '.MAIN_DB_PREFIX.'bank_account AS a ON a.rowid = b.fk_account';
    $sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'category_bankline AS cb ON cb.lineid = b.rowid';
    $sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'categorie AS c ON c.rowid = cb.fk_categ';
    $sql .= ' AND c.type = '.$catType.' AND c.entity IN ('.$catEntities.')';
    $sql .= " WHERE a.entity IN (".$accountEntities.")";
    if ($accountId) $sql .= ' AND a.rowid = '.((int) $accountId);
    $sql .= " AND ((COALESCE(b.dateo, b.datev) >= '".$db->escape($start)."'";
    $sql .= " AND COALESCE(b.dateo, b.datev) < '".$db->escape($end)."')";
    if ($compare) {
        // Deux périodes bornées : aucune lecture des années intermédiaires.
        $sql .= " OR (COALESCE(b.dateo, b.datev) >= '".$db->escape($compareStart)."'";
        $sql .= " AND COALESCE(b.dateo, b.datev) < '".$db->escape($compareEnd)."')";
    }
    $sql .= ')';
    if (!$includeTransfers) {
        $sql .= ' AND NOT EXISTS (SELECT 1 FROM '.MAIN_DB_PREFIX."bank_url AS bu WHERE bu.fk_bank = b.rowid AND bu.type = 'banktransfert')";
    }
    // Le tri inverse par date permet de paginer les écritures non classées sans requête supplémentaire.
    $sql .= ' ORDER BY txdate DESC, b.rowid DESC, c.rowid';
    $resql = $db->query($sql);
    if (!$resql) {
        dol_print_error($db);
        exit;
    }
    $line = null;
    $catlabels = array();
    while ($obj = $db->fetch_object($resql)) {
        $id = (int) $obj->rowid;
        if ($line !== null && $id !== $line['id']) {
            $lineYear = (int) substr($line['date'], 0, 4);
            if (isset($summaries[$lineYear])) {
                bsm_register_transaction($summaries[$lineYear], $line, $catlabels, $uncategorizedRows, ($uncategorizedView && $lineYear === $year) ? $uncategorizedOffset : 0, ($uncategorizedView && $lineYear === $year) ? $uncategorizedPageSize : 0, $excluded);
            }
            $line = null;
        }
        if ($line === null) {
            $line = array(
                'id' => $id,
                'date' => (string) $obj->txdate,
                'amount' => (float) $obj->amount,
                'label' => (string) $obj->transaction_label,
                'account_id' => (int) $obj->account_id,
                'account_label' => (string) $obj->account_label,
                'categories' => array(),
            );
        }
        if (!empty($obj->category_id)) {
            $catId = (string) ((int) $obj->category_id);
            $line['categories'][$catId] = true;
            $catlabels[$catId] = (string) $obj->category_label;
        }
    }
    if ($line !== null) {
        $lineYear = (int) substr($line['date'], 0, 4);
        if (isset($summaries[$lineYear])) {
            bsm_register_transaction($summaries[$lineYear], $line, $catlabels, $uncategorizedRows, ($uncategorizedView && $lineYear === $year) ? $uncategorizedOffset : 0, ($uncategorizedView && $lineYear === $year) ? $uncategorizedPageSize : 0, $excluded);
        }
    }
}
$summary = $summaries[$year];
$compareSummary = $compare ? $summaries[$compareYear] : null;

// CSV déclenché par demande explicite; même périmètre et mêmes droits que l'écran.
if ($export && !$mixedCurrencies) {
    $filename = 'statistiques-bancaires-'.$year.($compare ? '-vs-'.$compareYear : '').($accountId ? '-compte-'.$accountId : '').'.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Cache-Control: no-store, private');
    $stream = fopen('php://output', 'w');
    fwrite($stream, "\xEF\xBB\xBF");
    if ($compare) {
        fputcsv($stream, array('Catégorie', 'Recettes '.$year.' ('.$currency.')', 'Dépenses '.$year.' ('.$currency.')', 'Solde '.$year.' ('.$currency.')', 'Écritures '.$year,
            'Recettes '.$compareYear.' ('.$currency.')', 'Dépenses '.$compareYear.' ('.$currency.')', 'Solde '.$compareYear.' ('.$currency.')', 'Écritures '.$compareYear,
            'Écart de solde ('.$year.' - '.$compareYear.') ('.$currency.')'), ';');
    } else {
        fputcsv($stream, array('Catégorie', 'Recettes ('.$currency.')', 'Dépenses ('.$currency.')', 'Solde ('.$currency.')', "Nombre d'écritures liées"), ';');
    }
    $rows = bsm_combined_categories($summary, $compareSummary);
    foreach ($rows as $item) {
        $safeLabel = bsm_csv_label($item['label']);
        $a = $item['primary'];
        $csvRow = array($safeLabel, bsm_csv_number($a['in']), bsm_csv_number($a['out']), bsm_csv_number($a['in'] - $a['out']), $a['count']);
        if ($compare) {
            $b = $item['compared'];
            array_push($csvRow, bsm_csv_number($b['in']), bsm_csv_number($b['out']), bsm_csv_number($b['in'] - $b['out']), $b['count'],
                bsm_csv_number(($a['in'] - $a['out']) - ($b['in'] - $b['out'])));
        }
        fputcsv($stream, $csvRow, ';');
    }
    $csvTotal = array('TOTAL', bsm_csv_number($summary['in']), bsm_csv_number($summary['out']), bsm_csv_number($summary['in'] - $summary['out']), $summary['count']);
    if ($compare) {
        array_push($csvTotal, bsm_csv_number($compareSummary['in']), bsm_csv_number($compareSummary['out']), bsm_csv_number($compareSummary['in'] - $compareSummary['out']), $compareSummary['count'],
            bsm_csv_number(($summary['in'] - $summary['out']) - ($compareSummary['in'] - $compareSummary['out'])));
    }
    fputcsv($stream, $csvTotal, ';');
    fclose($stream);
    exit;
}

$title = 'Statistiques bancaires';
llxHeader('', $title);
$linkCss = dol_buildpath('/statistiquesbancaires/css/bankstats.css', 1);
echo '<link rel="stylesheet" href="'.bsm_h($linkCss.'?v=0.4.1').'">';
echo load_fiche_titre($title, '', 'chart-bar');
echo '<div class="bsm-wrapper">';

if ($mixedCurrencies) {
    echo '<div class="bsm-warning">Les comptes sélectionnés utilisent plusieurs devises ('.bsm_h(implode(', ', $currencies)).'). Pour éviter une addition incorrecte, sélectionne un seul compte bancaire.</div>';
}

$baseUrl = dol_buildpath('/statistiquesbancaires/index.php', 1);
$filterParams = $exclusionParams + array('year' => $year, 'account' => $accountId, 'transfers' => $includeTransfers ? 1 : 0, 'mainmenu' => 'accountancy', 'leftmenu' => 'sb_statistics');
if ($compare) {
    $filterParams['compare'] = 1;
    $filterParams['compare_year'] = $compareYear;
}
// Les accès « Non classé » pointent vers leur année respective et désactivent la comparaison.
$singleYearParams = function ($targetYear) use ($accountId, $includeTransfers, $exclusionParams) {
    return $exclusionParams + array('year' => (int) $targetYear, 'account' => $accountId, 'transfers' => $includeTransfers ? 1 : 0, 'mainmenu' => 'accountancy', 'leftmenu' => 'sb_statistics');
};
$uncategorizedUrl = $baseUrl.'?'.http_build_query($singleYearParams($year) + array('view' => 'uncategorized')).'#ecritures-non-classees';
$compareUncategorizedUrl = $compare ? $baseUrl.'?'.http_build_query($singleYearParams($compareYear) + array('view' => 'uncategorized')).'#ecritures-non-classees' : '';
$dashboardUrl = $baseUrl.'?'.http_build_query($filterParams);
echo '<form action="'.bsm_h($baseUrl).'" method="post" class="bsm-filters">';
echo '<input type="hidden" name="token" value="'.bsm_h(newToken()).'"><input type="hidden" name="filtered" value="1">';
echo '<input type="hidden" name="mainmenu" value="accountancy">';
echo '<input type="hidden" name="leftmenu" value="sb_statistics">';
if ($uncategorizedView) echo '<input type="hidden" name="view" value="uncategorized">';
echo '<label>Année <select name="year">';
$firstYear = min(2015, $year, $compareYear);
$lastYear = max($currentYear + 1, $year, $compareYear);
for ($y = $lastYear; $y >= $firstYear; $y--) {
    echo '<option value="'.$y.'"'.($y === $year ? ' selected' : '').'>'.$y.'</option>';
}
echo '</select></label>';
echo '<label>Compte <select name="account"><option value="0">Tous les comptes</option>';
foreach ($accounts as $id => $acc) {
    echo '<option value="'.$id.'"'.($id === $accountId ? ' selected' : '').'>'.bsm_h($acc['label'].' ('.$acc['currency'].')').'</option>';
}
echo '</select></label>';
echo '<label class="bsm-check bsm-compare-switch"><input type="checkbox" id="bsm-compare" name="compare" value="1"'.($compare ? ' checked' : '').'> Comparer avec</label>';
echo '<label class="bsm-compare-year" id="bsm-compare-year"'.(!$compare ? ' hidden' : '').'>Année comparée <select name="compare_year" id="bsm-compare-select">';
for ($y = $lastYear; $y >= $firstYear; $y--) {
    echo '<option value="'.$y.'"'.($y === $compareYear ? ' selected' : '').'>'.$y.'</option>';
}
echo '</select></label>';
echo '<label class="bsm-check"><input type="checkbox" name="transfers" value="1"'.($includeTransfers ? ' checked' : '').'> Inclure les virements internes</label>';
echo '<button type="submit" hidden aria-hidden="true"></button><noscript><button type="submit" class="button">Actualiser</button></noscript>';
echo '<input type="hidden" name="panelopen" value="1">';
echo '<input type="hidden" name="choiceoffset" value="'.max(0, (int) GETPOSTINT('choiceoffset')).'">';
if (!$mixedCurrencies) {
    // Bouton du même formulaire : exporter les filtres courants, sans risque d'URL obsolète.
    echo '<button class="button bsm-download" type="submit" name="export" value="csv">Exporter le CSV</button>';
}
echo '<details class="bsm-exclusions"'.(GETPOSTINT('panelopen') ? ' open' : '').'><summary>Catégories à exclure ('.count($excluded).')</summary>';
echo '<p>Cochez les catégories à retirer des deux années et du CSV. Pour une écriture répartie, seule la part exclue est retirée.</p>';
echo '<div class="bsm-choices">';
foreach ($options as $key => $label) {
    echo '<label><input type="checkbox" name="exclude[]" value="'.bsm_h($key).'"'.(isset($excluded[$key]) ? ' checked' : '').'> '.bsm_h($label).'</label>';
}
echo '</div><div class="bsm-actions">';
echo '<button type="submit" class="button" name="action" value="restoreexclusions">Revenir aux exclusions mémorisées</button>';
echo '<button type="submit" class="button" name="action" value="saveexclusions">Mémoriser pour mon compte</button>';
echo '<button type="submit" class="button" name="action" value="clearexclusions">Réinitialisation totale des exclusions</button>';
echo '</div><p>Les filtres s’appliquent automatiquement. La réinitialisation totale efface aussi les exclusions mémorisées pour votre compte.</p></details>';
echo '</form>';
if ($excluded || $saved) {
    echo '<p class="bsm-warning"><strong>Exclusions '.($excluded === $saved ? 'mémorisées' : 'temporaires').' :</strong> '
        .($excluded ? bsm_h(implode(', ', $excluded)) : 'aucune').'.';
    if ($excluded !== $saved) {
        $restore = array_diff_key($filterParams, $exclusionParams);
        echo ' <a href="'.bsm_h($baseUrl.'?'.http_build_query($restore)).'">Rétablir mes préférences</a>';
    }
    echo '</p>';
}
if ($sameYearAdjusted && !$uncategorizedView) echo '<p class="bsm-warning">La comparaison nécessite deux années différentes. L’année comparée a été réglée sur '.(int) $compareYear.'.</p>';
echo '<script nonce="'.bsm_h(getNonce()).'">';
echo <<<'JS'
(function () {
    'use strict';
    const form = document.querySelector('.bsm-wrapper .bsm-filters');
    const panel = form.querySelector('details');
    const choices = panel.querySelector('.bsm-choices');
    const compare = form.elements.compare;
    const year = form.elements.compare_year;
    let timer;
    function toggleYear() {
        year.disabled = !compare.checked;
        year.parentElement.hidden = year.disabled;
    }
    function rememberPanel() {
        clearTimeout(timer);
        form.elements.panelopen.value = panel.open ? '1' : '0';
        form.elements.choiceoffset.value = Math.round(choices.scrollTop);
    }
    toggleYear();
    choices.scrollTop = Number(form.elements.choiceoffset.value);
    form.addEventListener('submit', rememberPanel);
    function scheduleRefresh(event) {
        if (!event.target.matches('select, input[type="checkbox"]')) return;
        toggleYear();
        clearTimeout(timer);
        timer = setTimeout(function () {
            rememberPanel();
            form.submit();
        }, 350);
    }
    if (window.jQuery) window.jQuery(form).on('change', scheduleRefresh);
    else form.addEventListener('change', scheduleRefresh);
})();
JS;
echo '</script>';

if (!$mixedCurrencies) {
    if ($uncategorizedView) {
        echo '<section class="bsm-card bsm-uncategorized" id="ecritures-non-classees">';
        echo '<div class="bsm-heading-row"><h2>Écritures non classées — '.(int) $summary['uncategorized_count'].'</h2><a href="'.bsm_h($dashboardUrl).'">Retour au tableau de bord</a></div>';
        echo '<p class="bsm-uncategorized-help">Ces écritures n’ont aucune catégorie bancaire reconnue. Ouvre la fiche d’une écriture dans un nouvel onglet pour lui attribuer une catégorie dans Dolibarr, puis actualise cette liste.</p>';
        if (!$user->hasRight('banque', 'modifier')) {
            echo '<p class="bsm-warning">Ton profil peut consulter les écritures mais ne possède pas le droit de les modifier. Demande à un administrateur le droit Banque/Caisse : modifier.</p>';
        }
        if ($summary['uncategorized_count'] === 0) {
            echo '<p class="bsm-empty">Aucune écriture non classée pour les filtres sélectionnés.</p>';
        } else {
            echo '<div class="bsm-table-scroller"><table class="noborder centpercent bsm-uncategorized-table"><thead><tr class="liste_titre"><th>Date</th><th>Libellé</th><th>Compte</th><th class="right">Recettes</th><th class="right">Dépenses</th><th class="center">Fiche</th></tr></thead><tbody>';
            foreach ($uncategorizedRows as $bankLine) {
                $detailUrl = DOL_URL_ROOT.'/compta/bank/line.php?rowid='.(int) $bankLine['id'];
                $amountCents = (int) round(abs($bankLine['amount']) * 100);
                $date = bsm_fr_date($bankLine['date']);
                echo '<tr class="oddeven">';
                echo '<td class="nowraponall">'.bsm_h($date).'</td>';
                echo '<td>'.bsm_h($bankLine['label'] !== '' ? $bankLine['label'] : 'Écriture #'.$bankLine['id']).'</td>';
                echo '<td>'.bsm_h($bankLine['account_label']).'</td>';
                echo '<td class="right">'.($bankLine['amount'] > 0 ? bsm_money($amountCents, $currency) : '—').'</td>';
                echo '<td class="right">'.($bankLine['amount'] < 0 ? bsm_money($amountCents, $currency) : '—').'</td>';
                echo '<td class="center"><a class="bsm-action-link" target="_blank" rel="noopener noreferrer" href="'.bsm_h($detailUrl).'">'.($user->hasRight('banque', 'modifier') ? 'Attribuer une catégorie' : 'Consulter').'</a></td>';
                echo '</tr>';
            }
            if (!$uncategorizedRows) echo '<tr><td colspan="6" class="center bsm-empty">Aucune écriture à cette page. Retourne à la première page.</td></tr>';
            echo '</tbody></table></div>';
            $totalUncategorizedPages = (int) ceil($summary['uncategorized_count'] / $uncategorizedPageSize);
            if ($totalUncategorizedPages > 1) {
                echo '<nav class="bsm-pages" aria-label="Pagination des écritures non classées">';
                echo '<span>Page '.(int) $uncategorizedPage.' sur '.$totalUncategorizedPages.'</span>';
                if ($uncategorizedPage > 1) {
                    $prevUrl = $baseUrl.'?'.http_build_query($filterParams + array('view' => 'uncategorized', 'page' => $uncategorizedPage - 1)).'#ecritures-non-classees';
                    echo '<a href="'.bsm_h($prevUrl).'">Précédente</a>';
                }
                if ($uncategorizedPage < $totalUncategorizedPages) {
                    $nextUrl = $baseUrl.'?'.http_build_query($filterParams + array('view' => 'uncategorized', 'page' => $uncategorizedPage + 1)).'#ecritures-non-classees';
                    echo '<a href="'.bsm_h($nextUrl).'">Suivante</a>';
                }
                echo '</nav>';
            }
        }
        echo '<div class="bsm-uncategorized-footer"><a class="button" href="'.bsm_h($baseUrl.'?'.http_build_query($filterParams + array('view' => 'uncategorized'))).'#ecritures-non-classees">Actualiser la liste</a></div>';
        echo '</section>';
    }

    // Synthèse : la première année conserve la hiérarchie visuelle, la seconde est facultative.
    echo '<section class="bsm-metrics">';
    $metricDefs = array(
        array('Recettes', 'in', 'bsm-in'),
        array('Dépenses', 'out', 'bsm-out'),
        array('Solde des mouvements', 'balance', ''),
        array('Écritures retenues', 'count', ''),
    );
    foreach ($metricDefs as $metric) {
        list($label, $key, $class) = $metric;
        $primaryValue = bsm_metric_value($summary, $key, $currency);
        echo '<div class="bsm-metric"><span>'.bsm_h($label).'</span>';
        if ($compare) {
            echo '<div class="bsm-metric-line"><b class="bsm-year-label">'.$year.'</b><strong class="'.bsm_h($class).'">'.$primaryValue.'</strong></div>';
            echo '<div class="bsm-metric-line bsm-metric-secondary"><b class="bsm-year-label">'.$compareYear.'</b><strong>'.bsm_metric_value($compareSummary, $key, $currency).'</strong></div>';
        } else {
            echo '<strong class="'.bsm_h($class).'">'.$primaryValue.'</strong>';
        }
        echo '</div>';
    }
    echo '</section>';
    if ($summary['uncategorized_count'] > 0 || ($compare && $compareSummary['uncategorized_count'] > 0)) {
        echo '<p class="bsm-uncategorized-cta">';
        if ($summary['uncategorized_count'] > 0) {
            echo '<a href="'.bsm_h($uncategorizedUrl).'">'.$year.' : voir les '.(int) $summary['uncategorized_count'].' écritures non classées</a>';
        }
        if ($compare && $compareSummary['uncategorized_count'] > 0) {
            echo ' <a href="'.bsm_h($compareUncategorizedUrl).'">'.$compareYear.' : voir les '.(int) $compareSummary['uncategorized_count'].' écritures non classées</a>';
        }
        echo '</p>';
    }

    if ($compare) {
        // Un anneau par année, jamais de fusion entre les diagrammes circulaires.
        foreach (array('out' => 'Dépenses par catégorie', 'in' => 'Recettes par catégorie') as $side => $heading) {
            $primaryRows = bsm_top_categories($summary['categories'], $side);
            $secondaryRows = bsm_top_categories($compareSummary['categories'], $side);
            $palette = bsm_comparison_palette($primaryRows, $secondaryRows, $side);
            echo '<section class="bsm-card"><h2>'.bsm_h($heading).'</h2><div class="bsm-comparison-donuts">';
            echo '<div class="bsm-year-donut"><h3>'.$year.'</h3>';
            bsm_donut($primaryRows, $side, $currency, $uncategorizedUrl, $palette);
            echo '</div><div class="bsm-year-donut"><h3>'.$compareYear.'</h3>';
            bsm_donut($secondaryRows, $side, $currency, $compareUncategorizedUrl, $palette);
            echo '</div></div></section>';
        }
    } else {
        // La mise en page d'une seule année reste celle de la v0.2.2.
        echo '<div class="bsm-grid">';
        echo '<section class="bsm-card"><h2>Dépenses par catégorie</h2>';
        bsm_donut(bsm_top_categories($summary['categories'], 'out'), 'out', $currency, $uncategorizedUrl);
        echo '</section><section class="bsm-card"><h2>Recettes par catégorie</h2>';
        bsm_donut(bsm_top_categories($summary['categories'], 'in'), 'in', $currency, $uncategorizedUrl);
        echo '</section></div>';
    }

    // Graphique mensuel :
    // - une seule année : barres côte à côte (recettes / dépenses) pour chaque mois ;
    // - comparaison : deux barres empilées côte à côte (une par année), recettes à la base et dépenses au-dessus.
    echo '<section class="bsm-card"><h2>Évolution mensuelle</h2>';
    $labels = array(1=>'Jan',2=>'Fév',3=>'Mar',4=>'Avr',5=>'Mai',6=>'Juin',7=>'Juil',8=>'Aoû',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Déc');
    $max = 0;
    if ($compare) {
        foreach ($summary['monthly'] as $pair) $max = max($max, $pair['in'] + $pair['out']);
        foreach ($compareSummary['monthly'] as $pair) $max = max($max, $pair['in'] + $pair['out']);
    } else {
        foreach ($summary['monthly'] as $pair) $max = max($max, $pair['in'], $pair['out']);
    }
    echo '<div class="bsm-key"><span><i class="bsm-key-in"></i> Recettes'.($compare ? ' '.$year : '').'</span><span><i class="bsm-key-out"></i> Dépenses'.($compare ? ' '.$year : '').'</span>';
    if ($compare) echo '<span><i class="bsm-key-in-secondary"></i> Recettes '.$compareYear.'</span><span><i class="bsm-key-out-secondary"></i> Dépenses '.$compareYear.'</span>';
    echo '</div>';
    if ($compare) {
        echo '<div class="bsm-month-scroll"><div class="bsm-months bsm-months-stacked bsm-months-compare" role="group" aria-label="Barres empilées des recettes et dépenses mensuelles '.$year.' et '.$compareYear.'">';
        foreach ($summary['monthly'] as $m => $pair) {
            echo '<div class="bsm-month"><div class="bsm-bar-group">';
            $periods = array(array('year'=>$year, 'pair'=>$pair, 'secondary'=>false), array('year'=>$compareYear, 'pair'=>$compareSummary['monthly'][$m], 'secondary'=>true));
            foreach ($periods as $period) {
                $values = $period['pair'];
                $sum = $values['in'] + $values['out'];
                $height = $max > 0 ? round(100 * $sum / $max, 4) : 0;
                $inHeight = $sum > 0 ? round(100 * $values['in'] / $sum, 4) : 0;
                $outHeight = $sum > 0 ? 100 - $inHeight : 0;
                $suffix = $period['secondary'] ? '-secondary' : '';
                $yearOfPeriod = (int) $period['year'];
                $tooltip = bsm_h($labels[$m].' '.$yearOfPeriod.' — Recettes : '.bsm_money($values['in'], $currency).' ; Dépenses : '.bsm_money($values['out'], $currency));
                echo '<div class="bsm-stack-column"><div class="bsm-stack" style="height:'.$height.'%" role="img" aria-label="'.$tooltip.'" title="'.$tooltip.'">';
                echo '<div class="bsm-stack-segment bsm-bar-in'.$suffix.'" style="height:'.$inHeight.'%" title="Recettes '.$yearOfPeriod.' : '.bsm_h(bsm_money($values['in'], $currency)).'"></div>';
                echo '<div class="bsm-stack-segment bsm-bar-out'.$suffix.'" style="height:'.$outHeight.'%" title="Dépenses '.$yearOfPeriod.' : '.bsm_h(bsm_money($values['out'], $currency)).'"></div>';
                echo '</div><span class="bsm-stack-year">'.$yearOfPeriod.'</span></div>';
            }
            echo '</div><span>'.bsm_h($labels[$m]).'</span></div>';
        }
        echo '</div></div>';
    } else {
        echo '<div class="bsm-month-scroll"><div class="bsm-months" role="group" aria-label="Barres mensuelles des recettes et dépenses '.$year.'">';
        foreach ($summary['monthly'] as $m => $pair) {
            $inHeight = $max > 0 ? round(100 * $pair['in'] / $max, 4) : 0;
            $outHeight = $max > 0 ? round(100 * $pair['out'] / $max, 4) : 0;
            $inTooltip = bsm_h($labels[$m].' '.$year.' — Recettes : '.bsm_money($pair['in'], $currency));
            $outTooltip = bsm_h($labels[$m].' '.$year.' — Dépenses : '.bsm_money($pair['out'], $currency));
            echo '<div class="bsm-month"><div class="bsm-bar-group">';
            echo '<div class="bsm-bar bsm-bar-in" style="height:'.$inHeight.'%" role="img" aria-label="'.$inTooltip.'" title="'.$inTooltip.'"></div>';
            echo '<div class="bsm-bar bsm-bar-out" style="height:'.$outHeight.'%" role="img" aria-label="'.$outTooltip.'" title="'.$outTooltip.'"></div>';
            echo '</div><span>'.bsm_h($labels[$m]).'</span></div>';
        }
        echo '</div></div>';
    }
    echo '<details class="bsm-month-details"><summary>Afficher les montants mensuels</summary><div class="bsm-table-scroller"><table class="noborder centpercent"><thead><tr class="liste_titre"><th>Mois</th>';
    if ($compare) {
        echo '<th class="right">Recettes '.$year.'</th><th class="right">Dépenses '.$year.'</th><th class="right">Solde '.$year.'</th>';
        echo '<th class="right">Recettes '.$compareYear.'</th><th class="right">Dépenses '.$compareYear.'</th><th class="right">Solde '.$compareYear.'</th><th class="right">Écart de solde</th>';
    } else {
        echo '<th class="right">Recettes</th><th class="right">Dépenses</th><th class="right">Solde</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($summary['monthly'] as $m => $pair) {
        $net = $pair['in'] - $pair['out'];
        echo '<tr class="oddeven"><td>'.bsm_h($labels[$m]).'</td><td class="right">'.bsm_money($pair['in'], $currency).'</td><td class="right">'.bsm_money($pair['out'], $currency).'</td><td class="right">'.bsm_money($net, $currency).'</td>';
        if ($compare) {
            $other = $compareSummary['monthly'][$m];
            $otherNet = $other['in'] - $other['out'];
            echo '<td class="right">'.bsm_money($other['in'], $currency).'</td><td class="right">'.bsm_money($other['out'], $currency).'</td><td class="right">'.bsm_money($otherNet, $currency).'</td><td class="right">'.bsm_delta($net - $otherNet, $currency).'</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></details></section>';

    echo '<section class="bsm-card"><h2>Récapitulatif par catégorie</h2>';
    echo '<div class="bsm-table-scroller"><table class="noborder centpercent bsm-summary-table"><thead>';
    if ($compare) {
        echo '<tr class="liste_titre"><th rowspan="2">Catégorie</th><th colspan="4" class="center bsm-head-year">'.$year.'</th><th colspan="4" class="center bsm-head-year">'.$compareYear.'</th><th rowspan="2" class="right">Écart de solde</th></tr>';
        echo '<tr class="liste_titre"><th class="right">Recettes</th><th class="right">Dépenses</th><th class="right">Solde</th><th class="right">Écritures</th>';
        echo '<th class="right">Recettes</th><th class="right">Dépenses</th><th class="right">Solde</th><th class="right">Écritures</th></tr>';
    } else {
        echo '<tr class="liste_titre"><th>Catégorie</th><th class="right">Recettes</th><th class="right">Dépenses</th><th class="right">Solde</th><th class="right">Écritures associées</th></tr>';
    }
    echo '</thead><tbody>';
    $rows = bsm_combined_categories($summary, $compareSummary);
    foreach ($rows as $item) {
        $a = $item['primary'];
        $categoryName = bsm_h($item['label']);
        if ($item['id'] === 'non_classe') {
            if ($compare) {
                // En comparatif, chaque année mène à ses propres écritures non classées.
                $categoryName = '<span class="bsm-uncat-label">'.$categoryName.'</span> <span class="bsm-uncat-links">';
                if ($summary['uncategorized_count']) $categoryName .= '<a href="'.bsm_h($uncategorizedUrl).'" title="Voir les écritures non classées '.$year.'">'.$year.'</a>';
                if ($compareSummary['uncategorized_count']) $categoryName .= ' <a href="'.bsm_h($compareUncategorizedUrl).'" title="Voir les écritures non classées '.$compareYear.'">'.$compareYear.'</a>';
                $categoryName .= '</span>';
            } else {
                // Comportement historique conservé : le libellé reste cliquable.
                $categoryName = '<a href="'.bsm_h($uncategorizedUrl).'">'.$categoryName.'</a>';
            }
        }
        echo '<tr class="oddeven"><td>'.$categoryName.'</td><td class="right">'.bsm_money($a['in'], $currency).'</td><td class="right">'.bsm_money($a['out'], $currency).'</td><td class="right">'.bsm_money($a['in'] - $a['out'], $currency).'</td><td class="right">'.(int) $a['count'].'</td>';
        if ($compare) {
            $b = $item['compared'];
            echo '<td class="right">'.bsm_money($b['in'], $currency).'</td><td class="right">'.bsm_money($b['out'], $currency).'</td><td class="right">'.bsm_money($b['in'] - $b['out'], $currency).'</td><td class="right">'.(int) $b['count'].'</td>';
            echo '<td class="right">'.bsm_delta(($a['in'] - $a['out']) - ($b['in'] - $b['out']), $currency).'</td>';
        }
        echo '</tr>';
    }
    if (!$rows) echo '<tr><td colspan="'.($compare ? 10 : 5).'" class="center bsm-empty">Aucune écriture pour les filtres choisis.</td></tr>';
    echo '<tr class="bsm-total"><td>TOTAL</td><td class="right">'.bsm_money($summary['in'], $currency).'</td><td class="right">'.bsm_money($summary['out'], $currency).'</td><td class="right">'.bsm_money($summary['in']-$summary['out'], $currency).'</td><td class="right">'.(int) $summary['count'].'</td>';
    if ($compare) {
        echo '<td class="right">'.bsm_money($compareSummary['in'], $currency).'</td><td class="right">'.bsm_money($compareSummary['out'], $currency).'</td><td class="right">'.bsm_money($compareSummary['in']-$compareSummary['out'], $currency).'</td><td class="right">'.(int) $compareSummary['count'].'</td>';
        echo '<td class="right">'.bsm_delta(($summary['in']-$summary['out'])-($compareSummary['in']-$compareSummary['out']), $currency).'</td>';
    }
    echo '</tr></tbody></table></div></section>';
    echo '<p class="bsm-footnote">Base : écritures bancaires datées du 1er janvier au 31 décembre '.$year.($compare ? ' et '.$compareYear : '').' (date d’opération, sinon date de valeur). Recettes = montants positifs ; dépenses = montants négatifs. Virements internes '.($includeTransfers ? 'inclus' : 'exclus').' quand Dolibarr les identifie par « banktransfert ». Plusieurs catégories sur une écriture : son montant est réparti à parts égales entre les catégories, au centime près. Les écritures sans catégorie figurent dans « Non classé ». Ces chiffres constituent un tableau des flux bancaires, et non un compte de résultat comptable.</p>';
    if ($compare) echo '<p class="bsm-footnote">Comparaison : l’écart de solde correspond à '.$year.' moins '.$compareYear.' (une valeur positive indique un solde plus élevé).</p>';
    if ($summary['multitag_count'] || $summary['uncategorized_count'] || ($compare && ($compareSummary['multitag_count'] || $compareSummary['uncategorized_count']))) {
        echo '<p class="bsm-footnote">Contrôle : '.$year.' — '.((int) $summary['multitag_count']).' écriture(s) avec plusieurs catégories et '.((int) $summary['uncategorized_count']).' non classée(s).';
        if ($compare) echo ' '.$compareYear.' — '.((int) $compareSummary['multitag_count']).' avec plusieurs catégories et '.((int) $compareSummary['uncategorized_count']).' non classée(s).';
        echo '</p>';
    }

}

echo '</div>';
llxFooter();
$db->close();
