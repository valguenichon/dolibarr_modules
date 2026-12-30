# Statistiques bancaires pour Dolibarr — version 0.4.2

Extension expérimentale, dédiée à Dolibarr 22.x, conçue pour un hébergement de type DoliAsso. **Aucun accès réel à une instance Dolibarr 22.0.2/DoliAsso n'a été utilisé pour les tests.**

## 0.4.2 — Exclusions de catégories (issue #2)

Installer module_statistiquesbancaires-0.4.2.zip via Configuration → Modules/Applications → Déployer/installer un module externe. Recharger sans cache. Pas de nouvelle table, de modification des écritures ou de réactivation nécessaire depuis 0.3.2.

- Déplier « Catégories à exclure », cocher une ou plusieurs catégories, éventuellement « Non classé ». Les changements de catégorie, année, compte, comparaison et virements actualisent la vue automatiquement avec JavaScript. Une pastille bleue indique le nombre d’exclusions actives. Son infobulle liste les catégories et précise si la sélection est mémorisée. Le panneau conserve son ouverture et sa position. Une nouvelle ouverture depuis le menu reprend les préférences enregistrées.
- « Mémoriser » enregistre uniquement les exclusions pour cet utilisateur et cette entité dans les préférences Dolibarr. « Rétablir » annule les choix temporaires. « Tout effacer » efface aussi les préférences enregistrées. Les deux actions conservent les autres filtres. Un autre choix temporaire ne remplace pas les préférences.
- Les mêmes exclusions s’appliquent aux indicateurs, graphiques, tableaux, détails et CSV des deux années. Exporter le CSV utilise la sélection du formulaire sans l’enregistrer.
- Une écriture reste comptée une seule fois si elle conserve au moins une catégorie. La répartition en centimes est faite avant exclusion. Par exemple, exclure une des deux catégories d’une dépense de 80 € laisse 40 € dans le bilan filtré. Les soldes filtrés ne correspondent donc plus nécessairement au relevé complet.

## Fonctionnalités

- Graphiques des recettes et dépenses par catégories des écritures bancaires, année civile sélectionnable.
- Graphique des flux mensuels et tableau détaillé.
- Filtrage par compte bancaire et export CSV (UTF-8, séparateur `;`).
- Virements internes reconnus par Dolibarr (`llx_bank_url.type = banktransfert`) exclus par défaut.
- Écritures sans catégorie affichées en « Non classé ».
- Si plusieurs catégories sont affectées à une écriture, allocation **égale** du montant en centimes : le total ne peut pas être artificiellement doublé. Les quantités d'écritures « liées » peuvent, elles, se répéter entre catégories.
- Vérification des droits natifs de lecture banques **et** catégories ; aucune modification des données bancaires, aucune table supplémentaire, aucune API externe.

## Nouveauté de la version 0.3.2 : graphique mensuel affiné

- **Mode une seule année** : retour à des **barres côte à côte** par mois (une barre Recettes et une barre Dépenses).
- **Mode comparaison** : conservation des **barres empilées** côte à côte par mois (une pile par année).
- Aucun changement sur les diagrammes en anneau, le tableau comparatif ni l’export CSV.

**Mise à jour depuis la version 0.3.1 :** téléverser la nouvelle archive puis recharger la page sans cache navigateur. Aucune réactivation du module n'est normalement nécessaire.

## Nouveauté de la version 0.3.1 : barres empilées mensuelles

- Une seule année : **une barre empilée par mois**, recettes en bas et dépenses au-dessus.
- Deux années : **deux barres empilées côte à côte par mois**, teintes vives pour l'année principale et teintes claires pour l'année de comparaison.
- L'échelle est calculée sur le maximum de **recettes + dépenses du même mois et de la même année** afin de représenter fidèlement la hauteur totale de chaque barre.
- Les montants au survol et le tableau mensuel détaillé restent disponibles. Les autres graphiques, filtres, bilans et exports sont inchangés.
- Ce graphique compare le volume des flux entrants et sortants ; **la hauteur totale n'est pas le solde net**.

**Mise à jour depuis la version 0.3.0 :** téléverser la nouvelle archive puis recharger la page sans cache navigateur. Aucune réactivation du module n'est requise si le menu existe déjà.

## Nouveauté de la version 0.3.0 : comparaison de deux années

- **Une seule année à l'ouverture**, comme dans la version précédente. Cocher « Comparer avec », choisir l'année de comparaison, puis cliquer sur « Actualiser » pour charger les deux périodes.
- Le compte bancaire sélectionné et l'option relative aux virements internes s'appliquent **à l'identique aux deux années**.
- Cartes de synthèse : valeurs des deux années affichées séparément.
- Recettes et dépenses par catégorie : **un diagramme en anneau par année, côte à côte**, avec une couleur stable pour une catégorie identique sur les deux diagrammes.
- Évolution mensuelle (en 0.3.1) : un graphique mensuel en **barres empilées**, recettes et dépenses par année. Tableau détaillé mensuel élargi.
- Récapitulatif : colonnes recettes, dépenses, solde et écritures liées pour chacune des deux années, plus **écart de solde** (année principale − année comparée). L'ensemble des catégories présentes dans l'une ou l'autre année est affiché, même avec des valeurs à zéro.
- Export CSV : mêmes colonnes comparatives et mêmes écarts. L'export utilise directement les valeurs des filtres du formulaire, y compris une comparaison nouvellement cochée.
- « Non classé » : des liens distincts donnent accès au détail des écritures **de chaque année**, sans fusionner les deux listes.
- Aucune nouvelle table, aucun droit supplémentaire, aucune API ni ressource graphique externe. Les données bancaires restent **en lecture seule**.

**Mise à jour depuis la version 0.2.2 :** téléverser le ZIP 0.3.0 depuis « Déployer/Installer un module externe », puis actualiser la page avec `Cmd + Maj + R`. Le menu étant inchangé, **aucune désactivation/réactivation n'est normalement nécessaire**. Si la version 0.3.0 ne s'affiche pas dans la liste des modules, vérifier que l'écrasement des fichiers a réussi. Les données bancaires sont conservées.

La comparaison accepte deux années distinctes. Si la même année est sélectionnée deux fois, le module remplace l'année comparée par l'année voisine et affiche un avertissement. Le calcul d'écart reste centime exact et les agrégats n'effectuent pas de somme de devises différentes.

**Tests locaux** : exécution PHP du mode simple et comparatif, regroupement de quatre séries, union des catégories, écriture portant deux catégories, tests d'exclusion/inclusion de virements internes, total CSV, jeu d'écritures 2024/2025, liens non classés, interaction du sélecteur dans Chromium. Ces tests ne remplacent pas une validation sur l'instance DoliAsso.

## Nouveauté de la version 0.2.2

- Le module **ne crée plus d’onglet supérieur** « Statistiques bancaires ».
- Une entrée latérale **« Statistiques »** avec une icône native de graphique est ajoutée dans **Comptabilité** (`mainmenu=accountancy`) au niveau des entrées principales, après les entrées natives de la rubrique dans le menu standard Dolibarr.
- Les liens internes, les filtres et l’export CSV conservent le contexte de navigation Comptabilité.
- Correction de la signature des appels `_remove(array(), $options)` lors de l'activation et de la désactivation. Les données bancaires ne sont pas modifiées.

### Mise à jour depuis la version 0.2.1 (important)

1. **Téléverser le ZIP v0.2.2 alors que le module est encore actif** : cela remplace le descripteur PHP erroné qui rendait sa désactivation susceptible d'échouer dans Dolibarr 22.
2. Vérifier que la version **0.2.2** apparaît dans la liste des modules.
3. **Désactiver**, puis **réactiver** « Statistiques bancaires » : cette étape supprime l'ancien menu supérieur en base et enregistre le nouveau lien latéral.
4. Recharger l’interface (sur Mac, `Cmd + Maj + R`) puis ouvrir le menu **Comptabilité**. Vérifier que « Statistiques » apparaît et que l'ancien onglet supérieur a disparu.
5. En cas d'erreur de désactivation ou d'activation, ne pas supprimer le module manuellement ; transmettre le message d'erreur exact et conserver la copie du ZIP précédent.

La nouvelle entrée dépend des droits natifs **Banque/Caisse : lire** et **Catégories : lire**. Elle s'appuie sur le gestionnaire de menus standard (Eldy) de Dolibarr ; sa position exacte peut varier avec un autre thème ou gestionnaire de menus.

## Nouveauté de la version 0.2.1

- Vocabulaire harmonisé dans l’interface : « catégorie » remplace « tag » dans les titres, boutons, liens et notes explicatives.
- Aucune modification du fonctionnement ou des calculs de la version 0.2.0.

## Nouveautés de la version 0.2.0

- Le libellé « Non classé » dans les légendes et le récapitulatif est cliquable.
- Un lien « Voir les N écritures non classées » ouvre une liste détaillée (date, libellé, compte, recette/dépense), **dans le périmètre année / compte / virements internes sélectionné**.
- Chaque ligne ouvre sa fiche native Dolibarr dans un nouvel onglet (`/compta/bank/line.php?rowid=...`). L'affectation de la catégorie a lieu uniquement dans Dolibarr avec les droits habituels de modification bancaire. Le module ne réalise aucune écriture.
- Liste triée par date décroissante, paginée à 50 opérations, avec rafraîchissement pour constater le reclassement.
- Aucun droit supplémentaire, aucune table, aucune migration de données.

### Mettre à jour depuis la version 0.1.0 ou 0.2.0

1. Conserver une copie de l'archive précédente et vérifier qu'une restauration reste possible.
2. Dans Dolibarr, ouvrir « Déployer/Installer un module externe » et envoyer le ZIP 0.2.2. Vérifier que le serveur accepte l'écrasement des fichiers dans le répertoire existant `custom/statistiquesbancaires`.
3. Si nécessaire, désactiver puis réactiver « Statistiques bancaires ». Cette version ne nécessite aucune migration de données.
4. Vérifier que la version 0.2.2 est indiquée dans la liste des modules, puis ouvrir « Non classé » et une fiche bancaire.
5. Si l'hébergement refuse la mise à jour du module existant, ne pas supprimer les données ; demander à l'hébergeur la procédure autorisée pour remplacer les fichiers du module.

**Attention :** des utilisateurs de Dolibarr 22.x ont signalé une anomalie d'affichage du champ catégories sur la fiche native d'une écriture bancaire (issue Dolibarr #36907). Le module n'altère pas cette fiche. En cas de sélection vide sur une écriture déjà catégorisée, éviter de la sauvegarder avant vérification.

## Installer sur DoliAsso

1. Faire une sauvegarde récente de Dolibarr, ou confirmer la disponibilité d'une restauration chez l'hébergeur.
2. Dans **Accueil > Configuration > Modules/Applications > Déployer/installer un module externe**, envoyer l'archive ZIP **sans la décompresser**.
3. Si l'envoi réussit, retrouver « Statistiques bancaires » dans les modules disponibles et l'activer.
4. Se reconnecter ou actualiser l'interface ; une entrée **Statistiques** apparaît dans le menu latéral **Comptabilité** pour les utilisateurs ayant les droits de lecture « Banque/Caisse » et « Catégories ».
5. Choisir une année et, si nécessaire, un compte bancaire ; comparer le bilan avec le relevé Dolibarr de la même période.

Si DoliAsso refuse l'archive ou interdit l'écriture dans `custom/`, contacter l'hébergeur : l'onglet d'installation seul ne suffit pas à garantir cette autorisation.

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

> Correctif de présentation (version 0.2.2 maintenue) : ajout de l’icône native « stats » au menu latéral. Après téléversement, désactiver puis réactiver le module pour actualiser l’entrée enregistrée en base.
