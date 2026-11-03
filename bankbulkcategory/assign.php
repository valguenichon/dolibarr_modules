<?php
/*
 * Affichage d'une confirmation puis ajout idempotent d'une catégorie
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

/** Vérifie droits d'entité et catégorie type écriture bancaire (ID 8 en Dolibarr 22). */
function bcb_category($db, $categoryid)
{
    if ($categoryid < 1) return null;
    $sql = 'SELECT c.rowid, c.label FROM '.MAIN_DB_PREFIX.'categorie AS c';
    $sql .= ' WHERE c.rowid = '.((int) $categoryid).' AND c.type = 8';
    $sql .= ' AND c.entity IN ('.getEntity('category').')';
    $r = $db->query($sql);
    return $r ? $db->fetch_object($r) : null;
}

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

/** Catégorie déjà liée aux écritures : aucun doublon créé. */
function bcb_existing($db, $ids, $categoryid)
{
    if (!count($ids)) return array();
    $sql = 'SELECT lineid FROM '.MAIN_DB_PREFIX.'category_bankline';
    $sql .= ' WHERE fk_categ = '.((int) $categoryid);
    $sql .= ' AND lineid IN ('.implode(',', array_map('intval', $ids)).')';
    $r = $db->query($sql);
    if (!$r) return false;
    $existing = array();
    while ($row = $db->fetch_object($r)) $existing[(int) $row->lineid] = true;
    return $existing;
}

$error = '';
$category = null;
$lines = array();
$existing = array();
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
    if (!count($ids) || count($ids) > $maxRows) {
        $error = 'Sélection invalide : choisissez entre 1 et '.$maxRows.' écritures sur la page affichée.';
    } else {
        $category = bcb_category($db, $categoryid);
        $lines = bcb_lines($db, $ids);
        $existing = bcb_existing($db, $ids, $categoryid);
        if (!$category) $error = 'Cette catégorie bancaire n’existe pas ou n’est pas accessible.';
        elseif ($lines === false || count($lines) !== count($ids)) $error = 'Certaines écritures sélectionnées n’existent plus ou ne sont pas accessibles.';
        elseif ($existing === false) $error = 'Impossible de vérifier les catégories déjà présentes.';
        else {
            $nonce = bin2hex(random_bytes(16));
            $pending = array('key' => $nonce, 'ids' => $ids, 'categoryid' => $categoryid, 'back' => $back, 'expires' => time() + 900);
            $_SESSION['bcb_pending'] = $pending;
        }
    }
} elseif ($action === 'apply') {
    $pending = (isset($_SESSION['bcb_pending']) && is_array($_SESSION['bcb_pending'])) ? $_SESSION['bcb_pending'] : null;
    $key = GETPOST('batchkey', 'alpha');
    if (!$pending || empty($pending['key']) || !hash_equals($pending['key'], $key) || $pending['expires'] < time()) {
        $error = 'La confirmation a expiré. Recommencez depuis la liste des écritures.';
    } else {
        $ids = $pending['ids'];
        $back = bcb_safe_return($pending['back']);
        $categoryid = (int) $pending['categoryid'];
        $category = bcb_category($db, $categoryid);
        $lines = bcb_lines($db, $ids);
        $existing = bcb_existing($db, $ids, $categoryid);
        if (!$category || $lines === false || count($lines) !== count($ids) || $existing === false) {
            $error = 'La catégorie ou certaines écritures ont changé. Aucune modification effectuée.';
        } else {
            // Seules les associations manquantes sont insérées ; aucune catégorie existante supprimée.
            $db->begin();
            $added = 0;
            foreach ($ids as $id) {
                if (isset($existing[$id])) continue;
                $sql = 'INSERT INTO '.MAIN_DB_PREFIX.'category_bankline (lineid, fk_categ)';
                $sql .= ' VALUES ('.((int) $id).', '.((int) $categoryid).')';
                if (!$db->query($sql)) {
                    $error = 'Une erreur a empêché l’enregistrement. Aucun changement n’a été conservé.';
                    dol_syslog('BankBulkCategory - insert failed '.$db->lasterror(), LOG_ERR);
                    break;
                }
                $added++;
            }
            if (!$error) {
                if ($db->commit() < 0) {
                    $error = 'Impossible de valider la transaction.';
                    $db->rollback();
                } else {
                    unset($_SESSION['bcb_pending']);
                    setEventMessages('Catégorie « '.$category->label.' » ajoutée à '.$added.' écriture(s). '.count($existing).' écriture(s) possédaient déjà cette catégorie.', null, 'mesgs');
                    header('Location: '.$back);
                    exit;
                }
            } else {
                $db->rollback();
            }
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
    $n = count($lines);
    print '<div class="info">Cette opération <strong>ajoute</strong> une catégorie aux écritures sélectionnées.';
    print ' Elle ne remplace pas les catégories existantes et ne modifie ni les montants ni les dates.</div>';
    print '<p><strong>Catégorie :</strong> '.dol_escape_htmltag($category->label).'</p>';
    print '<p><strong>Écritures sélectionnées :</strong> '.$n.' — déjà associées à cette catégorie : '.count($existing).'</p>';
    print '<div class="div-table-responsive"><table class="liste centpercent">';
    print '<tr class="liste_titre"><th>Référence</th><th>Date</th><th>Libellé</th><th>Compte</th><th class="right">Montant</th><th>Catégorie déjà présente</th></tr>';
    foreach ($lines as $line) {
        $id = (int) $line->rowid;
        print '<tr class="oddeven"><td>'.($id).'</td>';
        print '<td>'.dol_print_date($db->jdate($line->dateo), 'day').'</td>';
        print '<td>'.dol_escape_htmltag($line->label).'</td>';
        print '<td>'.dol_escape_htmltag($line->accountref).'</td>';
        print '<td class="right">'.price($line->amount).'</td>';
        print '<td>'.(isset($existing[$id]) ? 'Oui (sera ignorée)' : 'Non').'</td></tr>';
    }
    print '</table></div>';
    print '<div class="center" style="margin-top:20px; display:flex; justify-content:center; gap:15px">';
    print '<a class="butActionDelete" href="'.dol_escape_htmltag($back).'">Annuler</a>';
    print '<form method="POST" action="'.dol_escape_htmltag(dol_buildpath('/bankbulkcategory/assign.php', 1)).'">';
    print '<input type="hidden" name="token" value="'.dol_escape_htmltag(newToken()).'">';
    print '<input type="hidden" name="action" value="apply">';
    print '<input type="hidden" name="batchkey" value="'.dol_escape_htmltag($pending['key']).'">';
    print '<input class="button" type="submit" value="Confirmer l’affectation">';
    print '</form></div>';
}
llxFooter();
$db->close();
