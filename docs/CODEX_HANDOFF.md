# Contexte de reprise pour Codex — Dolibarr / Press Start Retrogaming

**Date de synthèse : 28 décembre 2026.** Ce document condense la conversation de conception, de développement et de déploiement des modules Dolibarr. Il ne contient pas les sources : elles sont dans les répertoires du dépôt. **Lire le code et les README réels avant toute modification.**

## 1. Environnement et dépôt

- Association : **Press Start Retrogaming**, dont les activités portent sur la conservation, la démonstration et la médiation du patrimoine vidéoludique.
- ERP : **Dolibarr 22.0.2**, hébergé sur **DoliAsso** (pas d'accès direct à l'environnement de production pour les tests précédents).
- Dépôt central et unique : **https://github.com/valguenichon/dolibarr_modules** (branche `main`).
- Organisation voulue : **un répertoire par module**, avec son README et ses sources. Ne pas créer de dépôts séparés.
- Au 28 décembre 2026, la racine du dépôt contient effectivement `README.md`, `statistiquesbancaires/` et `bankbulkcategory/` (vérifié via GitHub). L'affirmation historique « dépôt vide / publication échouée » est **obsolète**.
- Les modules doivent rester indépendants et ne pas modifier le cœur de Dolibarr ; tenir compte des droits et des entités Dolibarr.

## 2. Module existant : `statistiquesbancaires/` — v0.3.2

Module **Statistiques bancaires**, **lecture seule**, menu latéral **Comptabilité → Statistiques**, sans nouvel onglet supérieur.

Fonctions existantes et validées en conception :
- Sélection d'une année et d'un compte bancaire ; exclusion des virements internes par défaut, inclusion facultative.
- Cartes de recettes, dépenses, solde, nombre d'écritures.
- Répartition recettes et dépenses par **catégories natives des lignes bancaires** ; anneaux et tableau récapitulatif.
- « Non classé » cliquable : ouvre les écritures concernées selon les mêmes filtres.
- Export CSV ; agrégation en centimes et répartition d'un montant entre catégories multiples sans le doubler.
- **Comparaison optionnelle de deux années** : une seule année au chargement ; mêmes filtres pour les deux périodes ; anneaux **côte à côte** (jamais superposés), couleurs de catégories cohérentes ; colonnes recettes/dépenses/solde/écritures pour chaque année, écart de solde = année principale − année comparée ; CSV comparatif et liens « Non classé » séparés.
- **Graphique mensuel, décision finale :**
  - **Une année : deux barres côte à côte** par mois, une recettes bleue et une dépenses orange ; maximum de l'échelle fondé sur la plus grande série individuelle.
  - **Deux années : deux barres empilées côte à côte** par mois, une pile par année ; recettes en bas et dépenses au-dessus, couleurs secondaires plus claires pour l'année comparée ; hauteur totale = recettes + dépenses, **pas** le solde net.
- Dernier correctif v0.3.2 : centrer verticalement les cases « Comparer avec » et « Inclure les virements internes » par rapport aux boutons « Actualiser » / « Exporter le CSV ». Dernière archive à l'origine de la publication : `module_statistiquesbancaires-0.3.2-alignement.zip`.
- Les tests décrits dans le README sont **locaux** ; aucune validation automatisée sur l'instance DoliAsso n'est prouvée.

## 3. Module existant : `bankbulkcategory/` — v0.3.2

Module **Catégorisation groupée des écritures bancaires**, menu **Banques | Caisses → Écritures sans catégorie**.

- Depuis la **liste native des écritures** : sélectionner des lignes puis appliquer une catégorie commune. La barre d'action ne s'affiche qu'avec une sélection. Ajout sans suppression des catégories existantes ; confirmation.
- Page **Écritures sans catégorie** : filtres année/compte, pagination, sélecteur individuel par ligne, cases à cocher et action groupée de préremplissage, puis vérification et confirmation collective par page ; contrôles côté serveur et transaction/rollback.
- Correctifs v0.3.2 : signature correcte de `_remove(array(), $options)`, réactivation propre du module, récupération correcte du chemin `/custom`, repositionnement et **alignement non indenté** de l'entrée du menu dans Dolibarr 22. Dernière archive d'origine : `module_bankbulkcategory-0.3.2-menu-corrige.zip`.
- Préserver les droits natifs, les contrôles d'entité et la sûreté des mises à jour ; tester soigneusement avant toute écriture en base.

## 4. Nouveau besoin : statistiques de fonctionnement associatif (priorité actuelle)

L'utilisateur veut un **tableau de bord associatif non financier**, en complément des statistiques bancaires, qui permette le suivi annuel et les comparaisons.

### A. Adhérents

- Évolution du nombre d'adhérents **à jour** au fil des années, idéalement avec historique mensuel / situation au 31 décembre.
- Nouvelles adhésions, renouvellements, adhésions expirées / départs, taux de renouvellement.
- Ventilation entre adhérents ordinaires et **adhésions de soutien**, à distinguer.
- Éviter les doubles comptes entre personnes et renouvellements/cotisations.
- Lire les données natives Dolibarr des membres, adhésions et cotisations ; **vérifier le modèle de données et la qualité de l'historique** avant de choisir les requêtes. Prévoir le cas des historiques incomplets.

### B. Prestations / événements / animations

**Situation actuelle confirmée par l'utilisateur :** il utilise uniquement les **propositions commerciales et les factures**, **pas** les commandes, les projets ni les fiches d'intervention pour suivre les prestations.

Problème métier : certaines activités et prestations **gratuites/offertes** (actions caritatives, partenariats, médiation) ne sont pas référencées dans Dolibarr. Les propositions et factures ne suffisent donc pas à quantifier l'activité réelle.

Principes validés dans l'échange :
- **Proposition** = ce qui est proposé ; **prestation réalisée** = activité effectivement tenue, **facture** = ce qui est facturé.
- **Pas de factures fictives à zéro** pour comptabiliser les actions gratuites.
- Ne pas compter une proposition acceptée comme une prestation réalisée avant confirmation de réalisation.
- Établir un **registre unique des activités/prestations réalisées**, payantes ou gratuites, avec lien **facultatif** aux tiers, propositions et factures existantes ; éviter les doubles saisies.
- Champs candidats : date ou plage de dates, organisme/tiers éventuel, titre, catégorie d'activité (exposition, atelier, animation, conférence, médiation...), modalité (payante / gratuite / partenariat), statut (prévue / réalisée / annulée), lieu/commune, durée, nombre de participants, bénévoles impliqués et volume horaire, référence de devis/facture facultative.
- Définir deux unités pour éviter toute ambiguïté : **événement** (p. ex. exposition sur deux jours) et **séance/prestation réalisée** (p. ex. quatre ateliers dans cet événement).
- Statistiques attendues : total annuel, payantes vs gratuites, évolution annuelle/mensuelle, durée d'intervention, publics touchés, typologies d'activité, partenaires bénéficiaires et territoires ; éventuellement récurrence des partenariats.

### C. Autres pistes d'indicateurs à étudier, sans tout développer immédiatement

- **Bénévolat** : bénévoles actifs, heures cumulées, interventions par bénévole, suivi du temps de préparation.
- **Impact culturel et social** : manifestations gratuites, publics scolaires, médiation auprès des publics éloignés, participants estimés.
- **Partenaires** : nouvelles structures, partenaires récurrents.
- **Patrimoine vidéoludique** : matériels inventoriés, acquis, restaurés ou remis en service, matériels mobilisés dans les événements.
- **Prêts de matériel** : volumes, durées, usages ; possibilité future d'intégration avec l'outil d'inventaire plutôt que double saisie.
- **Communication** : vidéos/publications et audiences, en seconde phase.

## 5. Choix d'architecture à instruire, PAS encore tranché

Avant de développer un troisième module, **évaluer le module natif « Fiches d'interventions » de Dolibarr 22.0.2** et les champs complémentaires/extrafields : couvre-t-il proprement les prestations offertes, les dates, durées, organismes, séances, statuts et liens avec les propositions/factures ?

Autres modules natifs évoqués :
- **Agenda** pour la planification, pas comme preuve automatique d'une prestation réalisée.
- **Projets et tâches** en option si l'association veut suivre les préparatifs et les heures de bénévolat.
- **Commandes clients** : non nécessaires au fonctionnement actuel.

Cas tests pour la faisabilité :
1. Une animation **facturée**, liée à une proposition commerciale.
2. Une animation **offerte** à un organisme, sans facture.
3. Une manifestation **organisée directement par l'association**, sans tiers commanditaire.

Si le natif couvre les trois cas avec des données exploitables et sans saisie redondante, construire le futur tableau de bord au-dessus de ces fiches. Sinon, proposer un **registre d'activités personnalisé**, avec sa propre modélisation, mais réutilisant les objets natifs appropriés.

Le tableau de bord pressenti (« Pilotage associatif ») serait **distinct** des statistiques bancaires, avec affichage par année et comparaison facultative, graphiques et tableaux. Commencer par adhérents et activités ; bénévolat dans une phase ultérieure.

## 6. Attentes de travail pour Codex

1. **Commencer par inspecter le dépôt courant**, les deux README et les sources : ne pas se baser sur d'anciens ZIP ni sur l'affirmation dépassée d'un dépôt vide.
2. Pour le **nouveau besoin**, effectuer d'abord une **analyse technique de Dolibarr 22.0.2**, notamment tables membres/cotisations, module Interventions, extrafields et liens vers devis/factures.
3. Proposer une **architecture et un schéma de données minimal**, avec règles de comptage et stratégie de reprise des prestations historiques ; privilégier les capacités natives lorsqu'elles répondent réellement au besoin.
4. Mettre en avant les compromis (interventions avec/sans tiers, événement vs séance, temps bénévoles, historique des cotisations, droits, suppression/annulation).
5. **Ne pas créer de troisième module ni modifier les deux modules existants avant validation explicite de la solution retenue.**
6. Une fois le développement autorisé : une fonctionnalité à la fois, tests PHP/SQL et de compatibilité, pas de modification du cœur Dolibarr, documentation et commit/PR clairs dans **le même dépôt**.

## 7. Périmètre et statut

- **Validé et présent dans GitHub** : les deux répertoires et leurs sources v0.3.2.
- **À étudier / décider** : comment enregistrer les activités réalisées, surtout gratuites, et comment reconstituer les adhésions historiques.
- **Non demandé à ce stade** : développement immédiat du tableau de bord ou d'un registre d'activités.

La conversation d'origine comporte des maquettes et des essais de ZIP ; considérer **le code actuel du dépôt et le besoin métier ci-dessus** comme point de départ. Si un détail reste ambigu, le signaler plutôt que d'inventer une règle.
