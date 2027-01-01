# Pilotage associatif

Le projet de tableau de bord annuel permettrait de comparer les adhésions et les activités d’une année à l’autre, indépendamment des statistiques bancaires. Le choix technique reste ouvert.

## Adhérents

- Évolution du nombre d'adhérents **à jour** au fil des années, idéalement avec historique mensuel / situation au 31 décembre.
- Nouvelles adhésions, renouvellements, adhésions expirées / départs, taux de renouvellement.
- Ventilation entre adhérents ordinaires et **adhésions de soutien**, à distinguer.
- Éviter les doubles comptes entre personnes et renouvellements/cotisations.
- Lire les données natives Dolibarr des membres, adhésions et cotisations. **Vérifier le modèle de données et la qualité de l'historique** avant de choisir les requêtes. Prévoir le cas des historiques incomplets.

## Activités et interventions

Les devis et factures ne couvrent pas toutes les activités. Une intervention sans facturation peut entraîner des dépenses. Distinguer la modalité prévue (payante, gratuite ou partenariat), la réalisation effective et la facturation. Une prestation payante en attente de facture doit rester identifiable.

- Compter une activité après confirmation de sa réalisation, même sans facture. Un devis accepté ne suffit pas.
- Éviter les factures fictives à zéro et les doubles saisies. Rendre facultatifs les liens avec un tiers, un devis ou une facture.
- Distinguer l’événement des séances. Une exposition de deux jours avec quatre ateliers représente un événement et quatre séances.
- Relever les dates, le titre, le type d’activité, le statut (prévue, réalisée ou annulée), la commune, la durée, le public, les bénévoles et leurs heures.
- Comparer les volumes mensuels et annuels par modalité, activité, partenaire et territoire. Suivre la durée des interventions et les publics touchés.

## Étude de faisabilité

Évaluer les fiches d’intervention de Dolibarr 22.0.2 et leurs champs complémentaires sur trois cas.

1. Une animation facturée liée à un devis.
2. Une intervention offerte à un organisme, avec dépenses et sans facture.
3. Une manifestation organisée par l’association sans tiers commanditaire.

Vérifier les liens avec les documents commerciaux, les droits, les annulations et la reprise de l’historique. L’agenda peut aider à planifier les interventions. Les projets et tâches pourraient servir au suivi du bénévolat. Éviter de rendre les commandes obligatoires.

Privilégier les fiches natives si elles couvrent ces cas sans double saisie. Sinon, étudier un registre d’activités relié aux objets existants. Valider le modèle de données et les règles de comptage avant tout développement.

## Pistes ultérieures

- **Bénévolat** : bénévoles actifs, heures cumulées, interventions par bénévole, suivi du temps de préparation.
- **Impact culturel et social** : manifestations gratuites, publics scolaires, médiation auprès des publics éloignés, participants estimés.
- **Partenaires** : nouvelles structures, partenaires récurrents.
- **Patrimoine vidéoludique** : matériels inventoriés, acquis, restaurés ou remis en service, matériels mobilisés dans les événements.
- **Prêts de matériel** : volumes, durées, usages ; possibilité future d'intégration avec l'outil d'inventaire plutôt que double saisie.
- **Communication** : vidéos/publications et audiences, en seconde phase.
