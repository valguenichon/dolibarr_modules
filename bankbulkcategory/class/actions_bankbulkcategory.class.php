<?php
/*
 * Hook sur la liste native /compta/bank/bankentries_list.php.
 * Aucun fichier Dolibarr modifié ; le hook n'affiche pas de champ en réconciliation.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

class ActionsBankBulkCategory
{
    public $db;
    public $resprints = '';
    public $results = array();
    public $errors = array();

    public function __construct($db)
    {
        $this->db = $db;
    }

    // Dolibarr 22.0.2 passes an unloaded AccountLine to selectCategories on first display.
    public function doActions($parameters, &$object, &$action, $hookmanager)
    {
        global $user;
        if (!($object instanceof AccountLine) || !isModEnabled('category')) return 0;
        $id = GETPOSTINT('rowid');
        if ($id <= 0) return 0;
        if (empty($object->id) && $object->fetch($id) <= 0) {
            if ($action === 'update') $action = '';
            $this->errors[] = 'Impossible de charger cette écriture. Actualisez la fiche.';
            return -1;
        }
        if ($action !== 'update' || !$user->hasRight('banque', 'modifier')) return 0;
        require_once __DIR__.'/../categories.lib.php';
        $links = bcb_links($this->db, array($id));
        $posted = GETPOST('custcats', 'array:int');
        $empty = !is_array($posted) || !array_filter($posted);
        if ($links === false || ($links[$id] && (!$user->hasRight('categorie', 'lire')
            || ($empty && GETPOSTINT('bcb_clear_categories') !== 1)))) {
            // line.php checks the action directly, even when a hook reports an error.
            $action = '';
            $this->errors[] = 'Modification annulée pour préserver les catégories. Vérifiez la sélection ou confirmez le retrait de toutes les catégories.';
            return -1;
        }
        return 0;
    }

    public function formObjectOptions($parameters, &$object, &$action, $hookmanager)
    {
        global $user;
        $this->resprints = '';
        if (!($object instanceof AccountLine) || !isModEnabled('category')
            || !$user->hasRight('categorie', 'lire') || !$user->hasRight('banque', 'modifier')) return 0;
        $id = GETPOSTINT('rowid');
        if ($id <= 0) return 0;
        require_once __DIR__.'/../categories.lib.php';
        $links = bcb_links($this->db, array($id));
        if ($links !== false && $links[$id]) {
            $this->resprints = '<tr><td></td><td><label><input type="checkbox" name="bcb_clear_categories" value="1"> '
                .'Si la sélection est vide, je confirme le retrait de toutes les catégories</label></td></tr>';
        }
        return 0;
    }

    public function printFieldPreListTitle($parameters, &$object, &$action, $hookmanager)
    {
        global $user;
        $this->resprints = '';
        if (!isModEnabled('bankbulkcategory') || !isModEnabled('category')) return 0;
        if (!$user->hasRight('banque', 'modifier') || !$user->hasRight('categorie', 'lire')) return 0;
        // Ne pas empiéter sur les cases à cocher natives de rapprochement.
        if (in_array((string) $action, array('reconcile', 'confirm_deleteonreconcile', 'addline', 'delete', 'confirm_delete'), true)) return 0;

        require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
        $sql = 'SELECT c.rowid, c.label FROM '.MAIN_DB_PREFIX.'categorie AS c';
        $sql .= ' WHERE c.type = 8 AND c.entity IN ('.getEntity('category').')'; // Categorie::TYPE_BANK_LINE = 8 en Dolibarr 22.
        $sql .= ' ORDER BY c.label ASC';
        $rs = $this->db->query($sql);
        if (!$rs) {
            $this->errors[] = 'Impossible de récupérer les catégories des écritures bancaires.';
            return -1;
        }

        $opts = '<option value="">— Choisir une catégorie —</option>';
        $count = 0;
        while ($row = $this->db->fetch_object($rs)) {
            $opts .= '<option value="'.((int) $row->rowid).'">'.dol_escape_htmltag($row->label).'</option>';
            $count++;
        }
        if (!$count) {
            $opts = '<option value="">Aucune catégorie bancaire disponible</option>';
        }

        $endpoint = dol_buildpath('/bankbulkcategory/assign.php', 1);
        $js = dol_buildpath('/bankbulkcategory/js/selection.js', 1);
        $left = getDolGlobalString('MAIN_CHECKBOX_LEFT_COLUMN') ? '1' : '0';

        $this->resprints = '<div id="bcb-toolbar" class="divsearchfield"'
            .' data-endpoint="'.dol_escape_htmltag($endpoint).'"'
            .' data-token="'.dol_escape_htmltag(newToken()).'"'
            .' data-selection-left="'.$left.'" style="width:100%; margin-top:8px; display:none; align-items:center; flex-wrap:wrap; gap:9px;">'
            .'<strong>Catégorisation groupée</strong>'
            .'<span id="bcb-count" class="opacitymedium" aria-live="polite">0 écriture sélectionnée</span>'
            .'<label for="bcb-category">Catégorie :</label>'
            .'<select class="flat minwidth200" id="bcb-category"'.(!$count ? ' disabled' : '').'>'.$opts.'</select>'
            .'<label for="bcb-mode">Action</label><select class="flat" id="bcb-mode"><option value="add">Ajouter</option><option value="replace">Remplacer toutes les catégories</option></select>'
            .'<button type="button" id="bcb-apply" class="button" disabled>Vérifier la sélection</button>'
            .'<span class="opacitymedium" style="font-size:.9em">Vérifiez les catégories avant confirmation.</span>'
            .'</div>'
            .'<script nonce="'.dol_escape_htmltag(getNonce()).'" src="'.dol_escape_htmltag($js.'?v=040').'"></script>';
        return 0;
    }
}
