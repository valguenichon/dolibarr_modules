<?php
/*
 * Affichage d'une confirmation puis ajout ou remplacement d'une catégorie
 * aux écritures bancaires sélectionnées. Aucune modification des montants.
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

$langs->loadLangs(array('banks', 'categories'));
$action = GETPOST('action', 'aZ09');
$maxRows = 250;

/** URL de retour : exactement l'écran natif des écritures, sans redirection externe. */
function bcb_safe_return($input)
{
    $fallback = DOL_URL_ROOT.'/compta/bank/bankentries_list.php';
    if (!is_string($input) || strlen($input) > 4096 || preg_match('/[\x00-\x1f\x7f\\\\]/', $input)) return $fallback;
    $url = parse_url($input);
    if (!$url || isset($url['scheme']) || isset($url['host']) || isset($url['user']) || isset($url['fragment'])) return $fallback;
    if (($url['path'] ?? '') !== $fallback) return $fallback;
    // Aucune action destructive incluse dans l'URL de retour.
    $query = array();
    if (!empty($url['query'])) {
        parse_str($url['query'], $query);
        unset($query['action'], $query['token'], $query['massaction'], $query['confirm']);
    }
    return $fallback.(count($query) ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
}

require_once __DIR__.'/categories.lib.php';

/** Vérifie toutes les écritures, en respectant les entités des comptes bancaires. */
function bcb_lines($db, $ids)
{
    if (!count($ids)) return array();
    $sql = 'SELECT b.rowid, b.dateo, b.label, b.amount, ba.ref AS accountref';
    $sql .= ' FROM '.MAIN_DB_PREFIX.'bank AS b';
    $sql .= ' INNER JOIN '.MAIN_DB_PREFIX.'bank_account AS ba ON ba.rowid = b.fk_account';
    $sql .= ' WHERE ba.entity IN ('.getEntity('bank_account').')';
    $sql .= ' AND b.rowid IN ('.implode(',', array_map('intval', $ids)).')';
    $sql .= ' ORDER BY b.dateo ASC, b.rowid ASC';
    $r = $db->query($sql);
    if (!$r) return false;
    $rows = array();
    while ($row = $db->fetch_object($r)) $rows[(int) $row->rowid] = $row;
    return $rows;
}

$error = '';
$category = null;
$lines = array();
$mode = GETPOST('bcbmode', 'alpha') ?: 'add';
$back = DOL_URL_ROOT.'/compta/bank/bankentries_list.php';
$pending = null;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $error = 'Cette page accepte uniquement les demandes provenant de la liste des écritures.';
} elseif ($action === 'preview') {
    $raw = GETPOST('ids', 'array:int');
    if (!is_array($raw)) $raw = array();
    $ids = array_values(array_unique(array_filter(array_map('intval', $raw), function ($id) { return $id > 0; })));
    $categoryid = GETPOSTINT('categoryid');
    $back = bcb_safe_return(GETPOST('returnto', 'alpha'));
    if (!in_array($mode, array('add', 'replace'), true) || !count($ids) || count($ids) > $maxRows) {
        $error = 'Sélection invalide : choisissez entre 1 et '.$maxRows.' écritures sur la page affichée.';
    } else {
        $labels = bcb_categories($db);
        $lines = bcb_lines($db, $ids);
        $existing = bcb_links($db, $ids);
        try {
            $protected = bcb_splits($db,$ids);
        } catch (Throwable $e) {
            $protected = false;
        }
        if ($protected === false) $error = 'Vérifiez la réactivation de BankBulkCategory.';
        elseif (!isset($labels[$categoryid])) $error = 'Cette catégorie bancaire n’existe pas ou n’est pas accessible.';
        elseif ($lines === false || count($lines) !== count($ids)) $error = 'Certaines écritures sélectionnées n’existent plus ou ne sont pas accessibles.';
        elseif ($existing === false) $error = 'Impossible de vérifier les catégories déjà présentes.';
        else {
            $lines = array_diff_key($lines,$protected);
            $ids = array_keys($lines);
            if (!$ids) $error = 'Les écritures sélectionnées sont ventilées et protégées. Modifiez-les individuellement.';
            $nonce = bin2hex(random_bytes(16));
            $pending = array('key' => $nonce, 'assignments' => array_fill_keys($ids, $categoryid), 'mode' => $mode, 'before' => $existing, 'back' => $back, 'expires' => time() + 900);
            if (!$error) $error = bcb_review_batch($db,$pending,$labels);
            if (!$error) $_SESSION['bcb_pending'] = $pending;
        }
    }
} elseif ($action === 'apply') {
    $pending = (isset($_SESSION['bcb_pending']) && is_array($_SESSION['bcb_pending'])) ? $_SESSION['bcb_pending'] : null;
    $key = GETPOST('batchkey', 'alpha');
    if (!isset($pending['before']) || empty($pending['key']) || !hash_equals($pending['key'], $key) || $pending['expires'] < time()) {
        $error = 'La confirmation a expiré. Recommencez depuis la liste des écritures.';
    } else {
        unset($_SESSION['bcb_pending']);
        $back = bcb_safe_return($pending['back']);
        $error = bcb_save($db, $pending, $changed);
        if (!$error) {
            setEventMessages($changed.' écriture(s) modifiée(s), '.(count($pending['assignments']) - $changed).' déjà conformes.', null, 'mesgs');
            header('Location: '.$back);
            exit;
        }

    }
} else {
    $error = 'Action non reconnue.';
}

llxHeader('', 'Affecter une catégorie à plusieurs écritures');
print load_fiche_titre('Affecter une catégorie à plusieurs écritures', '', 'category');
if ($error !== '') {
    print '<div class="error">'.dol_escape_htmltag($error).'</div>';
    print '<div class="center" style="margin:20px"><a class="butAction" href="'.dol_escape_htmltag($back).'">Retour aux écritures</a></div>';
} elseif ($pending && $action === 'preview') {
    print bcb_batch_notice($pending);
    if ($protected) print '<div class="info">'.count($protected).' écriture(s) ventilée(s) exclue(s) de ce lot.</div>';
    $replace = $mode === 'replace';
    print '<div class="'.($replace ? 'warning' : 'info').'">'.($replace
        ? 'Remplacer toutes les catégories par la seule catégorie choisie. Les autres liens seront supprimés.'
        : 'Ajouter la catégorie en conservant les catégories existantes. Les doublons sont ignorés.').'</div>';
    print '<p>'.count($lines).' écriture(s) · Catégorie choisie : <strong>'.dol_escape_htmltag($labels[$categoryid]).'</strong></p>';
    print '<div class="div-table-responsive"><table class="liste centpercent">';
    print '<tr class="liste_titre"><th>Référence</th><th>Date</th><th>Libellé</th><th>Compte</th><th class="right">Montant</th><th>Avant</th><th>Après</th></tr>';
    foreach ($lines as $line) {
        $id = (int) $line->rowid;
        print '<tr class="oddeven"><td>'.($id).'</td>';
        print '<td>'.dol_print_date($db->jdate($line->dateo), 'day').'</td>';
        print '<td>'.dol_escape_htmltag($line->label).'</td>';
        print '<td>'.dol_escape_htmltag($line->accountref).'</td>';
        print '<td class="right">'.price($line->amount).'</td>';
        $after = bcb_result($existing[$id], $categoryid, $mode);
        print '<td>'.bcb_names($existing[$id], $labels, $pending['missing'][$id]??[]).'</td><td>'.bcb_names($after, $labels).($after === $existing[$id] ? ' (inchangé)' : '').'</td></tr>';
    }
    print '</table></div>';
    print '<div class="center" style="margin-top:20px; display:flex; justify-content:center; gap:15px">';
    print '<a class="butActionDelete" href="'.dol_escape_htmltag($back).'">Annuler</a>';
    print '<form method="POST" action="'.dol_escape_htmltag(dol_buildpath('/bankbulkcategory/assign.php', 1)).'">';
    print '<input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">';
    print '<input type="hidden" name="action" value="apply">';
    print '<input type="hidden" name="batchkey" value="'.dol_escape_htmltag($pending['key']).'">';
    print '<input class="button" type="submit" value="'.($replace ? 'Confirmer le remplacement' : 'Confirmer l’ajout').'">';
    print '</form></div>';
}
llxFooter();
$db->close();
