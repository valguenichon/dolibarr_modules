<?php
// SPDX-License-Identifier: GPL-3.0-or-later
require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

class InterfaceDoliDriveConnectTriggers extends DolibarrTriggers
{
    public function __construct($db)
    {
        parent::__construct($db);
        $this->family = 'ecm';
        $this->description = 'DoliDrive Connect';
        $this->version = '0.8.0';
        $this->picto = 'fa-cloud';
    }

    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
    {
        if ($action !== 'USER_DELETE' || !isModEnabled('dolidriveconnect') || (int) $object->id < 1) {
            return 0;
        }
        // Dolibarr removes the user row globally. No outbound traffic in a delete transaction.
        $sql = 'DELETE FROM '.MAIN_DB_PREFIX.'dolidriveconnect_vault WHERE owner_id = '.(int) $object->id;
        if (!$this->db->query($sql)) return -1;
        $sql = 'DELETE FROM '.MAIN_DB_PREFIX.'dolidriveconnect_progress WHERE owner_id = '.(int) $object->id;
        return $this->db->query($sql) ? 1 : -1;
    }
}
