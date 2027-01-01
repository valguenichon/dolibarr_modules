# Catégorisation groupée 0.4.1

[Historique des versions](CHANGELOG.md)

Ce module permet de catégoriser plusieurs écritures depuis la liste bancaire et de contrôler les répartitions existantes.

## Prérequis

- Dolibarr 22.x avec **Banques et Caisses** et **Catégories** activés.
- Droits de **modification des banques** et **lecture des catégories** (`banque->modifier` et `categorie->lire`).
- Accès au déploiement des modules externes sur l'hébergement.

## Installation et mise à jour

Sauvegarder la base et la version installée. Dans **Configuration → Modules/Applications → Déployer/installer un module externe**, envoyer `module_bankbulkcategory-0.4.1.zip`. Pour une mise à jour, remplacer les fichiers avant de désactiver le module, puis le réactiver pour enregistrer le menu et le hook `bankline`. Actualiser le navigateur sans cache.

Fermer les anciennes fiches et rouvrir une écriture connue. Vérifier la présélection, la conservation après modification et le refus du retrait sans confirmation.

**Le module ne crée aucune table.** Il ne modifie pas les fichiers du cœur Dolibarr. Les catégories enregistrées restent présentes en cas de désactivation.

## Catégorisation et contrôle

- Liste native : cocher des lignes, choisir une catégorie puis Ajouter (par défaut) ou Remplacer toutes les catégories. Vérifier Avant et Après. Ajouter conserve les autres liens et ignore les doublons. Remplacer conserve uniquement la cible, même si elle était déjà présente.
- Banques | Caisses → Catégories à vérifier : choisir Sans catégorie ou À catégories multiples puis Filtrer. Les écritures avec une seule catégorie sont exclues. Corriger individuellement ou préremplir la sélection. En vue multiple, chaque choix remplace les catégories actuelles par une seule. Laisser « Ne rien modifier » pour les répartitions volontaires.
- Confirmation obligatoire, contrôle des liens sous transaction et annulation du lot en cas de conflit. Désactiver le module ne restaure pas les anciens liens.
- Essai conseillé sur une ligne A : ajouter B, répéter pour vérifier l’absence de doublon, contrôler A et B dans la vue multiple, puis conserver A. Contrôler aussi une ligne sans catégorie et une annulation.

## Protection de la fiche bancaire

Sur Dolibarr 22.0.2, le module charge la ligne avant affichage du sélecteur. Si des catégories existent, une sélection vide bloque la modification complète sauf confirmation explicite sur la fiche. Pour tout retirer, vider la sélection et cocher la confirmation. Le rapprochement conserve son fonctionnement natif. Aucun lien déjà supprimé ne peut être reconstitué automatiquement.

### Retrait du correctif de compatibilité

Quand DoliAsso aura mis à jour Dolibarr, vérifier sur une instance de test avec le module désactivé que la fiche native présélectionne toutes les catégories et conserve les liens après modification, y compris sans accès au sélecteur. Vérifier également le rapprochement et le retrait volontaire. Si ces tests passent, retirer le hook bankline et ses deux méthodes de protection dans la prochaine version. Le préchargement natif apparaît dans les sources 22.0.5.

## Informations techniques

- Répertoire : `custom/bankbulkcategory`.
- Liste native : hook `printFieldPreListTitle`, contexte `banktransactionlist`, script `js/selection.js`. Menu latéral : sous-menu Dolibarr et script `js/menu-032.js` chargé par `module_parts["js"]`.
- Nouvelle page : `uncategorized.php`, script `js/uncategorized.js` (sélection groupée, préremplissage des catégories et compteur des lignes choisies).
- Association en base : `llx_category_bankline (lineid, fk_categ)` avec le préfixe réel de l'installation.
- Filtrage des comptes par les **entités autorisées** ; catégories de type `Categorie::TYPE_BANK_LINE` (valeur `8` dans Dolibarr 22).
- Identifiant de module local **540288** non réservé officiellement ; vérifier les conflits avant toute diffusion publique.

Licence : GPL-3.0-or-later.
