<?php
/*
 * BankBulkCategory - extension de sélection et catégorisation de lignes bancaires.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
if (!defined('DOL_DOCUMENT_ROOT')) exit;
require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

class modBankBulkCategory extends DolibarrModules
{
    public function __construct($db)
    {
        $this->db = $db;
        // Identifiant local non réservé officiellement. Vérifier les conflits avant une distribution publique.
        $this->numero = 540288;
        $this->rights_class = 'bankbulkcategory';
        $this->family = 'financial';
        $this->module_position = '100';
        $this->name = 'BankBulkCategory';
        $this->description = 'Affectation d\'une catégorie à plusieurs écritures depuis la liste bancaire.';
        $this->descriptionlong = 'Extension de la liste native des écritures et page de catégorisation des écritures sans catégorie ou à catégories multiples.';
        $this->version = '0.5.6';
        $this->const_name = 'MAIN_MODULE_BANKBULKCATEGORY';
        $this->picto = 'category';
        $this->module_parts = array(
            'hooks' => array('data' => array('banktransactionlist', 'bankline'), 'entity' => '0'),
            'js' => array('/bankbulkcategory/js/menu-032.js'),
        );
        $this->dirs = array();
        $this->config_page_url = array();
        $this->depends = array('modBanque', 'modCategorie');
        $this->requiredby = array();
        $this->conflictwith = array();
        $this->langfiles = array('bankbulkcategory@bankbulkcategory');
        $this->const = array();
        $this->tabs = array();
        $this->dictionaries = array();
        $this->boxes = array();
        $this->rights = array();
        // Attempt to register under the native Bank/Cash section. Some menu handlers
        // cannot attach to built-in PHP entries; js/menu-032.js provides a fallback.
        $this->menu = array();
        $this->menu[0] = array(
            'fk_menu' => 'fk_mainmenu=bank,fk_leftmenu=bank',
            'type' => 'left',
            'titre' => 'BankBulkCategoryUncategorized',
            'mainmenu' => 'bank',
            'leftmenu' => 'bcb_uncategorized',
            'url' => '/bankbulkcategory/uncategorized.php?mainmenu=bank',
            'langs' => 'bankbulkcategory@bankbulkcategory',
            'position' => 105,
            'enabled' => '1',
            'perms' => '$user->hasRight("banque", "modifier") && $user->hasRight("categorie", "lire")',
            'user' => 0,
        );
    }

    public function init($options = '')
    {
        require_once __DIR__.'/../../splits.lib.php';
        if (!bcb_install_splits($this->db)) {
            $this->error = 'Création ou vérification de la table des ventilations impossible.';
            return -1;
        }
        // Dolibarr 22 requires an array of SQL statements as the FIRST argument.
        // Remove obsolete module configuration before re-registering hooks and menus.
        if ($this->_remove(array(), $options) <= 0) {
            return 0;
        }
        return $this->_init(array(), $options);
    }

    public function remove($options = '')
    {
        // A previous version erroneously passed $options as the SQL array.
        // This could prevent deactivation in Dolibarr 22.
        return $this->_remove(array(), $options);
    }
}
