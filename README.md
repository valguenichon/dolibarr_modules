# Modules Dolibarr

Dépôt regroupant les modules Dolibarr personnalisés, chaque module étant conservé dans son propre répertoire.

## Modules prévus

| Module | Répertoire | Version de référence | Fonction |
| --- | --- | --- | --- |
| Statistiques bancaires | `statistiquesbancaires/` | 0.3.2 | Graphiques de recettes/dépenses par catégorie, comparaison annuelle, export CSV |
| Catégorisation groupée | `bankbulkcategory/` | 0.3.2 | Affectation groupée de catégories aux écritures et traitement des écritures sans catégorie |

## Installation

Une fois les sources présentes, chaque répertoire correspond à un module externe Dolibarr. Pour préparer un ZIP installable, archiver le répertoire complet en conservant son nom comme racine de l'archive.

Version cible : **Dolibarr 22.0.2**.

Les modules sont indépendants et ne nécessitent pas de modification du cœur de Dolibarr.
