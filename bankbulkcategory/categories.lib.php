<?php
// SPDX-License-Identifier: GPL-3.0-or-later
if (!defined('DOL_DOCUMENT_ROOT')) exit;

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

function bcb_categories($db)
{
    $sql = 'SELECT c.rowid, c.label FROM '.MAIN_DB_PREFIX.'categorie c';
    $sql .= ' WHERE c.type = 8 AND c.entity IN ('.getEntity('category').') ORDER BY c.label, c.rowid';
    $res = $db->query($sql);
    if (!$res) return false;
    $rows = array();
    while ($row = $db->fetch_object($res)) $rows[(int) $row->rowid] = $row->label;
    return $rows;
}

function bcb_names($ids, $labels)
{
    $names = array();
    foreach ($ids as $id) $names[] = isset($labels[$id]) ? $labels[$id] : 'Catégorie inaccessible';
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
    try {
        $sql = 'SELECT b.rowid FROM '.MAIN_DB_PREFIX.'bank b'
            .' INNER JOIN '.MAIN_DB_PREFIX.'bank_account ba ON ba.rowid = b.fk_account'
            .' WHERE ba.entity IN ('.getEntity('bank_account').')'
            .' AND b.rowid IN ('.implode(',', array_map('intval', $ids)).') ORDER BY b.rowid FOR UPDATE';
        $res = $db->query($sql);
        $allowed = array();
        if ($res) while ($row = $db->fetch_object($res)) $allowed[] = (int) $row->rowid;
        $links = bcb_links($db, $ids, true);
        $labels = bcb_categories($db);
        if ($allowed !== $ids || $links === false || $labels === false) throw new RuntimeException();
        foreach ($changes as $id => $target) {
            $before = $links[$id];
            if ($before !== $pending['before'][$id] || !isset($labels[$target])
                || ($mode === 'replace' && array_diff($before, array_keys($labels)))) {
                throw new RuntimeException();
            }
            $after = bcb_result($before, $target, $mode);
            if ($before === $after) continue;
            $remove = array_diff($before, $after);
            if ($remove && !$db->query('DELETE FROM '.MAIN_DB_PREFIX.'category_bankline WHERE lineid = '.(int) $id
                .' AND fk_categ IN ('.implode(',', $remove).')')) throw new RuntimeException();
            if (!in_array($target, $before, true)
                && !$db->query('INSERT INTO '.MAIN_DB_PREFIX.'category_bankline (lineid, fk_categ) VALUES ('.(int) $id.', '.(int) $target.')')) {
                throw new RuntimeException();
            }
            $changed++;
        }
        if ($db->commit() <= 0) throw new RuntimeException();
    } catch (Throwable $e) {
        $db->rollback();
        return 'Écriture ou catégorie modifiée, inaccessible ou erreur de base de données. Lot annulé. Actualisez la liste.';
    }
    return '';
}
