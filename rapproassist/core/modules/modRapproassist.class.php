<?php
require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';
class modRapproassist extends DolibarrModules {
    public function __construct($db) {
        $this->db=$db;
        $this->numero=587413;
        $this->rights_class='rapproassist';
        $this->family='financial';
        $this->name='Rapproassist';
        $this->description='Rapprochement mensuel assisté en euros';
        $this->version='0.19.0';
        $this->const_name='MAIN_MODULE_RAPPROASSIST';
        $this->config_page_url=['setup.php@rapproassist'];
        $this->picto='bank';
        $this->depends=['modBanque'];
        $this->phpmin=[8,1];
        $this->need_dolibarr_version=[18,0];
        $this->menu[]=['fk_menu'=>'fk_mainmenu=bank','type'=>'left','titre'=>'Rapprochement assisté',
            'mainmenu'=>'bank','leftmenu'=>'rapproassist','url'=>'/rapproassist/index.php',
            'langs'=>'banks','position'=>1050,'enabled'=>'isModEnabled("rapproassist")',
            'perms'=>'$user->admin','target'=>'','user'=>0];
    }
    public function init($options='') { return $this->_init([], $options); }
    public function remove($options='') { return $this->_remove([], $options); }
}
