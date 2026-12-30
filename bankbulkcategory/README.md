# Catégorisation groupée des écritures bancaires — v0.4.1

Module autonome pour **Dolibarr 22.0.2**. Il est indépendant du module « Statistiques bancaires ».

## 0.4.1 — Fiche bancaire native

Sur Dolibarr 22.0.2, charge la ligne avant affichage du sélecteur. Si des catégories existent, une sélection vide bloque la modification complète sauf confirmation explicite sur la fiche. Pour tout retirer, vider la sélection et cocher la confirmation. Le rapprochement conserve son fonctionnement natif. Aucun lien déjà supprimé ne peut être reconstitué automatiquement.

Installer module_bankbulkcategory-0.4.1.zip puis désactiver et réactiver le module pour enregistrer le nouveau hook bankline. Fermer les anciennes fiches et rouvrir une écriture connue. Vérifier la présélection, la conservation après modification et le refus du retrait sans confirmation.

## Version de test 0.4.0 — issue #1

Installer module_bankbulkcategory-0.4.0.zip via Configuration → Modules/Applications → Déployer/installer un module externe. Sauvegarder la base avant les essais, désactiver et réactiver le module après remplacement puis actualiser sans cache. Aucune migration.

- Liste native : cocher des lignes, choisir une catégorie puis Ajouter (par défaut) ou Remplacer toutes les catégories. Vérifier Avant et Après. Ajouter conserve les autres liens et ignore les doublons. Remplacer conserve uniquement la cible, même si elle était déjà présente.
- Banques | Caisses → Catégories à vérifier : choisir Sans catégorie ou À catégories multiples puis Filtrer. Les écritures avec une seule catégorie sont exclues. Corriger individuellement ou préremplir la sélection. En vue multiple, chaque choix remplace les catégories actuelles par une seule. Laisser « Ne rien modifier » pour les répartitions volontaires.
- Confirmation obligatoire, contrôle des liens sous transaction et annulation du lot en cas de conflit. Désactiver le module ne restaure pas les anciens liens.
- Essai conseillé sur une ligne A : ajouter B, répéter pour vérifier l’absence de doublon, contrôler A et B dans la vue multiple, puis conserver A. Contrôler aussi une ligne sans catégorie et une annulation.

## Historique des versions précédentes

## Ajustement du menu — v0.3.2 (même numéro de version)

L'entrée « Écritures sans catégorie » est désormais alignée horizontalement avec « Liste écritures », « Liste écritures/catégories » et « Virement interne » dans le menu standard de Dolibarr 22. L'indentation supplémentaire provenait de caractères d'espacement ajoutés à l'entrée personnalisée lorsque Dolibarr la traitait comme un sous-niveau. Le script de menu élimine uniquement cet espacement et place l'entrée à la bonne position. Aucun changement des données ou des fonctions de catégorisation.

Cette archive est un correctif de la version 0.3.2, **sans changement de numéro de version**. Téléverser le ZIP pour remplacer les fichiers du module. Sur le navigateur, effectuer ensuite une actualisation forcée (`Cmd + Maj + R` sur Mac). Si nécessaire, désactiver puis réactiver le module pour actualiser la déclaration de son menu.

## Correctif d'urgence v0.3.2 — désactivation et affichage du lien

- **Correction de `remove()`** : `_remove(array(), $options)` conformément à Dolibarr 22. Dans les versions 0.1 à 0.3.1, l'appel erroné `_remove($options)` pouvait empêcher la désactivation et perturber les réactivations.
- **Correction de `init()`** : suppression propre de l'ancienne configuration avant réenregistrement, avec contrôle du résultat. Les liens et les hooks sont enregistrés à la réactivation.
- **Lien de secours** : calcul de l'URL de la page à partir du script lui-même, donc prise en compte de `/custom` (ou d'un chemin personnalisé), contrairement au calcul de la v0.3.1.
- La page `uncategorized.php` et les traitements des écritures ne sont pas modifiés.

### Procédure de réparation si le module est impossible à désactiver

1. Sans essayer de désactiver, télécharger ce ZIP via `Configuration → Modules/Applications → Déployer/installer un module externe` pour remplacer les fichiers de la version en place.
2. Rafraîchir la page des modules ; vérifier que la version **0.3.2** est affichée.
3. **Désactiver** le module avec le bouton natif. Cette étape est nécessaire pour nettoyer les anciennes inscriptions de menus/hook/scripts.
4. **Réactiver** le module, puis actualiser le navigateur (rechargement forcé si nécessaire).
5. Ouvrir `Banques | Caisses` et vérifier `Écritures sans catégorie` après `Liste écritures/catégories`.
6. Si DoliAsso refuse le remplacement du ZIP alors que le module est actif, demander au prestataire de remplacer **seulement** le fichier `custom/bankbulkcategory/core/modules/modBankBulkCategory.class.php` par celui contenu dans ce ZIP, puis reprendre à l'étape 2 ; ne pas modifier directement les constantes/tables de l'application.

## Correctif v0.3.1 — lien absent du menu bancaire

- Le menu natif « Banques | Caisses » est construit dynamiquement et peut ignorer l'entrée ajoutée par le module selon le gestionnaire de menus.
- Le script `js/menu-032.js` utilise désormais une **solution de repli** : si l'entrée n'existe pas, elle est affichée dans le sous-menu, immédiatement après « Liste écritures/catégories » ; si elle existe, elle est simplement repositionnée.
- Le lien généré reprend automatiquement le chemin racine de l'installation Dolibarr, sans présumer qu'elle est installée à la racine du domaine.
- Les droits restent vérifiés sur `uncategorized.php` avant tout accès ou enregistrement. Sur un gestionnaire de menus sans entrée native, le lien de secours peut être visible pour un utilisateur sans droits de modification ; la page lui refusera l'accès.
- Nouveau nom du script afin d'éviter de réutiliser une ancienne version mise en cache dans le navigateur.
- Les outils de sélection groupée et la page de confirmation ne changent pas.

## Nouveauté v0.3.0 — Catégorisation groupée sur « Écritures sans catégorie »

- La page conserve ses **sélecteurs indépendants** sur chaque ligne, la pagination et la confirmation collective.
- Ajout d’une **case à cocher par écriture** et d’une case **Tout sélectionner sur cette page**.
- **Une barre de catégorisation groupée apparaît uniquement lorsqu’au moins une écriture est cochée.**
- Choisir une catégorie et cliquer sur **Appliquer à la sélection** : la catégorie remplit les sélecteurs individuels des lignes cochées, sans enregistrer à ce stade. Les choix sur les autres lignes restent inchangés.
- La sélection est décochée après l’application ; la barre se masque. Le compteur en bas indique le nombre de lignes prêtes à enregistrer.
- Cliquer sur **Vérifier les affectations de cette page** pour obtenir **une seule confirmation** de l’ensemble des choix, qu’ils aient été faits individuellement ou en groupe. L’enregistrement demeure atomique et refuse les écritures déjà catégorisées.
- Aucune modification de la page native « Liste écritures » ; la barre groupée existante sur cette page fonctionne comme en v0.2.1.

## Modifications v0.2.1 — intégration à l’interface

- La navigation vers « Écritures sans catégorie » passe **uniquement par le menu latéral Banques | Caisses**, sans bouton supplémentaire dans la liste native.
- Le lien est désormais un **sous-menu du groupe Banques | Caisses**, et un script léger repositionne visuellement l’entrée **juste après « Liste écritures/catégories »** pour le gestionnaire de menus standard Dolibarr 22 (Eldy). Pour un autre thème/gestionnaire, l’entrée reste dans le groupe bancaire, mais sa position exacte n’est pas garantie.
- Dans la liste native des écritures, la **barre de catégorisation groupée est entièrement masquée tant qu’aucune écriture n’est cochée**. Elle apparaît lors de la première sélection et disparaît lorsqu’on décoche tout.
- Toutes les opérations de sélection et d’affectation restent inchangées.

## Nouveauté v0.2.0 — Écritures sans catégorie

Une page dédiée permet de **catégoriser plusieurs écritures, chacune avec une catégorie différente**, sans ouvrir leurs fiches :

- Accès depuis **Banques | Caisses → Écritures sans catégorie**, dans le menu latéral, immédiatement après « Liste écritures/catégories » avec le gestionnaire de menus standard.
- Affichage uniquement des écritures **ne possédant aucune catégorie**. Une écriture ayant déjà une catégorie ne figure pas dans cette liste.
- Filtres par **année d'opération** (année vide = toutes les années) et **compte bancaire** (tous par défaut).
- **50 écritures par page** ; navigation entre pages ; accès à la fiche native en cliquant sur la référence.
- Un **sélecteur indépendant** de catégorie sur chaque ligne. Choix par défaut : « — Ne rien modifier — ».
- Bouton **« Vérifier les affectations de cette page »** : affiche une page de confirmation regroupant uniquement les lignes dotées d'une catégorie choisie.
- Un bouton **« Confirmer toutes les affectations »** enregistre le lot. Les lignes sans choix sont ignorées.
- Une validation s'applique uniquement à la **page affichée** ; pour traiter une autre page, il faut la sélectionner puis confirmer séparément.
- En cas d'échec, **aucun ajout du lot n'est enregistré** (transaction SQL et rollback).
- Les catégories et les droits sont revérifiés côté serveur au moment de la confirmation. Si une écriture a entre-temps été catégorisée, le lot est refusé.
- Aucun montant, aucune date et aucune catégorie existante ne sont modifiés par cette nouvelle page.

## Fonction préservée depuis la v0.1.0 — Catégorisation groupée

Sur **Banques | Caisses → Liste des écritures** (`/compta/bank/bankentries_list.php`) :

1. Filtrer et cocher une ou plusieurs écritures de la page.
2. La barre « Catégorisation groupée » apparaît ; choisir une catégorie unique.
3. Cliquer sur « Affecter la catégorie » et confirmer.

Cette action **ajoute** la catégorie aux écritures sélectionnées, sans supprimer leurs catégories existantes. Les doublons sont ignorés. La sélection ne dépasse pas 250 écritures ni la page courante. Le mode de rapprochement n'est pas modifié.

## Prérequis

- Dolibarr 22.x avec **Banques et Caisses** et **Catégories** activés.
- Droits de **modification des banques** et **lecture des catégories** (`banque->modifier` et `categorie->lire`).
- Accès au déploiement des modules externes sur l'hébergement.

## Mise à jour depuis v0.3.0

1. Conserver la version actuelle et une sauvegarde permettant de restaurer les données.
2. Dans **Configuration → Modules/Applications**, désactiver **BankBulkCategory** (ne pas supprimer les données Dolibarr).
3. Via **Déployer/Installer un module externe**, envoyer `module_bankbulkcategory-0.3.2-menu-corrige.zip`.
4. Réactiver **BankBulkCategory** pour mettre à jour le sous-menu et les scripts.
5. Dans **Banques | Caisses**, ouvrir **Écritures sans catégorie** depuis le menu latéral. Si le menu ne se met pas à jour, actualiser la page ou vider le cache du navigateur après réactivation.
6. Tester l'affectation sur deux ou trois lignes d'essai, puis vérifier dans les fiches natives.

**Le module ne crée aucune table.** Il ne modifie pas les fichiers du cœur Dolibarr. Les catégories enregistrées restent présentes en cas de désactivation.

## Technique

- Répertoire : `custom/bankbulkcategory`.
- Liste native : hook `printFieldPreListTitle`, contexte `banktransactionlist`, script `js/selection.js`. Menu latéral : sous-menu Dolibarr et script `js/menu-032.js` chargé par `module_parts["js"]`.
- Nouvelle page : `uncategorized.php`, script `js/uncategorized.js` (sélection groupée, préremplissage des catégories et compteur des lignes choisies).
- Association en base : `llx_category_bankline (lineid, fk_categ)` avec le préfixe réel de l'installation.
- Filtrage des comptes par les **entités autorisées** ; catégories de type `Categorie::TYPE_BANK_LINE` (valeur `8` dans Dolibarr 22).
- La nouvelle page refuse une catégorie invalide, un ID absent de la page visible, un lot dépassant 50 lignes et une écriture déjà catégorisée. Validation finale depuis une sélection temporaire en session (expiration : 15 min), avec jeton CSRF Dolibarr.
- Modules indépendants : Statistiques bancaires n'est pas modifié.
- Identifiant de module local **540288** non réservé officiellement ; vérifier les conflits avant toute diffusion publique.

## Vérifications réalisées

- Vérification des points d'extension et des tables sur le code de Dolibarr 22.0.
- `php -l` sur tous les fichiers PHP, `node --check` sur les scripts JS.
- Simulation locale des filtres, de la pagination, de l'affectation de catégories différentes sur une page, d'un rejet pour une écriture déjà modifiée, et du rollback de la totalité d'un lot en cas d'erreur simulée.
- **Aucune exécution sur l'instance DoliAsso de production pour cette nouvelle version** : effectuer le premier essai sur un petit lot.

Licence : GPL-3.0-or-later.

### Retrait du correctif de compatibilité

Quand DoliAsso aura mis à jour Dolibarr, vérifier sur une instance de test avec le module désactivé que la fiche native présélectionne toutes les catégories et conserve les liens après modification, y compris sans accès au sélecteur. Vérifier également le rapprochement et le retrait volontaire. Si ces tests passent, retirer le hook bankline et ses deux méthodes de protection dans la prochaine version. Le préchargement natif apparaît dans les sources 22.0.5.
