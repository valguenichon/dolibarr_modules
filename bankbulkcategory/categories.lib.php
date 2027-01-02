<?php
// SPDX-License-Identifier: GPL-3.0-or-later
if (!defined('DOL_DOCUMENT_ROOT')) exit;
require_once __DIR__.'/splits.lib.php';

/** Read the complete set of links, including inaccessible ones to prevent silent removals. */
function bcb_links($db, $ids, $lock = false)
{
    if (!$ids) return array();
    $links = array_fill_keys($ids, array());
    $sql = 'SELECT lineid, fk_categ FROM '.MAIN_DB_PREFIX.'category_bankline'
        .' WHERE lineid IN ('.implode(',', array_map('intval', $ids)).')'
        .' ORDER BY lineid, fk_categ'.($lock ? ' FOR UPDATE' : '');
    $result = $db->query($sql);
    if (!$result) return false;
    while ($row = $db->fetch_object($result)) $links[(int) $row->lineid][] = (int) $row->fk_categ;
    return $links;
}

function bcb_categories($db, $lock = false)
{
    $sql = 'SELECT c.rowid, c.label FROM '.MAIN_DB_PREFIX.'categorie c';
    $sql .= ' WHERE c.type = 8 AND c.entity IN ('.getEntity('category').') ORDER BY c.label, c.rowid';
    $res = $db->query($sql.($lock ? ' FOR UPDATE' : ''));
    if (!$res) return false;
    $rows = array();
    while ($row = $db->fetch_object($res)) $rows[(int) $row->rowid] = $row->label;
    return $rows;
}

function bcb_missing_ids($db,$links,$labels,$lock=false)
{
    $p = MAIN_DB_PREFIX;
    // Never infer deletion from a filtered list. Check existence without reading any foreign label.
    $unknown = [];
    foreach ($links as $list) foreach ($list as $cat) {
        if (!isset($labels[$cat])) $unknown[$cat] = true;
    }
    if ($unknown) {
        $exists = bcb_query($db,"SELECT rowid FROM {$p}categorie WHERE rowid IN (".implode(',',array_keys($unknown)).')'
            .' ORDER BY rowid'.($lock ? ' FOR UPDATE' : ''));
        while ($found = $db->fetch_object($exists)) unset($unknown[(int)$found->rowid]);
    }
    return array_keys($unknown);
}

// Keep the exact missing links shown in the server-side preview, including category 0.
function bcb_review_batch($db, &$pending, $labels)
{
    $pending['missing'] = [];
    if ($pending['mode'] !== 'replace') return '';
    $links = array_intersect_key($pending['before'],$pending['assignments']);
    try {
        $absent = bcb_missing_ids($db,$links,$labels);
    } catch (Throwable $e) {
        return 'Impossible de vérifier les catégories du lot.';
    }
    $blocked = [];
    foreach ($links as $id=>$list) {
        if (array_diff($list,array_keys($labels),$absent)) $blocked[] = (int)$id;
        $missing = array_values(array_intersect($list,$absent));
        if ($missing) $pending['missing'][$id] = $missing;
    }
    if ($blocked) return 'Catégorie existante hors du périmètre autorisé. Retirez de la sélection les écritures suivantes puis recommencez la vérification : '.implode(', ',$blocked).'.';
    return '';
}

function bcb_batch_notice($pending)
{
    if (empty($pending['missing'])) return '';
    return '<div class="warning">'.count($pending['missing']).' écriture(s) avec des références introuvables. La confirmation retirera ces liens et conservera uniquement la catégorie indiquée dans « Après ».</div>';
}

function bcb_names($ids, $labels, $missing = [])
{
    $names = array();
    foreach ($ids as $id) $names[] = isset($labels[$id]) ? $labels[$id] : (in_array($id,$missing,true) ? 'Référence introuvable ('.(int)$id.')' : 'Catégorie inaccessible');
    return $names ? dol_escape_htmltag(implode(' · ', $names)) : '—';
}

function bcb_result($before, $target, $mode)
{
    if ($mode === 'replace') return array($target);
    if (!in_array($target, $before, true)) $before[] = $target;
    sort($before, SORT_NUMERIC);
    return $before;
}

/** Never delete an association that was not shown in the confirmation. */
function bcb_save($db, $pending, &$changed)
{
    $changed = 0;
    $changes = $pending['assignments'];
    $mode = $pending['mode'];
    if (!$changes || !in_array($mode, array('add', 'replace'), true)) return 'Lot invalide.';
    ksort($changes, SORT_NUMERIC);
    $ids = array_keys($changes);
    if (!$db->begin()) return 'Impossible de démarrer la transaction.';
    $reason = 'Erreur de base de données.';
    try {
        $sql = 'SELECT b.rowid FROM '.MAIN_DB_PREFIX.'bank b'
            .' INNER JOIN '.MAIN_DB_PREFIX.'bank_account ba ON ba.rowid = b.fk_account'
            .' WHERE ba.entity IN ('.getEntity('bank_account').')'
            .' AND b.rowid IN ('.implode(',', array_map('intval', $ids)).') ORDER BY b.rowid FOR UPDATE';
        $res = $db->query($sql);
        $allowed = array();
        if ($res) while ($row = $db->fetch_object($res)) $allowed[] = (int) $row->rowid;
        $links = bcb_links($db, $ids, true);
        $protected = bcb_splits($db,$ids,true) + bcb_vat_details($db,$ids,true);
        if ($protected) {
            $reason = 'Ventilation protégée sur les écritures '.implode(', ',array_keys($protected)).'.';
            throw new RuntimeException();
        }
        $labels = bcb_categories($db,true);
        if (!$res || $links === false || $labels === false) throw new RuntimeException();
        if ($allowed !== $ids) {
            $reason = 'Écritures supprimées ou inaccessibles : '.implode(', ',array_diff($ids,$allowed)).'.';
            throw new RuntimeException();
        }
        $absent = $mode==='replace' ? bcb_missing_ids($db,$links,$labels,true) : [];
        $expected = [];
        foreach ($changes as $id => $target) {
            $before = $links[$id];
            $missing = array_values(array_intersect($before,$absent));
            if ($before !== ($pending['before'][$id]??null) || !isset($labels[$target])
                || $missing !== ($pending['missing'][$id]??[])
                || ($mode === 'replace' && array_diff($before,array_keys($labels),$absent))) {
                $reason = 'Écriture n° '.$id.' ou catégorie modifiée depuis la vérification, ou devenue inaccessible.';
                throw new RuntimeException();
            }
            $after = $expected[$id] = bcb_result($before, $target, $mode);
            if ($before === $after) continue;
            $remove = array_diff($before, $after, $missing);
            if ($missing) {
                $p = MAIN_DB_PREFIX;
                bcb_query($db,"DELETE FROM {$p}category_bankline WHERE lineid=".(int)$id
                    ." AND fk_categ IN (".implode(',',$missing).") AND NOT EXISTS
                    (SELECT 1 FROM {$p}categorie c WHERE c.rowid={$p}category_bankline.fk_categ)");
            }
            if ($remove && !$db->query('DELETE FROM '.MAIN_DB_PREFIX.'category_bankline WHERE lineid = '.(int) $id
                .' AND fk_categ IN ('.implode(',', $remove).')')) throw new RuntimeException();
            if (!in_array($target, $before, true)
                && !$db->query('INSERT INTO '.MAIN_DB_PREFIX.'category_bankline (lineid, fk_categ) VALUES ('.(int) $id.', '.(int) $target.')')) {
                throw new RuntimeException();
            }
            $changed++;
        }
        if (bcb_links($db,$ids,true)!==$expected) {
            $reason = 'Les affectations relues diffèrent de la confirmation.';
            throw new RuntimeException();
        }
        if ($db->commit() <= 0) throw new RuntimeException();
    } catch (Throwable $e) {
        $db->rollback();
        $changed = 0;
        return $reason.' Lot annulé. Actualisez la liste.';
    }
    return '';
}
