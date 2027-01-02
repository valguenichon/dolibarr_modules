<?php
/*
 * BankBulkCategory — classification page for uncategorized or multi-category bank transactions.
 * Individual category selectors and optional bulk prefill, with one page confirmation.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
$res = 0;
if (!$res && file_exists(__DIR__.'/../main.inc.php')) $res = @include __DIR__.'/../main.inc.php';
if (!$res && file_exists(__DIR__.'/../../main.inc.php')) $res = @include __DIR__.'/../../main.inc.php';
if (!$res && file_exists(__DIR__.'/../../../main.inc.php')) $res = @include __DIR__.'/../../../main.inc.php';
if (!$res) die('Impossible de charger Dolibarr.');

if (!isModEnabled('bankbulkcategory') || !isModEnabled('bank') || !isModEnabled('category')
    || !$user->hasRight('banque', 'modifier') || !$user->hasRight('categorie', 'lire')) {
    accessforbidden();
}

$langs->loadLangs(array('banks', 'categories', 'bankbulkcategory@bankbulkcategory'));
$endpoint = dol_buildpath('/bankbulkcategory/uncategorized.php', 1);
$perPage = 50;
$maxAssignments = $perPage;
$action = GETPOST('action', 'aZ09');
$year = GETPOSTINT('year');
$account = GETPOSTINT('account');
$page = GETPOSTINT('page');
if ($year < 1900 || $year > 2100) $year = 0;
if ($account < 0) $account = 0;
if ($page < 0) $page = 0;

/** Limit bank accounts to accessible entities. */
function bcb_uc_accounts($db)
{
    $sql = 'SELECT ba.rowid, ba.ref, ba.label FROM '.MAIN_DB_PREFIX.'bank_account ba';
    $sql .= ' WHERE ba.entity IN ('.getEntity('bank_account').') ORDER BY ba.ref';
    $res = $db->query($sql);
    if (!$res) return false;
    $rows = array();
    while ($row = $db->fetch_object($res)) $rows[(int) $row->rowid] = $row;
    return $rows;
}

require_once __DIR__.'/categories.lib.php';
$views = bcb_views();
$view = GETPOST('view','alpha');
if (!isset($views[$view])) $view = 'review';
$protectedView = in_array($view,['complete','invalid'],true);
$replace = $view !== 'none';

/** Build same filter for list, count and page-selection verification. */
function bcb_uc_where($db, $year, $account, $view)
{
    $sql = ' WHERE ba.rowid = b.fk_account';
    $sql .= ' AND ba.entity IN ('.getEntity('bank_account').')';
    if ($view !== null) $sql .= ' AND '.bcb_filter($view);
    if ($account > 0) $sql .= ' AND b.fk_account = '.((int) $account);
    if ($year > 0) {
        $sql .= " AND b.dateo >= '".$db->escape(sprintf('%04d-01-01', $year))."'";
        $sql .= " AND b.dateo < '".$db->escape(sprintf('%04d-01-01', $year + 1))."'";
    }
    return $sql;
}

/** Count each bank line once per filter, before pagination. */
function bcb_uc_counts($db, $year, $account, $views)
{
    $columns = [];
    foreach ($views as $key=>$name) {
        $columns[] = 'COUNT(CASE WHEN '.bcb_filter($key).' THEN 1 END) AS n_'.$key;
    }
    $sql = 'SELECT '.implode(', ', $columns).' FROM '.MAIN_DB_PREFIX.'bank b, '.MAIN_DB_PREFIX.'bank_account ba'
        .bcb_uc_where($db, $year, $account, null);
    $res = $db->query($sql);
    return $res ? $db->fetch_object($res) : false;
}

/** Page of uncategorized or multi-category bank lines; each line is returned at most once. */
function bcb_uc_list($db, $year, $account, $view, $page, $perPage)
{
    $sql = 'SELECT b.rowid, b.dateo, b.label, b.amount, ba.ref AS accountref, CASE WHEN '.bcb_filter('protected').' THEN 1 ELSE 0 END AS locked_row';
    $sql .= ' FROM '.MAIN_DB_PREFIX.'bank b, '.MAIN_DB_PREFIX.'bank_account ba';
    $sql .= bcb_uc_where($db, $year, $account, $view);
    $sql .= ' ORDER BY b.dateo DESC, b.rowid DESC';
    $sql .= $db->plimit($perPage, $page * $perPage);
    $res = $db->query($sql);
    if (!$res) return false;
    $rows = array();
    while ($row = $db->fetch_object($res)) $rows[(int) $row->rowid] = $row;
    return $rows;
}

function bcb_uc_url($endpoint, $year, $account, $view, $page)
{
    return $endpoint.'?'.http_build_query(array('view' => $view, 'year' => $year, 'account' => $account, 'page' => $page), '', '&', PHP_QUERY_RFC3986);
}
function bcb_uc_html($value)
{
    return dol_escape_htmltag((string) $value);
}

$error = '';
$accounts = bcb_uc_accounts($db);
$categories = bcb_categories($db);
if ($accounts === false || $categories === false) $error = 'Impossible de lire les comptes ou catégories bancaires.';
if (!$error && $account && !isset($accounts[$account])) $error = 'Compte bancaire inaccessible ou inexistant.';
$preview = array();
$pending = null;

if (!$error && !$protectedView && $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'preview') {
    // Only accept rows that are currently visible on this exact filtered page.
    $visible = bcb_uc_list($db, $year, $account, $view, $page, $perPage);
    $raw = GETPOST('assign', 'array');
    if (!is_array($raw)) $raw = array();
    $assignments = array();
    if ($visible === false) {
        $error = 'Impossible de vérifier les écritures affichées.';
    } else {
        foreach ($raw as $rawId => $rawCategory) {
            $idString = (string) $rawId;
            if (!ctype_digit($idString) || (int) $idString < 1) { $error = 'Sélection invalide.'; break; }
            $id = (int) $idString;
            if (!is_scalar($rawCategory) || !preg_match('/^[0-9]+$/D', (string) $rawCategory)) {
                $error = 'Catégorie sélectionnée invalide.'; break;
            }
            $cat = (int) $rawCategory;
            if ($cat === 0) continue; // Unassigned rows are unchanged.
            if (!isset($visible[$id]) || !empty($visible[$id]->locked_row) || !isset($categories[$cat])) {
                $error = 'Écriture ou catégorie invalide pour cette page.'; break;
            }
            $assignments[$id] = $cat;
        }
    }
    if (!$error && count($assignments) < 1) $error = 'Choisissez une catégorie pour au moins une écriture.';
    if (!$error && count($assignments) > $maxAssignments) $error = 'Trop d’écritures sélectionnées.';
    if (!$error) {
        // Recheck against live database before displaying confirmation.
        $preview = array_intersect_key($visible, $assignments);
        $before = bcb_links($db, array_keys($assignments));
        if ($before === false || ($view === 'none' && array_filter($before))
            || ($view === 'multiple' && array_filter($before, static function ($links) { return count($links)<2; }))) {
            $error = 'Certaines écritures ont été modifiées ou catégorisées entre-temps. Actualisez la page.';
        } else {
            $pending = array(
                'key' => bin2hex(random_bytes(16)),
                'assignments' => $assignments, 'before' => $before, 'mode' => $replace ? 'replace' : 'add',
                'view' => $view, 'year' => $year, 'account' => $account, 'page' => $page,
                'expires' => time() + 900,
            );
            $error = bcb_review_batch($db,$pending,$categories);
            if (!$error && ($view === 'missing' || $view === 'review')) {
                foreach ($before as $id=>$list) {
                    if (($view==='missing' || count($list)===1) && empty($pending['missing'][$id])) {
                        $error = 'Catégories modifiées depuis la sélection. Actualisez la page.';
                        break;
                    }
                }
            }
            if (!$error) $_SESSION['bcb_uc_pending'] = $pending;
        }
    }
} elseif (!$error && $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'apply') {
    $pending = isset($_SESSION['bcb_uc_pending']) && is_array($_SESSION['bcb_uc_pending']) ? $_SESSION['bcb_uc_pending'] : null;
    $key = GETPOST('batchkey', 'alpha');
    if (!isset($pending['before']) || empty($pending['key']) || !hash_equals($pending['key'], $key) || $pending['expires'] < time()) {
        $error = 'Confirmation expirée. Recommencez depuis la liste.';
    } else {
        // Use the original filters stored in the session, not user-provided posted IDs/categories.
        $year = (int) $pending['year'];
        $account = (int) $pending['account'];
        $page = (int) $pending['page'];
        unset($_SESSION['bcb_uc_pending']);
        $view = $pending['view'];
        $error = bcb_save($db, $pending, $changed);
        if (!$error) {
            setEventMessages($changed.' écriture(s) catégorisée(s).', null, 'mesgs');
            header('Location: '.bcb_uc_url($endpoint, $year, $account, $view, $page));
            exit;
        }

    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = 'Action non reconnue.';
}

llxHeader('', 'Catégories à vérifier');
print load_fiche_titre('Catégories à vérifier', '', 'category');
print bcb_split_assets();
if (!$protectedView) print '<p class="opacitymedium">Choisissez une catégorie ligne par ligne, ou cochez plusieurs écritures pour leur appliquer un choix commun. Vérifiez ensuite toutes les affectations de la page avant leur enregistrement. Les lignes laissées sur « — Ne rien modifier — » restent inchangées.</p>';
print '<p><a href="'.bcb_uc_html(DOL_URL_ROOT.'/compta/bank/bankentries_list.php'). '">Retour à la liste des écritures</a></p>';
if ($replace && !$protectedView) print '<div class="warning">Pour chaque ligne modifiée, seule la catégorie choisie sera conservée. Les autres associations seront supprimées après confirmation.</div>';
if ($error) {
    print '<div class="error">'.bcb_uc_html($error).'</div>';
}

if ($pending && $action === 'preview' && !$error) {
    print bcb_batch_notice($pending);
    print '<div class="info">Vous allez affecter une catégorie à <strong>'.count($preview).'</strong> écriture(s). Toutes les modifications seront validées ensemble. Les montants, les dates et les autres écritures restent inchangés.</div>';
    print '<div class="div-table-responsive"><table class="liste centpercent">';
    print '<tr class="liste_titre"><th>Réf.</th><th>Date</th><th>Libellé</th><th>Compte</th><th class="right">Montant</th><th>Avant</th><th>Après</th></tr>';
    foreach ($preview as $id => $line) {
        $categoryid = (int) $pending['assignments'][$id];
        print '<tr class="oddeven">';
        print '<td>'.((int) $id).'</td>';
        print '<td>'.dol_print_date($db->jdate($line->dateo), 'day').'</td>';
        print '<td>'.bcb_uc_html($line->label).'</td>';
        print '<td>'.bcb_uc_html($line->accountref).'</td>';
        print '<td class="right">'.price($line->amount).'</td>';
        print '<td>'.bcb_names($before[$id], $categories, $pending['missing'][$id]??[]).'</td><td><strong>'.bcb_uc_html($categories[$categoryid]).'</strong></td></tr>';
    }
    print '</table></div>';
    print '<div class="center" style="display:flex;gap:15px;justify-content:center;margin:20px 0">';
    print '<a class="butActionDelete" href="'.bcb_uc_html(bcb_uc_url($endpoint, $year, $account, $view, $page)).'">Annuler</a>';
    print '<form method="POST" action="'.bcb_uc_html($endpoint).'">';
    print '<input type="hidden" name="token" value="'.bcb_uc_html(newToken()).'">';
    print '<input type="hidden" name="action" value="apply">';
    print '<input type="hidden" name="batchkey" value="'.bcb_uc_html($pending['key']).'">';
    print '<input class="button" type="submit" value="'.($replace ? 'Confirmer les remplacements' : 'Confirmer les affectations').'">';
    print '</form></div>';
} elseif (!$error || $action === 'preview') {
    if ($accounts !== false && $categories !== false && (!$account || isset($accounts[$account]))) {
        $counts = bcb_uc_counts($db, $year, $account, $views);
        print '<form method="GET" action="'.bcb_uc_html($endpoint).'" class="formfilter">';
        print '<div class="divsearchfield" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">';
        print '<label for="bcb-view">Écritures</label><select name="view" id="bcb-view" class="flat">';
        foreach ($views as $key=>$name) print '<option value="'.$key.'"'.($view===$key?' selected':'').'>'.$name.($counts ? ' ('.(int)$counts->{'n_'.$key}.')' : '').'</option>';
        print '</select>';
        print '<label for="bcb-uc-year">Année :</label>';
        print '<input class="flat width75" id="bcb-uc-year" type="number" min="1900" max="2100" name="year" placeholder="Toutes" value="'.($year ? $year : '').'">';
        print '<label for="bcb-uc-account">Compte :</label>';
        print '<select class="flat minwidth200" id="bcb-uc-account" name="account"><option value="0">Tous les comptes</option>';
        foreach ($accounts as $a) {
            print '<option value="'.((int) $a->rowid).'"'.($account === (int) $a->rowid ? ' selected' : '').'>'.bcb_uc_html($a->ref.(!empty($a->label) ? ' — '.$a->label : '')).'</option>';
        }
        print '</select> <input type="submit" class="button" value="Filtrer">';
        print '</div></form>';
        if (!$counts) {
            print '<div class="error">Impossible de compter les écritures.</div>';
        } else {
            $total = (int) $counts->{'n_'.$view};
            $lastPage = max(0, (int) ceil($total / $perPage) - 1);
            if ($page > $lastPage) $page = $lastPage;
            $rows = bcb_uc_list($db, $year, $account, $view, $page, $perPage);
            $current = $rows === false ? false : bcb_links($db, array_keys($rows));
            try {
                $missingIds = $current === false ? [] : bcb_missing_ids($db,$current,$categories);
            } catch (Throwable $e) {
                $current = false;
            }
            if ($current === false) {
                print '<div class="error">Impossible de charger la liste des écritures.</div>';
            } else {
                print '<p><strong>'.$total.'</strong> écriture(s) — affichage de '.($total ? ($page * $perPage + 1) : 0).' à '.min($total, ($page + 1) * $perPage).'.</p>';
                if (!$categories) print '<div class="warning">Aucune catégorie pour les écritures bancaires n’est disponible. Créez-en une dans Dolibarr avant de procéder.</div>';
                if (!$rows) {
                    print '<p class="opacitymedium">Aucune écriture pour les filtres sélectionnés.</p>';
                } else {
                    $protectedView = $protectedView || !array_filter($rows,static function($r){ return !$r->locked_row; });
                    print '<form method="POST" action="'.bcb_uc_html($endpoint).'" id="bcb-uc-form">';
                    print '<input type="hidden" name="token" value="'.bcb_uc_html(newToken()).'">';
                    print '<input type="hidden" name="action" value="preview">';
                    print '<input type="hidden" name="view" value="'.$view.'">';
                    print '<input type="hidden" name="year" value="'.$year.'">';
                    print '<input type="hidden" name="account" value="'.$account.'">';
                    print '<input type="hidden" name="page" value="'.$page.'">';
                    // The bulk selector only pre-fills the per-row controls client-side.
                    // The existing preview/apply workflow remains the single server-side write path.
                    print '<div id="bcb-uc-bulk-toolbar" style="display:none;align-items:center;gap:10px;flex-wrap:wrap;margin:12px 0" class="divsearchfield" role="group" aria-label="Affectation groupée">';
                    print '<strong>Catégorisation groupée</strong>';
                    print '<span id="bcb-uc-bulk-count" aria-live="polite">0 écriture sélectionnée</span>';
                    print '<label for="bcb-uc-bulk-category">Catégorie :</label>';
                    print '<select class="flat minwidth200" id="bcb-uc-bulk-category"><option value="0">— Choisir une catégorie —</option>';
                    foreach ($categories as $categoryId => $label) {
                        print '<option value="'.((int) $categoryId).'">'.bcb_uc_html($label).'</option>';
                    }
                    print '</select>';
                    print '<button type="button" class="button" id="bcb-uc-bulk-apply" disabled>Appliquer à la sélection</button>';
                    print '<span class="opacitymedium">Prépare les choix sans enregistrer : confirmation commune en bas de page.</span>';
                    print '</div>';
                    print '<div id="bcb-uc-bulk-feedback" role="status" aria-live="polite" class="opacitymedium" style="margin:8px 0;display:none"></div>';
                    print '<div class="div-table-responsive"><table class="tagtable liste centpercent">';
                    if ($protectedView) print '<tr class="liste_titre"><th></th><th>Réf.</th><th>Date</th><th>Libellé</th><th>Compte</th><th class="right">Dépense</th><th class="right">Recette</th><th>Catégories actuelles</th><th>Ventilation</th></tr>';
                    else print '<tr class="liste_titre"><th class="center nowrap"><input type="checkbox" id="bcb-uc-select-all" aria-label="Sélectionner toutes les écritures de cette page" title="Tout sélectionner sur cette page"></th><th>Réf.</th><th>Date</th><th>Libellé</th><th>Compte</th><th class="right">Dépense</th><th class="right">Recette</th><th>Catégories actuelles</th><th>Catégorie finale</th></tr>';
                    foreach ($rows as $id => $row) {
                        $editurl = DOL_URL_ROOT.'/compta/bank/line.php?rowid='.$id;
                        print '<tr class="oddeven bcb-uc-row">';
                        $locked = $protectedView || $row->locked_row;
                        if ($locked) print '<td></td>';
                        else print '<td class="center"><input type="checkbox" class="bcb-uc-checkbox" data-line-id="'.$id.'" aria-label="Sélectionner l’écriture '.$id.'"></td>';
                        print '<td class="nowrap"><a href="'.bcb_uc_html($editurl).'" target="_blank" rel="noopener noreferrer">'.$id.'</a></td>';
                        print '<td class="nowrap">'.dol_print_date($db->jdate($row->dateo), 'day').'</td>';
                        print '<td>'.bcb_uc_html($row->label).'</td>';
                        print '<td>'.bcb_uc_html($row->accountref).'</td>';
                        print '<td class="right nowrap">'.($row->amount < 0 ? price(-$row->amount) : '').'</td>';
                        print '<td class="right nowrap">'.($row->amount > 0 ? price($row->amount) : '').'</td>';
                        print '<td>'.bcb_names($current[$id], $categories, $missingIds).'</td>';
                        print '<td><button type="button" class="bcb-open" data-split-id="'.$id.'">Ventiler…</button> ';
                        if ($locked) {
                            print '</td></tr>';
                            continue;
                        }
                        print '<select class="flat minwidth200 bcb-uc-select" name="assign['.$id.']" aria-label="Catégorie pour l’écriture '.$id.'">';
                        print '<option value="0">— Ne rien modifier —</option>';
                        foreach ($categories as $categoryId => $label) {
                            print '<option value="'.$categoryId.'">'.bcb_uc_html($label).'</option>';
                        }
                        print '</select></td></tr>';
                    }
                    print '</table></div>';
                    if (!$protectedView) {
                        print '<div style="margin-top:18px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">';
                        print '<button type="submit" class="button" id="bcb-uc-submit"'.(!$categories ? ' disabled' : '').'>Vérifier les affectations de cette page</button>';
                        print '<span class="opacitymedium" id="bcb-uc-selected" role="status" aria-live="polite">0 écriture à catégoriser</span>';
                        print '</div>';
                    }
                    print '</form>';
                    print '<script nonce="'.bcb_uc_html(getNonce()).'" src="'.bcb_uc_html(dol_buildpath('/bankbulkcategory/js/uncategorized.js', 1)).'"></script>';
                }
                if ($total > $perPage) {
                    print '<div style="display:flex;gap:16px;margin:18px 0;align-items:center">';
                    if ($page > 0) print '<a href="'.bcb_uc_html(bcb_uc_url($endpoint, $year, $account, $view, $page - 1)).'">← Page précédente</a>';
                    print 'Page '.($page + 1).' / '.($lastPage + 1);
                    if ($page < $lastPage) print '<a href="'.bcb_uc_html(bcb_uc_url($endpoint, $year, $account, $view, $page + 1)).'">Page suivante →</a>';
                    print '</div>';
                }
            }
        }
    }
}
llxFooter();
$db->close();
