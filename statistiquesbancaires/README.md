# Statistiques bancaires 0.4.2

[Historique des versions](CHANGELOG.md)

Cette extension pour Dolibarr 22.x compare deux années civiles et présente les flux bancaires par mois et par catégorie.

## Fonctionnalités

- Graphiques des recettes et dépenses par catégories des écritures bancaires, année civile sélectionnable.
- Graphique des flux mensuels et tableau détaillé.
- Filtrage par compte bancaire et export CSV (UTF-8, séparateur `;`).
- Virements internes reconnus par Dolibarr (`llx_bank_url.type = banktransfert`) exclus par défaut.
- Écritures sans catégorie affichées en « Non classé ».
- Si plusieurs catégories sont affectées à une écriture, allocation **égale** du montant en centimes : le total ne peut pas être artificiellement doublé. Les quantités d'écritures « liées » peuvent, elles, se répéter entre catégories.
- Vérification des droits natifs de lecture banques **et** catégories ; aucune modification des données bancaires, aucune table supplémentaire, aucune API externe.

## Installer sur DoliAsso

1. Faire une sauvegarde récente de Dolibarr, ou confirmer la disponibilité d'une restauration chez l'hébergeur.
2. Dans **Accueil > Configuration > Modules/Applications > Déployer/installer un module externe**, envoyer `module_statistiquesbancaires-0.4.2.zip` **sans la décompresser**.
3. Si l'envoi réussit, retrouver « Statistiques bancaires » dans les modules disponibles et l'activer.
4. Se reconnecter ou actualiser l'interface ; une entrée **Statistiques** apparaît dans le menu latéral **Comptabilité** pour les utilisateurs ayant les droits de lecture « Banque/Caisse » et « Catégories ».
5. Choisir une année et, si nécessaire, un compte bancaire ; comparer le bilan avec le relevé Dolibarr de la même période.

Si DoliAsso refuse l'archive ou interdit l'écriture dans `custom/`, contacter l'hébergeur : l'onglet d'installation seul ne suffit pas à garantir cette autorisation.

Après la mise à jour, recharger sans cache. Pas de nouvelle table, de modification des écritures ou de réactivation nécessaire depuis 0.3.2.

## Catégories à exclure

- Déplier « Catégories à exclure », cocher une ou plusieurs catégories, éventuellement « Non classé ». Les changements de catégorie, année, compte, comparaison et virements actualisent la vue automatiquement avec JavaScript. Une pastille bleue indique le nombre d’exclusions actives. Son infobulle liste les catégories et précise si la sélection est mémorisée. Le panneau conserve son ouverture et sa position. Une nouvelle ouverture depuis le menu reprend les préférences enregistrées.
- « Mémoriser » enregistre uniquement les exclusions pour cet utilisateur et cette entité dans les préférences Dolibarr. « Rétablir » annule les choix temporaires. « Tout effacer » efface aussi les préférences enregistrées. Les deux actions conservent les autres filtres. Un autre choix temporaire ne remplace pas les préférences.
- Les mêmes exclusions s’appliquent aux indicateurs, graphiques, tableaux, détails et CSV des deux années. Exporter le CSV utilise la sélection du formulaire sans l’enregistrer.
- Une écriture reste comptée une seule fois si elle conserve au moins une catégorie. La répartition en centimes est faite avant exclusion. Par exemple, exclure une des deux catégories d’une dépense de 80 € laisse 40 € dans le bilan filtré. Les soldes filtrés ne correspondent donc plus nécessairement au relevé complet.

## Calcul et exclusions

- Source : `llx_bank` (montants signés, `dateo` ou `datev` si absente), `llx_bank_account`, `llx_category_bankline`, `llx_categorie`, `llx_bank_url`.
- Les sommes sont calculées **en centimes arrondis** ; les autres devises ne sont pas converties. En présence de plusieurs devises, choisir un compte bancaire.
- Les mouvements internes ne sont exclus automatiquement **que s'ils ont été créés / liés via le mécanisme `banktransfert` de Dolibarr**. Des virements enregistrés manuellement comme de simples écritures peuvent rester inclus : les contrôler pour le bilan de l'association.
- Recettes et dépenses représentées : **flux bancaires** et non résultat fiscal/comptable (pas de créances non encaissées, provisions ni reclassements comptables automatiques).
- Les doublons de catégories sont filtrés sur l'identifiant de catégorie.

## Dépannage

- « Impossible de charger Dolibarr » : vérifier le déploiement sous `htdocs/custom/statistiquesbancaires`.
- Module invisible : vérifier le dossier `custom`, les droits de déploiement de l'hébergeur et que le ZIP possède un seul répertoire racine `statistiquesbancaires/`.
- Pas de menu : vérifier la réactivation après mise à jour, les modules Banque/Caisse et Catégories, ainsi que les droits de lecture du compte utilisateur.
- Montants non concordants : comparer les mêmes dates (date d'opération), devises, périmètres de comptes, éventuels virements internes manuels et écritures non catégorisées.
- En cas d'erreur SQL : désactiver le module et transmettre le message d'erreur **sans données sensibles** afin d'ajuster la compatibilité.

## Désinstallation

Désactiver le module via Configuration > Modules/Applications. Aucune table ni modification des écritures n'est à retirer. Le répertoire `custom/statistiquesbancaires` peut ensuite être supprimé par la procédure de l'hébergeur.

## Licence

GPL-3.0-or-later. Pas de code provenant de bibliothèques graphiques tierces ; graphiques SVG/CSS locaux.
