# DoliDrive Connect · API interne v1

Disponible à partir de DoliDrive Connect 0.5.0 pour Dolibarr 22.0.2 et PHP 8.1.2. L’API associe un bouton PHP et un événement JavaScript. Le module appelant récupère des objets `File` dans le navigateur. Il garde la maîtrise de son formulaire, des contrôles métier et de la conservation des pièces. Aucun compte de service, client OAuth supplémentaire ou accès à la GED n’est requis pour ce parcours.

## Validation de l’entité depuis la version 0.7.0

Après le chargement conditionnel de la classe, `Api::isConfigured(): bool` indique si l’entité courante dispose d’une configuration testée. La méthode ne consulte aucune liaison personnelle et ne contacte pas Google. Elle renvoie uniquement un booléen. Elle ne modifie ni `Api::status()` ni `Api::button()`.

Pour conditionner l’affichage dans Rapproassist, ajouter ces deux conditions au contrôle de version de l’exemple ci-dessous.

```php
&& method_exists(\DoliDriveConnect\Api::class, 'isConfigured')
&& \DoliDriveConnect\Api::isConfigured()
```

Conserver le champ local en permanence. Si le connecteur est absent, antérieur à 0.7.0, désactivé, illisible ou non validé, masquer son intégration. Lorsque la validation est acquise, consulter séparément `Api::status()`. Pour `ready`, proposer le bouton. Pour `unlinked` ou `consent`, proposer à l’utilisateur autorisé le lien vers `dol_buildpath('/dolidriveconnect/oauth/account.php', 1)`. Respecter les droits métier dans tous les cas.

La validation requiert HTTPS, un client OAuth déchiffrable, une clé Picker, un numéro de projet et des essais administrateur réussis pour les réglages actuels. Les contrôles portent sur le renouvellement, l’accès Drive et la réception effective dans la démonstration depuis Drive. Une réception réussie confirme également l’accès Drive. Un échec enregistré retire la réussite correspondante. Le mode de publication, le branding Google, les cases déclaratives, la GED et la connexion de l’utilisateur courant ne conditionnent pas ce résultat.

Les changements locaux de client, de secret, de clé, de projet ou d’adresse OAuth rendent les anciennes preuves inapplicables. Les anciens essais personnels de la version 0.6.0 ne suffisent pas. Relancer les essais de l’étape 7. Un changement effectué uniquement chez Google reste indétectable hors ligne jusqu’à un nouvel essai. Cette vérification ne garantit pas la disponibilité du service en temps réel.

## Transmission progressive depuis la 0.9.0

```php
if (method_exists(\DoliDriveConnect\Api::class, 'supports')
    && \DoliDriveConnect\Api::supports('progressive')) {
    $options['progressive'] = true;
}
```

Option indépendante de `directPicker`. En mode classique, la transmission commence après la confirmation du destinataire. En mode direct, la confirmation Google suffit. Le connecteur contrôle d’abord les métadonnées et les limites du lot. Jusqu’à trois fichiers sont ensuite téléchargés simultanément.

Écouter directement le bouton pour recevoir `dolidriveconnect:file`. Cet événement sans propagation fournit `detail.version` (1), `detail.file` (File vérifié), `detail.index` (position dans la sélection à partir de zéro) et `detail.total` (nombre de fichiers). L’ordre d’arrivée dépend des téléchargements. Aucun identifiant Drive ni jeton OAuth ne figure dans le résultat.

**Traitement provisoire uniquement.** Attendre le résultat final avant toute écriture, soumission ou conservation. Le résultat `ok` restitue les mêmes objets File dans l’ordre de sélection, sans second transfert. Réutiliser les analyses en cours et ajouter chaque fichier une seule fois. Un échec pendant le transfert progressif termine la tentative, y compris en mode classique. En cas de résultat `cancel` ou `error`, le tableau final est vide. Le consommateur doit alors supprimer ses résultats provisoires et ignorer toute tâche tardive. Les fichiers déjà remis au navigateur ne peuvent pas être repris.

## Ouverture directe depuis la 0.8.0

Pour un formulaire qui possède sa propre liste de pièces, ajouter l’option uniquement si elle est prise en charge. La version 0.7.0 rejette les options inconnues.

```php
if (method_exists(\DoliDriveConnect\Api::class, 'supports')
    && \DoliDriveConnect\Api::supports('directPicker')) {
    $options['directPicker'] = true;
}
```

Dans les deux modes, le bouton émet avant ouverture un événement synchrone annulable `dolidriveconnect:open`, sans propagation. Son détail contient `version` (1) et `directPicker` (booléen). La capacité se détecte avec `Api::supports('dolidriveconnect:open')`. Appeler `preventDefault()` pendant cet événement pour bloquer l’ouverture. Aucun événement de résultat ne suit une ouverture empêchée. Suspendre les traitements automatiques seulement si l’ouverture est acceptée et libérer le verrou après traitement du résultat, y compris en cas d’annulation ou d’erreur.

En mode direct, le clic ouvre le dialogue technique de même origine. Le sélecteur Google s’affiche dès que la bibliothèque et la session sont prêtes. La confirmation Google déclenche le contrôle et le transfert du lot complet. Le dialogue se ferme automatiquement. Une annulation Google donne `cancel`. Un élément invalide, en double, inaccessible ou hors limites entraîne `error` pour tout le lot. Dans ces deux cas `files` est vide. Afficher l’erreur via `textContent`. Aucune copie dans la GED.

## 1. Intégration facultative

Chargez la page via le `main.inc.php` habituel de votre module et vérifiez les droits métier avant d’afficher le formulaire. Laissez le champ local en dehors de la condition. Utilisez l’identifiant réel de votre module activé à la place de `monmodule`. Placez le bouton dans le formulaire, avant la fermeture de la session PHP. Les identifiants HTML sont à adapter à votre écran.

```php
<form id="pieces" method="post" enctype="multipart/form-data">
    <input type="hidden" name="token" value="<?= newToken() ?>">
    <input id="pieces-locales" type="file" name="pieces[]" multiple
           accept=".pdf,.jpg,.jpeg,.png">
    <p id="pieces-info" role="status"></p>
    <?php
    $path = dol_buildpath('/dolidriveconnect/class/Api.php', 0);
    if (isModEnabled('dolidriveconnect') && is_readable($path)) {
        try {
            require_once $path;
            if (class_exists(\DoliDriveConnect\Api::class)
                && \DoliDriveConnect\Api::VERSION === 1) {
                echo \DoliDriveConnect\Api::button('monmodule', [
                    'label' => 'Mon module · Justificatifs',
                    'accept' => ['pdf', 'jpg', 'jpeg', 'png'],
                    'maxFiles' => 3,
                    'maxFileBytes' => 10 * 1024 * 1024,
                    'maxTotalBytes' => 20 * 1024 * 1024,
                ]);
            }
        } catch (\Throwable $e) {
            // Le dépôt local reste disponible. Ne journalisez ni fichiers ni jetons.
        }
    }
    ?>
</form>
```

L’absence du connecteur ou d’une version compatible laisse le formulaire local intact. Ne déclarez aucune dépendance obligatoire au connecteur dans le descripteur du module. La page doit charger le bouton dans le HTML initial et autoriser les scripts, les cadres et les ressources de même origine.

## 2. Réception des pièces

Dans un fichier JavaScript du module appelant chargé après le formulaire, écoutez directement le bouton. Cet exemple conserve les pièces locales et limite aussi le cumul des ajouts. Si votre écran possède déjà une file de pièces, utilisez son mécanisme d’ajout à la place de `DataTransfer`.

```js
const form = document.getElementById('pieces');
const input = form.querySelector('#pieces-locales');
const info = form.querySelector('#pieces-info');
form.querySelector('[data-ddc-v1]')?.addEventListener('dolidriveconnect:result', ({detail}) => {
    if (detail.version !== 1 || detail.status === 'cancel') return;
    if (detail.status === 'error') {
        info.textContent = detail.error;
        return;
    }
    const files = [...input.files, ...detail.files];
    if (files.length > 3 || files.some(f => f.size > 10 * 1024 * 1024) ||
        files.reduce((total, f) => total + f.size, 0) > 20 * 1024 * 1024) {
        info.textContent = 'Les pièces dépassent la limite du formulaire.';
        return;
    }
    const merged = new DataTransfer();
    for (const file of files) merged.items.add(file);
    input.files = merged.files;
    input.dispatchEvent(new Event('change', {bubbles:true}));
    info.textContent = files.length + ' pièce(s) dans le formulaire.';
});
```

Le bouton est de type `button`. Il ne soumet pas le formulaire. Le résultat est envoyé une seule fois à la fermeture du sélecteur. L’événement ne remonte pas dans le document.

| Champ de `detail` | Valeurs |
|---|---|
| `version` | Entier `1` |
| `status` | `ok` si la sélection complète a été transmise, `cancel` à la fermeture manuelle, `error` si le sélecteur est indisponible ou si le retour est invalide |
| `files` | Tableau d’objets `File` en ordre de sélection. Tableau vide en cas d’annulation ou d’erreur |
| `error` | Message localisé pour `error`, chaîne vide dans les autres cas |

Sans transmission progressive, en mode classique, une erreur de téléchargement s’affiche dans le sélecteur. L’utilisateur peut retirer le fichier ou le vérifier à nouveau. Tant que le lot complet n’est pas prêt, aucun fichier ne passe au formulaire. Une annulation dans Google Picker ramène à la liste courante. Fermer le sélecteur DoliDrive Connect annule tout le lot.

## 3. Disponibilité et limites

Après chargement conditionnel de la classe, `Api::status()` donne un état local sans requête Google.

| État | Sens |
|---|---|
| `ready` | Configuration et liaison présentes. Un transfert réel reste soumis à Google et au réseau. |
| `disabled` | Connecteur désactivé |
| `denied` | Compte externe ou droit manquant |
| `unavailable` | Configuration, HTTPS, stockage ou chiffrement indisponible |
| `unlinked` | Compte à connecter dans Mon Google Drive |
| `consent` | Nouvelle autorisation nécessaire |

`Api::button()` renvoie une chaîne vide quand le connecteur ou la liaison ne sont pas prêts, quand le module appelant est désactivé ou quand la session est fermée. Une option inconnue ou invalide lève `InvalidArgumentException`. La méthode `Api::options()` permet de valider les paramètres seuls.

| Option | Règle |
|---|---|
| `label` | Obligatoire. Nom du formulaire destinataire, texte simple de 120 octets maximum |
| `accept` | Obligatoire. Liste non vide d’extensions minuscules sans point |
| `progressive` | Booléen facultatif depuis la 0.9.0. Par défaut `false`. Omettre sur les versions précédentes. |
| `directPicker` | Booléen facultatif depuis la 0.8.0. Par défaut `false` pour conserver la revue et la confirmation |
| `maxFiles` | 1 à 100 fichiers par sélection, 100 par défaut |
| `maxFileBytes` | 1 à 26 214 400 octets par fichier, 25 Mio par défaut, plafonné au volume total |
| `maxTotalBytes` | 1 à 104 857 600 octets par sélection, 100 Mio par défaut |

Les extensions acceptées sont `pdf`, `jpg`, `jpeg`, `png`, `tif`, `tiff`, `webp`, `gif`, `csv`, `tsv`, `txt`, `doc`, `xls`, `ppt`, `docx`, `xlsx`, `pptx`, `ods`, `odt`, `odp`. Les fichiers natifs Google doivent d’abord être exportés. L’API contrôle l’extension, des signatures simples ou l’absence d’octets nuls pour le texte, la taille et la version. Elle vérifie aussi l’empreinte SHA-256 lorsque Google la fournit.

## 4. Responsabilités et confidentialité

- Les limites valent pour un appel. Ajustez-les aux capacités du formulaire et de son serveur. Les contrôles dans le navigateur servent à guider l’utilisateur. Avant toute conservation, le serveur destinataire doit vérifier la session, les droits métier, la protection CSRF, les formats réels, la taille cumulée, les doublons et les règles de sécurité. Appliquez votre contrôle antivirus. Traitez les noms et le type MIME comme des données non fiables.
- La fenêtre de sélection s’ouvre sur la même origine HTTPS. La référence du bouton est associée à la session, à l’utilisateur, à l’entité et au module appelant pour une heure. Les 32 dernières références sont conservées au maximum. Rechargez le formulaire en cas d’expiration après avoir préservé les saisies.
- Chaque ouverture utilise un canal de communication distinct. Le sélecteur vérifie la fenêtre et l’origine. Le résultat ne contient ni jeton OAuth, ni clé Picker, ni identifiant Drive. Les modules installés sur la même origine doivent rester de confiance. Ils partagent l’environnement PHP et le navigateur.
- Les fichiers vont directement de Google au navigateur. Le connecteur ne les dépose ni dans la GED ni dans un répertoire temporaire PHP pour ce parcours. Les transferts de la page GED autonome suivent leur circuit habituel. Présentez à l’utilisateur la destination et la durée de conservation des pièces.
- L’API nécessite un navigateur récent compatible avec les modules JavaScript, les fenêtres de dialogue HTML, MessageChannel, File et Web Crypto. Le navigateur doit pouvoir joindre les services Google. Une politique de sécurité bloquant les cadres de même origine peut empêcher l’ouverture du sélecteur.
