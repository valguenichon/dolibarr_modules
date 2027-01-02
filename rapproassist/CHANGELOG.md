# Historique de Rapproassist

## 0.24.2

- Libellés au-dessus des montants et bouton d’alerte orange à droite du solde.

## 0.24.1

- Détail des contrôles dans une fenêtre accessible depuis l’icône à droite du montant. Les écarts restent non bloquants après confirmation.

## 0.24.0

- Comparaison entre les PDF mensuels et les soldes des relevés Dolibarr, avec conservation du solde final à la clôture.
- Indicateur dans la carte de solde, détection des mois absents, écritures en attente, doublons possibles et différences de dates.
- Confirmation distincte des écarts chiffrés dans la simulation et contrôle côté serveur avant toute écriture.

## 0.23.1

- Aperçu individuel des pièces et du PDF bancaire depuis la liste des fichiers du relevé.
- Gestion des affectations multiples depuis la liste déroulante du tableau, sans bouton supplémentaire.

## 0.23.0

- Plusieurs justificatifs par ligne, partage entre opérations et aperçu des PDF et images.
- Ajout de justificatifs aux relevés terminés avant clôture. Le filtre du tableau reste disponible pour retrouver les pièces manquantes.
- Simulation et transfert des pièces distinctes avec vérification des copies.
- Conservation de la reconnaissance de la version 0.22.1.

## 0.22.1

- Aperçu et récupération des écritures rapprochées des douze derniers mois du compte, sans doublons ni modification des écritures ou des règles privées.
- Distinction entre justificatif inconnu et décision explicite de dispense.

## 0.22.0

- Reconnaissance des références variables et suggestions indépendantes par champ sur douze mois, avec pondération des corrections récentes.
- Administration privée des associations par compte, désactivation par champ, oubli et remise à zéro.
- Dispense permanente facultative sans pièce correspondante. Les dispenses apprises restent à confirmer.
- Lecture des habitudes et brouillons existants, suppression des suggestions de catégorie identiques.

## 0.21.3

- Décisions mensuelles et bouton de simulation déplacés sous le tableau des opérations.

## 0.21.2

- Retrait de la carte « Avec pièce ». Le filtre « Pièce choisie » reste disponible.

## 0.21.1

- Tableau de bord du brouillon avec cinq compteurs interactifs. Les totaux portent sur le relevé entier et restent visibles pendant le filtrage.

## 0.21.0

- Reconnaissance des bénéficiaires renommés après rapprochement confirmé.
- Préremplissage des champs récurrents et proposition des dispenses de justificatif à confirmer.
- Mémoire privée par utilisateur, entité et compte bancaire.

## 0.20.2

- Affichage des fichiers reçus et traités, de la lecture PDF et de la progression OCR durant la transmission progressive sur les navigateurs compatibles avec les fenêtres contextuelles HTML (Popover).
- Initialisation du moteur OCR pendant la préparation de la première page à reconnaître.

## 0.20.1

- Isolation du lecteur PDF des justificatifs pour que leur analyse progressive ne perturbe plus la lecture des relevés de plusieurs pages.

## 0.20.0

- Analyse progressive en mémoire si DoliDrive Connect annonce la fonctionnalité progressive. Le lot complet est ajouté une seule fois après confirmation du transfert.
- Conservation du parcours par lot avec les anciens connecteurs et des imports locaux sans connecteur.

## 0.19.1

- Présélection des catégories concordantes à l’ouverture du brouillon. Suppression des suggestions identiques et conservation des choix manuels.

## 0.19.0

- Pour les opérations sans candidat, proposition en un clic à partir des 12 mois précédents du compte. Chaque champ proposé doit faire consensus parmi les lignes rapprochées au même nom normalisé et de même sens. Le mode et la catégorie doivent être disponibles et non renseignés.
- Lecture des montants entiers en euros écrits en lettres après les chiffres, et des entiers après certains intitulés de total. Les montants des différentes pages permettent de proposer la même pièce à plusieurs lignes.

## 0.18.2

- Ouverture directe du sélecteur Google si DoliDrive Connect annonce la prise en charge de directPicker (0.8.0). La 0.7.0 conserve le parcours avec confirmation intermédiaire.
- Suspension de l’analyse à l’ouverture du sélecteur. Une annulation ou un refus conserve les pièces déjà sélectionnées. Les modifications du brouillon sont enregistrées avant l’ouverture.

## 0.18.1

- Correction du contraste du bouton « Importer depuis Google Drive » dans les thèmes Dolibarr et libellé de secours si la traduction est vide. Même présentation après actualisation de la connexion.

## 0.18.0

- Intégration facultative de DoliDrive Connect via son API interne v1. Réglage par entité, désactivé par défaut. La disponibilité suppose la validation de la configuration et les droits individuels.
- Suppression du client OAuth Google historique et de la recherche dans un dossier mémorisé. L’ancienne constante RAPPROASSIST_GOOGLE_CLIENT_ID et les anciennes données du brouillon sont conservées et ignorées. Aucune migration des autorisations Google.
- Sélection multiple de justificatifs Drive, ajout au même titre que les fichiers locaux et les ZIP, gestion de l’annulation, des limites cumulées et des doublons par contenu.
- Protection des relevés locaux et des brouillons en attente. Un PDF fourni par Drive ne peut pas être reclassé automatiquement comme relevé.
- Conservation de la validation bancaire et de la clôture de la version 0.17.0.

Voir GOOGLE-DRIVE.md pour l’installation et la recette.

## 0.9.1

Consultation des brouillons sans verrou et protection des écritures simultanées.

## 0.6.3

Affichage de la progression par étape, fichier et page.

## 0.6.2

Proposition de libellés à partir de l’écriture bancaire et du nom du justificatif.

## 0.5.1

Aide au choix des justificatifs par montant et par date.

## 0.5.0

Lecture indépendante des opérations et des soldes du relevé.

## 0.3.5

Contrôle des totaux imprimés et diagnostic local par page.
