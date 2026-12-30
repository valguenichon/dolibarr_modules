<?php
/*
 * Statistiques Bancaires — module externe pour Dolibarr.
 * Copyright (C) 2026 Contributors.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/** Descripteur du module de statistiques bancaires en lecture seule. */
class modStatistiquesBancaires extends DolibarrModules
{
    public function __construct($db)
    {
        global $conf;
        $this->db = $db;
        // Numéro local non réservé : vérifier d'éventuels conflits avant installation.
        $this->numero = 540287;
        $this->rights_class = 'statistiquesbancaires';
        $this->family = 'financial';
        $this->module_position = '99';
        $this->name = 'StatistiquesBancaires';
        $this->description = 'Graphiques annuels des recettes et dépenses par catégorie des écritures bancaires.';
        $this->descriptionlong = 'Tableau de bord bancaire en lecture seule, avec ventilation par catégorie, exclusion des virements internes et export CSV.';
        $this->version = '0.4.1';
        $this->const_name = 'MAIN_MODULE_STATISTIQUESBANCAIRES';
        $this->picto = 'chart-bar';
        $this->module_parts = array();
        $this->dirs = array();
        $this->config_page_url = array();
        $this->hidden = false;
        $this->depends = array();
        $this->requiredby = array();
        $this->conflictwith = array();
        $this->langfiles = array('statistiquesbancaires@statistiquesbancaires');
        $this->const = array();
        $this->tabs = array();
        $this->dictionaries = array();
        $this->boxes = array();
        $this->rights = array();
        $this->menu = array();
        // Pas d'onglet supérieur : lien de niveau 0 dans le menu latéral « Comptabilité ».
        // fk_mainmenu seul est requis : fk_leftmenu créerait un niveau enfant (indentation).
        $this->menu[] = array(
            'fk_menu' => 'fk_mainmenu=accountancy',
            'type' => 'left',
            'titre' => 'SBStatistics',
            // Icône du menu latéral de niveau 0 (picto natif de Dolibarr).
            'prefix' => img_picto('', 'stats', 'class="paddingright pictofixedwidth"'),
            'mainmenu' => 'accountancy',
            'leftmenu' => 'sb_statistics',
            'url' => '/statistiquesbancaires/index.php?mainmenu=accountancy&leftmenu=sb_statistics',
            'langs' => 'statistiquesbancaires@statistiquesbancaires',
            'position' => 220,
            'enabled' => 'isModEnabled("statistiquesbancaires")',
            'perms' => '$user->hasRight("banque", "lire") && $user->hasRight("categorie", "lire")',
            'target' => '',
            'user' => 2,
        );
    }

    public function init($options = '')
    {
        // Aucune table et aucun droit supplémentaire créés.
        // Dolibarr 22 attend le tableau SQL en premier argument dans les deux méthodes.
        if ($this->_remove(array(), $options) <= 0) {
            return 0;
        }
        return $this->_init(array(), $options);
    }

    public function remove($options = '')
    {
        return $this->_remove(array(), $options);
    }
}
