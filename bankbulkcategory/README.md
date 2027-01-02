# Catégorisation groupée 0.5.6

[Historique des versions](CHANGELOG.md)

Ce module permet de catégoriser plusieurs écritures depuis la liste bancaire et de contrôler les répartitions existantes.

## Prérequis

- Dolibarr 22.x avec **Banques et Caisses** et **Catégories** activés.
- Droits de **modification des banques** et **lecture des catégories** (`banque->modifier` et `categorie->lire`).
- Accès au déploiement des modules externes sur l'hébergement.

## Installation et mise à jour

Sauvegarder la base et la version installée. Dans **Configuration → Modules/Applications → Déployer/installer un module externe**, envoyer `module_bankbulkcategory-0.5.6.zip`. Pour une mise à jour, remplacer les fichiers avant de désactiver le module, puis le réactiver pour enregistrer le menu et le hook `bankline`. Actualiser le navigateur sans cache.

Fermer les anciennes fiches et rouvrir une écriture connue. Vérifier la présélection, la conservation après modification et le refus du retrait sans confirmation.

L’activation crée les tables complémentaires **llx_bank_category_split** et **llx_bank_category_vat** avec le préfixe de votre installation. Le compte SQL doit pouvoir créer ces tables. La désactivation conserve les répartitions. Il ne modifie pas les fichiers du cœur Dolibarr. Les catégories enregistrées restent présentes en cas de désactivation.

## Liens de catégorie introuvables

« Vérifier » ouvre la ventilation en conservant les catégories disponibles. Un lien dont la catégorie est absente de la base peut être retiré après confirmation à l’enregistrement individuel ou lors du remplacement en lot après vérification des colonnes Avant et Après. Une catégorie existante hors du périmètre bancaire autorisé maintient la lecture seule. La consultation, la mise à jour du module et la fermeture de la fenêtre ne modifient aucune association.

## Saisie HT et TVA non récupérable

Réactiver le module après la mise à jour depuis la 0.5.0. Les montants TTC existants sont conservés sans conversion. La table de détail conserve la révision, les bases HT positives en centimes, les taux en centièmes de pourcentage et les corrections d’arrondis. Les deux tables et les liens natifs sont mis à jour dans la même transaction.

Sélectionner **Saisie HT** en haut de la fenêtre. Une ventilation HT enregistrée se rouvre dans ce mode. Les catégories déjà liées sont reprises. Sans taux connu, choisir le taux pour obtenir une proposition de HT à partir du TTC. Vérifier les montants proposés sur la facture, surtout si les anciennes catégories étaient réparties à parts égales. Aucune lecture des justificatifs ni apprentissage du commerçant dans cette version.

Une ligne par couple catégorie et taux. Choix proposés de 0 %, 2,1 %, 5,5 %, 10 % et 20 %. Une ligne supplémentaire reprend le taux précédent et, si possible, la base restante. Le module calcule la TVA par taux puis distribue les centimes résiduels selon les plus grands restes. Les champs par taux permettent une correction d’arrondi limitée à un centime par ligne du groupe. **Recalculer la TVA** supprime ces corrections. Limites de 250 lignes et 50 millions d’unités monétaires HT par écriture, PHP 64 bits.

La somme TTC doit correspondre exactement à l’écriture. Les catégories sont regroupées en TTC, même pour une seule catégorie avec plusieurs taux. Enregistrer en mode TTC à la place du détail HT le supprime après confirmation.

## Ventiler une écriture

Dans la liste bancaire hors rapprochement, cliquer sur **Ventiler…** ou sur le nombre de catégories. Les écritures déjà rapprochées restent accessibles. Le survol indique les montants enregistrés. La fenêtre affiche la date et la référence de l’écriture. Saisir des montants positifs, y compris pour un débit. Ajouter une catégorie reprend le reste disponible. L’ajustement de la dernière ligne et la répartition à parts égales restent facultatifs. Pour revenir à une seule catégorie, retirer les autres, ajuster puis confirmer.

Les affectations multiples historiques restent inchangées. À l’ouverture, une répartition égale est proposée si aucun montant précis n’existe. Seul **Enregistrer** la rend effective. Les lots ignorent les ventilations enregistrées. Les vues **Ventilations complètes** et **Ventilations incohérentes** permettent de les vérifier et de les modifier individuellement. Une modification externe du compte, du montant ou des catégories peut nécessiter une correction. Vérifier les liens actuels avant de confirmer.

La table complémentaire v1 conserve une ligne par couple écriture et catégorie, en centimes signés dans la devise du compte, avec entité, compte, révision, auteur et date. En saisie TTC seule, une catégorie unique utilise uniquement le lien natif. Aucun mouvement bancaire supplémentaire n’est créé. Les montants nuls ou non représentables au centime ne sont pas ventilables. Statistiques bancaires 0.4.2 continue à répartir les montants à parts égales. Éviter de modifier ces associations dans les autres extensions en attendant leur mise à jour.

## Filtrer la liste bancaire

Dans **Liste écritures** et **Liste écritures/catégories**, le sélecteur **Catégorisation** applique les six filtres à la recherche courante avant pagination. Par défaut, tous les états sont visibles. Changer de filtre revient à la première page. La croix de réinitialisation efface aussi ce critère. Les compteurs suivent les critères natifs si les comptages complets sont actifs. Le filtre est absent du rapprochement bancaire.

## Catégorisation et contrôle

- Liste native : cocher des lignes, choisir une catégorie puis Ajouter (par défaut) ou Remplacer toutes les catégories. Vérifier Avant et Après. Ajouter conserve les autres liens et ignore les doublons. Remplacer conserve uniquement la cible, même si elle était déjà présente.
- **Catégories à vérifier** ouvre « À vérifier » par défaut. Cette vue regroupe sans doublon les écritures sans catégorie, à catégories multiples sans ventilation, avec une référence introuvable ou inaccessible et celles dont la ventilation est incohérente.
- **Catégories introuvables** isole les écritures liées à au moins un identifiant absent de la table des catégories. Une catégorie existante hors périmètre reste protégée.
- Les six compteurs portent sur le compte et l’année filtrés, toutes pages confondues. Une écriture peut relever de plusieurs filtres. Les ventilations enregistrées se corrigent individuellement. Un remplacement collectif conserve uniquement la catégorie choisie après confirmation.
- Confirmation obligatoire, contrôle des liens sous transaction et annulation du lot en cas de conflit. Désactiver le module ne restaure pas les anciens liens.
- Essai conseillé sur une ligne A : ajouter B, répéter pour vérifier l’absence de doublon, contrôler A et B dans la vue multiple, puis conserver A. Contrôler aussi une ligne sans catégorie et une annulation.

## Protection de la fiche bancaire

Sur Dolibarr 22.0.2, le module charge la ligne avant affichage du sélecteur. Si des catégories existent, une sélection vide bloque la modification complète sauf confirmation explicite sur la fiche. Pour les écritures sans ventilation précise, pour tout retirer, vider la sélection et cocher la confirmation. Le rapprochement conserve son fonctionnement natif. Aucun lien déjà supprimé ne peut être reconstitué automatiquement.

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
