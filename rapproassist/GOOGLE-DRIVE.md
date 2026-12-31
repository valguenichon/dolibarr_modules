# Rapproassist 0.20.0 et DoliDrive Connect

## Activation

1. Installer Rapproassist sur l’instance de test. Pour une mise à jour, sauvegarder les documents et la base puis remplacer le répertoire de code du module pour éviter de conserver l’ancien fichier js/drive.js. Ne jamais effacer le dossier des brouillons dans les données de Dolibarr.
2. Pour utiliser Google Drive, activer séparément DoliDrive Connect 0.7.0 ou une version compatible avec l’API v1 et isConfigured(). Terminer la validation du connecteur pour cette entité.
3. Dans Accueil → Configuration → Modules/Applications, ouvrir la roue dentée de Rapproassist. Choisir « Utiliser DoliDrive Connect » → Oui et enregistrer. L’option est désactivée par défaut. Elle est propre à chaque entité.
4. Si nécessaire, utiliser le lien de connexion proposé sur l’écran de rapprochement. L’association individuelle du compte s’effectue dans un autre onglet. Revenir au formulaire et cliquer sur « Actualiser la connexion » si nécessaire.

Le contrôle de configuration est local. Il ne garantit pas la disponibilité du réseau ni celle de Google. Sans validation de l’entité, aucune commande Google n’apparaît sur l’écran d’import. Un ancien justificatif conserve l’indication de sa provenance. La désactivation de l’intégration ne déconnecte pas les comptes dans DoliDrive Connect.

## Sélection directe depuis Rapproassist 0.18.2

Avec DoliDrive Connect 0.8.0, cliquez sur « Importer depuis Google Drive », sélectionnez les fichiers et confirmez une seule fois dans Google. Le connecteur vérifie et télécharge le lot avant son ajout à la liste. Une annulation ou une erreur laisse la sélection existante intacte. La version 0.7.0 conserve la confirmation intermédiaire. Aucun réglage supplémentaire.

## Utilisation

Le relevé vient du dépôt local. Les justificatifs peuvent provenir du disque, d’un ZIP local ou de Drive (PDF, JPEG, PNG). Les fichiers sont téléchargés dans le navigateur, puis passent par le même circuit d’analyse et de stockage que les pièces locales. Aucun dépôt supplémentaire dans la GED. La simulation et la validation bancaire demeurent des actions distinctes.

Pour compléter un mois, rouvrir le dossier et sélectionner les pièces dans Drive. Le filtre de doublons compare le contenu. Aucun identifiant de dossier n’est nécessaire. En cas de dépassement des limites PHP, réduire le lot puis ajouter les autres pièces au brouillon. Une marge est prévue pour les données du formulaire. Les limites du serveur web et du proxy peuvent être plus basses.

Si la référence du sélecteur expire, actualiser la connexion. Les sélections non analysées sont encore dans le navigateur. Éviter de recharger la page avant leur enregistrement. Une session Dolibarr expirée peut nécessiter une nouvelle authentification.

## Recette sur DoliAsso avec des données fictives

- Sans connecteur, puis option désactivée, importer un relevé local et un ZIP. Vérifier l’analyse et la reprise du brouillon.
- Avec connecteur actif non validé, vérifier l’absence de commande Drive et le diagnostic dans la configuration. Répéter avec un connecteur ancien.
- Après validation, tester la connexion personnelle, le refus de droits et le changement d’entité. Vérifier que chacun accède à son propre Drive.
- Mélanger un relevé local, un reçu local et deux fichiers Drive. Refaire le test en commençant par Drive. Annuler une sélection pendant le délai d’analyse et vérifier qu’aucun envoi ne part.
- Rouvrir le mois, ajouter un fichier renommé identique et deux homonymes différents. Vérifier les origines, les choix et la détection des doublons. Contrôler un scan JPEG avec OCR.
- Tester le refus Google, une référence expirée et une sélection trop volumineuse. Vérifier que les fichiers locaux restent disponibles.
- Simuler sans confirmer d’écriture réelle. Contrôler l’absence de copie dans la GED.

## Analyse progressive

Avec DoliDrive Connect 0.9.0, l’option est demandée automatiquement si l’API annonce la capacité progressive. Les PDF et images sont traités dans le navigateur, une pièce à la fois, dès leur réception. La liste du brouillon change uniquement après réception du lot final et contrôle des limites. En cas d’annulation ou d’erreur du transfert, le travail provisoire est abandonné. Les modifications antérieures du brouillon sont sauvegardées avant l’ouverture du sélecteur.

L’ordre retenu est celui de la sélection. Les fichiers locaux, les doublons et les versions antérieures du connecteur restent pris en charge. Sans événement anticipé, l’analyse suit le parcours habituel.
