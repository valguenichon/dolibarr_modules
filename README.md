# Modules Dolibarr

Dépôt de référence des modules Dolibarr personnalisés de l'association Press Start Retro Gaming. Chaque module est indépendant et son répertoire contient ses sources complètes.

## Modules

| Module | Sources et documentation | Version de référence |
| --- | --- | --- |
| Statistiques bancaires | [statistiquesbancaires/](statistiquesbancaires/) : indicateurs annuels, catégories, comparaison annuelle, graphiques mensuels, exclusions temporaires ou mémorisées et export CSV | [0.4.2 · ZIP](https://github.com/valguenichon/dolibarr_modules/releases/download/statistiquesbancaires-v0.4.2/module_statistiquesbancaires-0.4.2.zip) |
| Catégorisation groupée | [bankbulkcategory/](bankbulkcategory/) : ajout ou remplacement en lot, correction des écritures sans catégorie ou à catégories multiples et protection de la fiche bancaire | [0.4.1 · ZIP](https://github.com/valguenichon/dolibarr_modules/releases/download/bankbulkcategory-v0.4.1/module_bankbulkcategory-0.4.1.zip) |
| DoliDrive Connect | [dolidriveconnect/](dolidriveconnect/) · connexion individuelle à Google Drive, sélection multiple et import dans la GED ou les formulaires compatibles | [0.9.0 · ZIP](https://github.com/valguenichon/dolibarr_modules/releases/download/dolidriveconnect-v0.9.0/module_dolidriveconnect-0.9.0.zip) |
| Rapproassist | [rapproassist/](rapproassist/) · rapprochement bancaire mensuel, analyse des justificatifs locaux ou issus de DoliDrive Connect, simulation et validation | [0.21.3 · ZIP](https://github.com/valguenichon/dolibarr_modules/releases/download/rapproassist-v0.21.3/module_rapproassist-0.21.3.zip) |

## Installation

Version cible : **Dolibarr 22.0.2**, hébergement DoliAsso. Les modules bancaires utilisent les catégories natives des écritures bancaires. Tous les modules fonctionnent sans modifier le cœur de Dolibarr.

1. Consulter le README du module et sauvegarder l'installation et les données.
2. Copier son répertoire complet dans `htdocs/custom/`, ou créer un ZIP en conservant ce répertoire comme unique racine, puis utiliser **Configuration → Modules/Applications → Déployer/installer un module externe**.
3. Activer le module et vérifier les droits décrits dans sa documentation. Pour DoliDrive Connect, suivre l’assistant de configuration Google puis associer son compte individuel.
4. Tester sur un petit périmètre avant utilisation courante.

Pour une mise à jour, suivre les précautions du README du module, notamment le remplacement des fichiers avant désactivation des anciennes versions de BankBulkCategory et la réactivation nécessaire aux changements de menu.

## Référence des sources

Sources initiales : `module_statistiquesbancaires-0.3.2-alignement.zip` et `module_bankbulkcategory-0.3.2-menu-corrige.zip`. Le propriétaire a confirmé la provenance des dossiers locaux utilisés pour cette publication ; les ZIP originaux ne sont pas conservés ici.

Le correctif CSS de Statistiques bancaires centre les cases des filtres par rapport aux boutons, sans modification des calculs ni des graphiques. Après remplacement des fichiers, actualiser le navigateur sans cache.

Pour les prochaines évolutions, partir de la dernière version du dépôt, préserver les fonctionnalités validées, effectuer les contrôles pertinents et documenter les changements. Une évolution fonctionnelle doit faire évoluer le numéro de version.

Les vérifications de syntaxe et de structure ne remplacent pas un essai sur Dolibarr/DoliAsso. Consulter les limites et les vérifications historiques dans le README de chaque module.

Licence déclarée dans les sources : **GPL-3.0-or-later**.
