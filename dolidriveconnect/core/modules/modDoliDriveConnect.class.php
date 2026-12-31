<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

class modDoliDriveConnect extends DolibarrModules
{
    const VERSION = '0.9.0';

    public function __construct($db)
    {
        $this->db = $db;
        $this->numero = 587461; // Provisional test ID. Reserve an ID before public release.
        $this->name = 'DoliDriveConnect';
        $this->rights_class = 'dolidriveconnect';
        $this->const_name = 'MAIN_MODULE_DOLIDRIVECONNECT';
        $this->family = 'ecm';
        $this->module_position = '80';
        $this->description = 'ModuleDoliDriveConnectDesc';
        $this->version = self::VERSION;
        $this->picto = 'fa-cloud';
        $this->langfiles = array('dolidriveconnect@dolidriveconnect');
        $this->config_page_url = array('setup.php@dolidriveconnect');
        $this->need_dolibarr_version = array(22, 0);
        $this->phpmin = array(8, 1);
        $this->depends = array();
        $this->requiredby = array();
        $this->conflictwith = array();
        $this->module_parts = array('triggers' => 1);
        $this->dirs = array();
        $this->rights = [[58746101, 'Connecter son propre compte Google Drive', 'r', 0, 'connect']];
        $this->menu = [[
            'fk_menu' => 'fk_mainmenu=home', 'type' => 'left',
            'titre' => 'DdcAccount', 'mainmenu' => 'home', 'leftmenu' => 'dolidriveconnect',
            'url' => '/dolidriveconnect/oauth/account.php?mainmenu=home&leftmenu=dolidriveconnect',
            'langs' => 'dolidriveconnect@dolidriveconnect', 'position' => 950,
            'enabled' => 'isModEnabled("dolidriveconnect")',
            'perms' => '$user->admin || $user->hasRight("dolidriveconnect", "connect")',
            'target' => '', 'user' => 0,
        ]];
    }

    public function init($options = '')
    {
        if ($this->_load_tables('/dolidriveconnect/sql/') <= 0 ||
            !$this->db->query('SELECT entity, owner_id, revision, payload FROM '.MAIN_DB_PREFIX.'dolidriveconnect_vault WHERE 1=0') ||
            !$this->db->query('SELECT entity, owner_id, payload FROM '.MAIN_DB_PREFIX.'dolidriveconnect_progress WHERE 1=0') ||
            !$this->db->query('SELECT entity, project_id, project_number FROM '.MAIN_DB_PREFIX.'dolidriveconnect_config WHERE 1=0')) {
            $this->error = 'DoliDrive Connect: '.$this->db->lasterror();
            return -1;
        }
        return $this->_init(array(), $options);
    }

    public function remove($options = '')
    {
        // Deactivation must not delete another entity's settings, or break an upgrade.
        return $this->_remove(array(), $options);
    }
}
