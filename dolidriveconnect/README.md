# DoliDrive Connect 0.9.0

Module gratuit pour Dolibarr 22.0.2 et PHP 8.1.2. Version d’essai, licence GPL-3.0-or-later (COPYING). Interface française et anglaise.

Chaque utilisateur interne autorisé peut associer son compte Google, parcourir ses dossiers avec Google Picker et copier une sélection de fichiers vers un dossier manuel de la GED Dolibarr. L’intégration est indépendante de Rapproassist et ne modifie aucun fichier du cœur de Dolibarr.

## Version 0.9.0

Les modules consommateurs peuvent lancer une analyse provisoire dès la réception de chaque fichier vérifié avec l’option `progressive`. Le résultat final confirme ou annule le lot. Les formulaires existants conservent leur fonctionnement par défaut. Voir [API.md](API.md). Aucun changement des autorisations Google ni du parcours GED.

## Version 0.8.2

Les formulaires utilisant l’API v1 téléchargent jusqu’à trois fichiers à la fois. La progression compte les fichiers vérifiés. Le formulaire reçoit le lot complet dans l’ordre choisi, une fois tous les contrôles réussis. L’import autonome dans la GED reste inchangé.

## Version 0.8.1

En mode direct, seul le sélecteur Google est visible sur le formulaire assombri. Une indication de progression avec annulation apparaît au chargement et durant le transfert. L’API v1, la configuration et le parcours classique restent inchangés.

## Nouveautés de la 0.8.0

Les modules consommateurs peuvent ouvrir Google Picker directement avec `directPicker` et bloquer l’ouverture avec `dolidriveconnect:open`. Voir [API.md](API.md). Sans option, le parcours de sélection reste identique. La mise à jour depuis la 0.7.0 conserve la validation et les comptes associés. Aucune modification du projet Google.

## Validation de l’entité depuis une version antérieure à 0.7.0

Après la mise à jour, les liaisons et réglages existants sont conservés. Depuis le tableau de bord, ouvrez **Tester ma connexion**. À l’étape 7, testez le renouvellement, vérifiez un fichier Drive puis recevez un fichier Drive dans le formulaire de démonstration. Un fichier local seul ne valide pas cet essai. Fermez chaque onglet de test puis actualisez les résultats. Vérifiez la mention **Validation de l’entité · Validée**. Aucune publication Google ni copie dans la GED n’est nécessaire.

Les modules consommateurs peuvent interroger `Api::isConfigured()` avant de vérifier la connexion individuelle. Voir [API.md](API.md).

## Configuration autonome

Chaque association utilise son propre projet Google Cloud. Un administrateur prépare le projet une seule fois pour l’entité Dolibarr. Les autres utilisateurs passent uniquement par **Mon Google Drive**. Le module se connecte directement à Google. Aucun serveur intermédiaire, secret partagé ou compte de service n’est fourni.

**Si la version 0.5.0 fonctionne déjà**, suivez la mise à jour ci-dessous puis ouvrez la roue dentée de DoliDrive Connect. Le tableau de bord doit afficher votre numéro de projet, le client et la clé masqués et le nombre de liaisons enregistrées. Aucun nouveau consentement n’est déclenché à l’installation. L’absence de date d’essai est normale. Lancez **Tester ma connexion** pour passer directement à l’étape 7. Ne supprimez pas la configuration OAuth et ne recréez pas vos identifiants.

## Première installation et assistant

Déposez le ZIP intact dans **Accueil → Configuration → Modules/Applications → Déployer/Installer un module externe**. Activez DoliDrive Connect puis ouvrez sa roue dentée. Choisissez **Commencer avec un nouveau projet** ou **Vérifier mon projet**. Les pages Google s’ouvrent dans un autre onglet et les changements dans la console restent sous votre contrôle.

1. **Vérifier Dolibarr**. Résolvez les problèmes de connexion signalés. Le test réseau est volontaire. Une GED absente ou sans dossier utilisable laisse le formulaire de démonstration disponible.
2. **Projet Google Cloud**. Relevez l’ID et le numéro dans les informations du projet. Vous pouvez compléter l’ID avec le JSON et le numéro à l’étape 6.
3. **Activer les deux API**. Vérifiez Google Drive API et Google Picker API dans le même projet. Les coches enregistrent vos déclarations.
4. **Consentement**. Configurez votre marque, le contact, l’audience et le seul accès `drive.file`. Pour un compte Gmail en mode Externe / Test, inscrivez le compte parmi les utilisateurs tests.
5. **Client Web**. Copiez séparément l’origine et l’URI affichées. Téléchargez le JSON du client Web à sa création. Le navigateur lit jusqu’à 64 Kio et compare les adresses. Une différence explicite bloque l’import. Vérifiez dans la console toute adresse manquante. À la confirmation, le module reçoit les seuls champs utiles via HTTPS et chiffre le secret sur le serveur. Conservez l’original en lieu sûr. Si le client fonctionne déjà, choisissez **Conserver le client actuel**.
6. **Google Picker**. Indiquez le numéro du projet et la clé API de navigateur. Limitez la clé à Google Picker API et au site exact indiqué, avec le suffixe `/*`. Le contrôle du format ne vérifie pas les restrictions chez Google.
7. **Tester la connexion et les fichiers**. Les essais sont personnels et facultatifs. Associez votre compte si nécessaire et actualisez les résultats. Testez le renouvellement, choisissez un PDF non confidentiel avec le sélecteur puis transmettez-le au formulaire de démonstration. Attendez la confirmation du résultat dans chaque onglet, puis cliquez sur **Actualiser les résultats**. Les essais guidés ne créent aucune copie GED. L’import GED ordinaire est séparé et durable.
8. **Publication Google**. Indiquez le mode relevé dans Audience ou laissez-le inconnu. Cliquez sur **Accéder au tableau de bord**. Aucune publication automatique. En Externe / Test, prévoyez généralement un nouveau consentement après sept jours. Après passage en production, refaites un essai de consentement et contrôlez le renouvellement après huit jours.

**Reprendre plus tard** mémorise la position. Seuls les réglages déjà enregistrés sont conservés. Une saisie non validée et un aperçu JSON sont perdus en quittant l’étape. **Recommencer l’assistant** ramène à la première étape et conserve les données. **Réglages avancés** conserve les champs manuels, les options de rotation et les suppressions de la version précédente.

La table `dolidriveconnect_progress` conserve par entité les déclarations et le dernier contrôle réseau. Elle conserve par administrateur et entité la position et les résultats des essais guidés avec leurs dates et des empreintes de contexte. Les essais Picker et formulaire sont signalés par le navigateur. Ces indications servent au diagnostic et ne confèrent aucun droit. La progression ne contient aucun secret, jeton, compte Google, nom ou identifiant de document. Après un changement de domaine, de clé, de secret ou de numéro, refaites les essais signalés **À revoir**. Un changement de domaine nécessite aussi une mise à jour des adresses OAuth et des restrictions de clé.

## Formulaires des modules consommateurs

Un module Dolibarr peut désormais proposer **Importer depuis Google Drive** dans son propre formulaire. Le sélecteur transmet les objets fichiers au navigateur du destinataire après confirmation. Aucune copie en GED n’est imposée. L’intégration demande une adaptation du module consommateur. Installer le connecteur seul n’ajoute aucun bouton à Rapproassist.

## Mise à jour depuis la 0.5.0 ou la 0.6.0

1. Sauvegardez la base, la configuration et les documents Dolibarr. Fermez les anciens onglets du sélecteur. Dans **Accueil → Configuration → Modules/Applications**, désactivez DoliDrive Connect. Conservez la liaison et la configuration OAuth.
2. Dans **Déployer/Installer un module externe**, chargez le fichier `module_dolidriveconnect-0.9.0.zip` sans le décompresser puis réactivez le module. Vérifiez la version et la présence du client OAuth, de la clé Picker et du numéro de projet.
3. Pour le parcours GED uniquement, vérifiez que la GED est active, que les envois de documents sont autorisés et que l’utilisateur possède les droits de lecture et de dépôt dans la GED. Créez un dossier manuel de test dans la GED avant d’ouvrir le sélecteur. Les dossiers automatiques liés aux objets métier ne sont pas proposés.
4. Si la connexion 0.5.0 fonctionne, conservez vos réglages Google. Une demande de connexion peut réapparaître en cas d’expiration ou de révocation. Depuis une version antérieure à 0.3.2, remplacez `drive.item.readonly` par `drive.file` dans le projet dédié. Chaque utilisateur doit alors ouvrir **Mon Google Drive → Autoriser l’accès aux fichiers sélectionnés** et confirmer le nouveau consentement.

Google autorise la lecture, la création, la modification et la suppression des fichiers utilisés avec l’application, y compris les fichiers précédemment autorisés. Le périmètre `drive.file` ne donne pas accès à tout le Drive. DoliDrive Connect utilise exclusivement des requêtes de lecture sur Drive. Le jeton utilisé par Google Picker dans le navigateur possède les droits accordés par Google. N’installez que des extensions de confiance.

## Tester le formulaire sans écrire dans la GED

1. Ouvrez **Accueil → Mon Google Drive → Tester l’API**. Si le lien est absent, vérifiez la version du module, la liaison et la configuration de Google Picker.
2. Cliquez sur **Choisir sur cet appareil** et ajoutez une pièce de test depuis votre ordinateur.
3. Cliquez sur **Importer depuis Google Drive → Parcourir Google Drive**. Sélectionnez un PDF et une image PNG ou JPEG. Chaque sélection de démonstration accepte jusqu’à trois fichiers, 10 Mio par fichier et 20 Mio au total.
4. Vérifiez le destinataire **Formulaire de démonstration**, puis cliquez sur **Transmettre au formulaire**. Trois pièces doivent apparaître avec leurs sources respectives. Le formulaire de démonstration conserve uniquement leur description dans cet onglet.
5. Ouvrez de nouveau le sélecteur, choisissez un CSV puis vérifiez que la transmission est bloquée. Fermez le sélecteur. Les trois pièces précédentes restent visibles. **Tout retirer** vide la liste.

Pour l’intégration, consultez le [guide de l’API interne v1](API.md). La sélection du formulaire passe directement de Google au navigateur. Les règles de conservation et de sécurité dépendent ensuite du module destinataire.

## Vérifier le premier import dans la GED

1. Dans **Accueil → Mon Google Drive → Sélectionner des fichiers**, cliquez sur **Parcourir Google Drive** et sélectionnez deux documents de test sans données confidentielles. Utilisez par exemple un PDF et un CSV différents. Vérifiez que leur état est **Téléchargeable**.
2. Choisissez un dossier dans **Import dans la GED** et laissez **Ignorer le doublon**. Vérifiez les droits du dossier avant de lancer l’import. Les copies sont consultables par les personnes autorisées dans la GED, même après une déconnexion Google.
3. Cliquez sur **Importer dans la GED**. Gardez cet onglet ouvert. Le serveur Dolibarr récupère les fichiers un par un via HTTPS. La progression compte les fichiers traités. **Arrêter après ce fichier** laisse le transfert en cours se terminer et conserve les copies déjà enregistrées.
4. Vérifiez le bilan puis ouvrez **Voir dans la GED**. Contrôlez la présence et le contenu des deux copies. Les fichiers importés quittent la sélection. Ceux qui sont ignorés, en erreur ou en attente restent disponibles. Le bilan du dernier lot disparaît à la fermeture ou à l’actualisation de la page.
5. Sélectionnez de nouveau le PDF et lancez l’import dans le même dossier. Le bilan doit indiquer un doublon ignoré. Choisissez ensuite **Renommer la copie automatiquement** et relancez l’import. Dans un dossier de test vide au départ, vous devez obtenir un troisième fichier portant le suffixe ` (2)` avant l’extension.

## Limites et confidentialité de l’import GED

- Les formats acceptés sont PDF, JPG/JPEG, PNG, GIF, WebP, TIF/TIFF, CSV, TSV, TXT, DOC, XLS, PPT, DOCX, XLSX, PPTX, ODT, ODS et ODP. Le contenu doit être reconnu. PHP Zip est nécessaire pour les documents Office modernes et OpenDocument. Les fichiers vides, archives génériques, raccourcis et documents natifs Google sont exclus. Exportez d’abord les documents Google dans un format accepté.
- La sélection accepte jusqu’à 100 éléments. Le plafond par fichier correspond au plus petit des seuils du module (20 Mio), de Dolibarr (`MAIN_UPLOAD_DOC`) et des limites PHP calculées par Dolibarr. Consultez la limite affichée dans le sélecteur. Le serveur dispose d’un délai de 35 secondes par requête Drive, sous réserve des limites de l’hébergement.
- Les dossiers doivent exister sur le stockage local de l’entité et être accessibles en écriture. Les dossiers protégés par une liste de contrôle d’accès spécifique, les liens symboliques et les dossiers techniques sont exclus. Le partage automatique forcé des dépôts bloque l’import. Demandez à l’administrateur de vérifier ces réglages si nécessaire.
- Chaque fichier est relu sur Drive avec les droits du compte associé. Le module vérifie sa version, sa taille et les empreintes disponibles. Le contenu transite par un fichier temporaire privé du serveur PHP fermé après traitement. Dolibarr applique ses contrôles de sécurité et son antivirus si configuré. Ces vérifications ne garantissent pas l’innocuité d’un document. Utilisez des fichiers de confiance.
- Le nom est normalisé pour Dolibarr. Dans le dossier choisi, le module recherche les noms occupés sur disque et dans l’index. Pour le contenu identique sous un autre nom, il utilise les empreintes présentes dans l’index GED et compare les fichiers par SHA-256. Un document non indexé ou dont l’index est obsolète peut échapper à la détection par contenu. Le renommage ajoute un numéro à partir de 2. Aucune copie ne remplace un fichier existant.
- L’import crée une copie indépendante dans la GED avec l’auteur et l’index Dolibarr. Les règles de conservation, d’indexation et de sauvegarde de votre organisation s’appliquent. Un retrait de la sélection, la révocation de Google ou la désactivation du module ne supprime pas ces copies. En cas de perte de connexion, contrôlez le dossier avant de recommencer. Une relance automatique pourrait créer une copie supplémentaire.
- Avant publication, décrivez le transfert vers l’instance Dolibarr et les droits des destinataires dans les informations de confidentialité de votre site.

## Configurer Google une seule fois

Ces étapes concernent une nouvelle installation. Pour une mise à jour, suivez la procédure ci-dessus.

1. Utilisez un projet Google Cloud dédié à votre installation. Activez Google Drive API et Google Picker API. Dans **Google Auth Platform → Audience**, si l’application est en mode Test, ajoutez chaque compte Google qui fera l’essai. L’adresse d’assistance ne devient pas automatiquement un compte test.
2. Dans **Accès aux données**, déclarez uniquement `https://www.googleapis.com/auth/drive.file` pour ce module. Un jeton avec des autorisations supplémentaires est refusé.
3. Dans **Clients**, ouvrez le client de type **Application Web**. Comparez son URI de redirection avec celle affichée par Dolibarr. Copiez exactement le protocole HTTPS, le domaine, le port éventuel et le chemin complet se terminant par `/dolidriveconnect/oauth/callback.php`. Vérifiez aussi l’origine JavaScript autorisée. Le retour OAuth nécessite une demande initiée dans Dolibarr.
4. Dans Dolibarr, ouvrez **Réglages avancés → Client OAuth Google → Configurer le client**. Saisissez l’ID client qui finit par `.apps.googleusercontent.com` et le secret du client. Cliquez sur **Enregistrer le client**. L’enregistrement contrôle leur format et les chiffre. La première connexion vérifie leur validité chez Google.
5. Le numéro du projet dans **Projet Google Cloud** est nécessaire pour le sélecteur. L’ID du projet reste facultatif. Ces valeurs sont distinctes des identifiants OAuth. Ne communiquez jamais le secret, le JSON du client, un jeton ou une URL de retour complète avec ses paramètres. Si vous avez perdu le secret, utilisez les options de gestion du client dans Google Cloud.

## Régler Google Picker

1. Vérifiez que **Google Picker API** et **Google Drive API** sont activées dans le même projet que le client OAuth.
2. Dans Dolibarr, vérifiez le **Numéro du projet** dans **Projet Google Cloud**. Il s’agit du numéro indiqué par Google Cloud, composé de chiffres. Le module le transmet à Google Picker comme identifiant d’application.
3. Dans Google Cloud, créez ou utilisez une clé API de navigateur réservée à Google Picker. Appliquez la restriction **Sites Web** au seul site de l’instance, par exemple `https://association.example.org/*`, et limitez la clé à **Google Picker API**. La configuration du module affiche le modèle à recopier pour votre instance.
4. Dans la roue dentée de DoliDrive Connect, ouvrez **Réglages avancés → Google Picker → Configurer le sélecteur**. Collez la clé dans **Clé API Google Picker** et cliquez sur **Enregistrer la clé**. N’utilisez pas le secret OAuth dans ce champ. L’interface vérifie le format et la présence du numéro. Un essai réussi confirme le fonctionnement à cet instant. Vérifiez séparément les restrictions dans Google Cloud.
5. Pour changer la clé, ouvrez **Remplacer ou retirer la clé**. Retirer la clé ne révoque ni les liaisons ni la clé chez Google. Un changement de client OAuth vers un autre ID demande de reconfigurer la clé Picker.

## Essayer la sélection

1. Ouvrez **Accueil → Mon Google Drive** et vérifiez que le compte est associé. Si nécessaire, suivez la procédure de connexion ci-dessous.
2. Cliquez sur **Sélectionner des fichiers**, puis sur **Parcourir Google Drive**. La bibliothèque Google se charge seulement à cette étape.
3. Recherchez un fichier ou ouvrez un dossier. Pour le premier essai, choisissez deux fichiers ordinaires de test, par exemple un PDF et un CSV, avec Ctrl ou Cmd si nécessaire. Validez dans Google Picker.
4. Contrôlez les noms, formats, tailles et états. **Ajouter des fichiers** permet de compléter la sélection depuis un autre dossier. Le même ID n’apparaît qu’une fois, même si deux fichiers distincts peuvent avoir le même nom. La liste accepte au plus 100 fichiers. Les dossiers servent à naviguer.
5. Essayez **Vérifier à nouveau**, **Retirer** et **Tout retirer**. Annuler le sélecteur conserve la liste en cours. Quitter ou recharger la page efface la sélection locale. Ces actions ne modifient aucun fichier dans Drive et ne révoquent pas une autorisation Google.

| État | Signification |
|---|---|
| Téléchargeable | Drive a renvoyé les métadonnées et le droit de téléchargement. Aucun octet du contenu n’a été demandé. |
| Export Google requis | Document natif Google, par exemple Docs ou Sheets. L’export ne fait pas partie de cette version. |
| Téléchargement non autorisé | Le droit de téléchargement n’a pas été confirmé par Drive. |
| Accès refusé ou fichier inaccessible | Vérifiez les droits sur le fichier et l’activation de Drive API. Réessayez après quelques secondes. |
| Raccourci à ouvrir ou dans la corbeille | Choisissez le fichier d’origine ou un élément actif. |

## Tester la connexion

- L’administrateur interne accède directement à **Mon Google Drive**. Pour un autre utilisateur interne, attribuez dans ses permissions ou celles de son groupe le droit DoliDrive Connect **Connecter son propre compte Google Drive**. Les comptes externes sont exclus.
- Dans **Accueil → Mon Google Drive**, cliquez sur **Connecter mon compte Google**. Choisissez le compte test, vérifiez l’application et acceptez uniquement l’accès prévu. Utilisez le même navigateur et gardez la session Dolibarr ouverte. La demande est valable dix minutes et une seule fois.
- Au retour, vérifiez **Compte Google associé**, puis cliquez sur **Tester le renouvellement**. Un message doit confirmer le nouvel échange. Déconnectez-vous de Dolibarr, reconnectez-vous et refaites le test. Aucune adresse e-mail Google n’est demandée ou affichée.
- Pour tester la séparation, utilisez un second utilisateur Dolibarr autorisé. Il doit commencer avec **Aucun compte Google associé**.
- Pour changer de compte, déconnectez le précédent. **Déconnecter localement** efface seulement les jetons de cette entité pour votre utilisateur. **Révoquer et déconnecter** retire aussi l’autorisation chez Google. Cela peut affecter les autres clients du même projet pour ce compte. Si la révocation échoue, les jetons sont conservés pour une nouvelle tentative. Vous pouvez aussi retirer l’accès sur [votre compte Google](https://myaccount.google.com/connections), puis effacer la liaison locale.

## Diagnostic

En cas de refus, partagez uniquement la ligne commençant par HTTP. La page conserve les diagnostics de la 0.3.1 et masque les messages bruts de Google.

| Symptôme | Vérification |
|---|---|
| Google Picker absent de la configuration | Enregistrez d’abord le client OAuth. Ouvrez les réglages avancés de la version 0.7.0. |
| Le sélecteur ne s’ouvre pas | Vérifiez le numéro de projet, la clé de navigateur, les restrictions, le site HTTPS et les autorisations du navigateur pour `apis.google.com` et `docs.google.com`. |
| Tous les fichiers sont refusés | Vérifiez le compte, Google Drive API, le projet du client OAuth et le projet de la clé. Relevez les états affichés sans transmettre de clé, de jeton ou d’URL Google. Vérifiez que le consentement à `drive.file` a été obtenu après la mise à jour. |
| HTTP 403 · ACCESS_TOKEN_SCOPE_INSUFFICIENT | Vérifiez la version du module, le niveau `drive.file` dans le projet et le nouveau consentement du compte. Relancez le sélecteur depuis Mon Google Drive. |
| HTTP 403 · SERVICE_DISABLED | Vérifiez Google Drive API dans le projet OAuth et attendez quelques minutes après activation. |
| HTTP 403 · appNotAuthorizedToFile ou HTTP 404 · notFound | Choisissez à nouveau un fichier que vous possédez dans Mon Drive. Vérifiez que le client, la clé et le numéro sont ceux du même projet. |
| Le stockage OAuth est inaccessible | Désactivez puis réactivez le module. Vérifiez les droits de création des tables si le problème persiste. |
| HTTPS ou chiffrement indisponible | Vérifiez l’URL publique, la configuration du proxy, PHP Sodium et la clé serveur auprès de l’hébergeur. |
| `redirect_uri_mismatch` | Comparez le client Web et l’URI affichée dans cette installation, sans ajouter de barre finale. |
| `invalid_client` | Vérifiez le couple ID et secret du même client Web. |
| `access_denied` | Vérifiez le compte test, le consentement et les restrictions éventuelles de Google Workspace. |
| `invalid_scope` ou autorisation inattendue | Relevez le libellé de l’erreur, sans copier l’URL. Vérifiez le projet et les autorisations déjà accordées. Ne cochez pas un accès global à Drive. |
| Pas de jeton de renouvellement | Retirez l’autorisation dans votre compte Google, puis relancez la connexion. |
| Demande expirée ou session différente | Revenez à Mon Google Drive et réessayez dans le même onglet. Vérifiez que le domaine public est identique et que le cookie de session accepte le retour Google. |
| Autorisation expirée ou révoquée | Reconnectez le compte. En mode Externe et Test, les autorisations Drive expirent généralement après sept jours. |

Le bouton **Tester la connexion réseau** envoie uniquement deux requêtes HTTPS sans identifiants à Google. Une réponse 400, 404 ou 405 au test HEAD du service OAuth est compatible avec un échange HTTPS réussi. Ce test ne vérifie ni les droits ni le client. Le choix du dossier et la limite effective apparaissent dans le sélecteur.

## Sécurité et exploitation

- La clé Picker est chiffrée dans la base avec le client OAuth. Une clé de navigateur est visible par les utilisateurs du sélecteur et doit impérativement être restreinte chez Google. Le serveur fournit à la page dédiée le numéro de projet, la clé de navigateur et le jeton d’accès de courte durée du compte connecté. Le secret client et le jeton de renouvellement restent côté serveur. Les paramètres du projet et le droit d’utilisation sont vérifiés à chaque demande.
- Pour que Google vérifie la restriction de site, la page du sélecteur envoie seulement l’origine HTTPS comme référent. Les contrôles de sélection sont envoyés directement du navigateur à Drive API avec une demande de métadonnées limitée. Le module ne sauvegarde pas la liste des fichiers sur le serveur ni dans le stockage local du navigateur. Les requêtes Google peuvent communiquer votre adresse IP à Google. Les règles réseau ou de sécurité du site peuvent empêcher ces échanges.

- Flux OAuth Web par code avec PKCE S256 et état aléatoire lié à la session, à l’utilisateur, à l’entité et à la configuration. Les échanges de jetons et la révocation se font côté serveur par HTTPS avec cURL. Le module ne journalise pas les codes, secrets ou jetons. Les journaux du serveur Web peuvent inclure la requête de retour. Évitez de journaliser ses paramètres ou les corps des formulaires.
- Le serveur conserve un client et au plus une liaison par utilisateur et par entité. Sodium protège les données sensibles dans la table préfixée `dolidriveconnect_vault`. Les valeurs du projet restent dans `dolidriveconnect_config`. Le module utilise une clé dérivée de la variable serveur privée `DOLIDRIVECONNECT_KEY`, si définie, sinon de la clé Dolibarr `dolibarr_main_dolcrypt_key` ou à défaut de la valeur privée `instance_unique_id` de la configuration. La source doit rester confidentielle, stable et compter au moins 32 caractères. Un secret aléatoire dédié fourni par l’hébergeur est préférable avant le premier enregistrement. Aucune clé de chiffrement n’est livrée dans le ZIP.
- Sauvegardez la source de clé séparément de la base. Sa perte ou sa modification rend le contenu illisible. Restaurez la configuration d’origine avant de tenter toute suppression. Le chiffrement protège une copie isolée de la base. L’administrateur serveur et les autres extensions PHP de l’instance restent dans le périmètre de confiance.
- L’accès est renouvelé à la demande à moins d’une minute de son expiration. **Tester le renouvellement** force cette opération. Un refus définitif du renouvellement par Google supprime la liaison concernée. Une erreur réseau permet de réessayer sans l’effacer.
- Pour renouveler le secret du même client, enregistrez son ID et le nouveau secret. Pour changer d’ID, faites déconnecter les utilisateurs au préalable. La suppression d’un utilisateur via l’événement Dolibarr USER_DELETE, module actif, efface ses liaisons locales. Un retrait de droit empêche l’accès sans supprimer les données.
- La désactivation conserve les tables. Avant retrait définitif, demandez aux utilisateurs de révoquer leur autorisation, puis utilisez **Supprimer la configuration OAuth** dans chaque entité. Cette action efface le client, la clé Picker et toutes les liaisons locales de cette entité. Videz et enregistrez aussi les deux champs du projet si nécessaire.
- L’identifiant de module **587461** et le droit **58746101** sont provisoires avant diffusion publique. La publication Google et la validation du projet sont indépendantes de l’installation du ZIP.

Documentation Google — [Téléchargement de fichiers](https://developers.google.com/workspace/drive/api/guides/manage-downloads) · [Picker pour le Web](https://developers.google.com/workspace/drive/picker/guides/web-picker) · [Lecture des métadonnées](https://developers.google.com/workspace/drive/api/reference/rest/v3/files/get) · [OAuth Web](https://developers.google.com/identity/protocols/oauth2/web-server) · [Expiration des jetons](https://developers.google.com/identity/protocols/oauth2#expiration).
