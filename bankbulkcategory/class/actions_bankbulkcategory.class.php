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
        $selected = array_unique(array_filter(array_map('intval',(array)$posted)));
        sort($selected,SORT_NUMERIC);
        try {
            $protected = bcb_splits($this->db,[$id]);
        } catch (Throwable $e) {
            $action = '';
            $this->errors[] = 'Vérifiez la réactivation du module BankBulkCategory.';
            return -1;
        }
        if ($protected && (!$links || $selected !== $links[$id])) {
            $action = '';
            $this->errors[] = 'Ventilation protégée. Modifiez les catégories dans la fenêtre de ventilation.';
            return -1;
        }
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

    private $bankView = '';
    private $bankCounts = null;

    // Dolibarr 22 builds the native query, pager and running balance in page scope.
    public function printFieldListWhere($parameters, &$object, &$action, $hookmanager)
    {
        global $user, $param, $mode_balance_ok, $sql;
        $this->resprints = '';
        $this->bankView = '';
        $this->bankCounts = null;
        if (basename($_SERVER['PHP_SELF'] ?? '') !== 'bankentries_list.php'
            || !isModEnabled('bankbulkcategory') || !isModEnabled('category')
            || !$user->hasRight('banque', 'modifier') || !$user->hasRight('categorie', 'lire')
            || in_array($action, ['reconcile','confirm_deleteonreconcile','addline','delete','confirm_delete'], true)) return 0;
        require_once __DIR__.'/../categories.lib.php';
        $views = bcb_views();
        $view = GETPOST('search_bcb', 'alpha');
        if (GETPOST('button_removefilter','alpha') || GETPOST('button_removefilter_x','alpha')
            || GETPOST('button_removefilter.x','alpha')) $view = '';

        // Count only the IDs in the unpaginated native search, without repeating its joins.
        if (isset($sql) && strpos($sql,'SELECT b.rowid,') === 0 && !getDolGlobalInt('MAIN_DISABLE_FULL_SCANLIST')) {
            $fields = ['COUNT(*) AS n_all'];
            foreach ($views as $key=>$name) {
                $fields[] = 'COUNT(CASE WHEN '.bcb_filter($key).' THEN 1 END) AS n_'.$key;
            }
            $p = MAIN_DB_PREFIX;
            $countSql = 'SELECT '.implode(', ', $fields)." FROM {$p}bank b INNER JOIN {$p}bank_account ba ON ba.rowid=b.fk_account"
                .' WHERE ba.entity IN ('.getEntity('bank_account').') AND b.rowid IN (SELECT bcb_source.rowid FROM ('.$sql.') bcb_source)';
            $res = $this->db->query($countSql);
            if ($res) $this->bankCounts = $this->db->fetch_object($res);
        }
        if (is_string($view) && isset($views[$view])) {
            $this->bankView = $view;
            $this->resprints = ' AND ('.bcb_filter($view).')';
            $param .= '&search_bcb='.$view;
            $mode_balance_ok = false;
        }
        return 0;
    }

    private function bankSelector()
    {
        $html = '<div class="divsearchfield"><label for="bcb-status">Catégorisation </label>'
            .'<select class="flat" name="search_bcb" id="bcb-status">';
        foreach ([''=>'Tous les états'] + bcb_views() as $key=>$label) {
            $field = 'n_'.($key ?: 'all');
            $count = isset($this->bankCounts->$field) ? ' ('.(int)$this->bankCounts->$field.')' : '';
            $html .= '<option value="'.$key.'"'.($this->bankView===$key?' selected':'').'>'.$label.$count.'</option>';
        }
        return $html.'</select></div>';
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

        require_once __DIR__.'/../categories.lib.php';
        $endpoint = dol_buildpath('/bankbulkcategory/assign.php', 1);
        $js = dol_buildpath('/bankbulkcategory/js/selection.js', 1);
        $left = getDolGlobalString('MAIN_CHECKBOX_LEFT_COLUMN') ? '1' : '0';

        $this->resprints = $this->bankSelector().'<div id="bcb-toolbar" class="divsearchfield"'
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
            .'<script nonce="'.dol_escape_htmltag(getNonce()).'" src="'.dol_escape_htmltag($js.'?v=056').'"></script>'.bcb_split_assets();
        return 0;
    }
}
