# Historique de DoliDrive Connect

## Version 0.9.0

Les modules consommateurs peuvent lancer une analyse provisoire dès la réception de chaque fichier vérifié avec l’option `progressive`. Le résultat final confirme ou annule le lot. Les formulaires existants conservent leur fonctionnement par défaut. Voir [API.md](API.md). Aucun changement des autorisations Google ni du parcours GED.

## Version 0.8.2

Les formulaires utilisant l’API v1 téléchargent jusqu’à trois fichiers à la fois. La progression compte les fichiers vérifiés. Le formulaire reçoit le lot complet dans l’ordre choisi, une fois tous les contrôles réussis. L’import autonome dans la GED reste inchangé.

## Version 0.8.1

En mode direct, seul le sélecteur Google est visible sur le formulaire assombri. Une indication de progression avec annulation apparaît au chargement et durant le transfert. L’API v1, la configuration et le parcours classique restent inchangés.

## Nouveautés de la 0.8.0

Les modules consommateurs peuvent ouvrir Google Picker directement avec `directPicker` et bloquer l’ouverture avec `dolidriveconnect:open`. Voir [API.md](API.md). Sans option, le parcours de sélection reste identique. La mise à jour depuis la 0.7.0 conserve la validation et les comptes associés. Aucune modification du projet Google.
