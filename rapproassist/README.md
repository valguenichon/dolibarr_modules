# Rapproassist 0.24.2

[Historique des versions](CHANGELOG.md)

Rapproassist permet de préparer un rapprochement bancaire mensuel, d’associer les justificatifs aux opérations et de simuler la validation avant toute écriture.

## Cohérence bancaire entre les mois

Cliquer sur l’icône à droite du **solde initial** pour consulter les contrôles. Sur un export sans soldes, il apparaît dans la carte de variation. Le détail est également disponible dans la simulation.

- **Soldes concordants** indique que les soldes comparés concordent. Les décisions de rapprochement restent à vérifier.
- **À vérifier** signale notamment un historique incomplet, des lignes en attente ou un PDF précédent indisponible. Ce signal n’impose aucune confirmation supplémentaire.
- **Écart de solde** indique une différence chiffrée qui n’empêche pas le rapprochement du mois affiché. Cocher la case dédiée après vérification, puis confirmer la validation bancaire habituelle. Le serveur recalcule les contrôles. Si le résultat a changé, relancer la simulation. Une incohérence interne du relevé ou un doublon bloquant reste soumis aux contrôles existants.

Le module compare l’ouverture du PDF à la clôture du PDF du mois précédent du même compte, puis au cumul des numéros de relevé antérieurs selon Dolibarr. Il projette la clôture après rapprochement intégral et contrôle le solde réel du relevé terminé. Les écarts sont exprimés en euros, dans le sens PDF moins référence. Aucune écriture de correction n’est créée.

Les douze mois précédents sont examinés à partir du premier mois connu. Les numéros calendaires donnent la période. Pour un numéro libre, la dernière date d’opération sert d’indice. Un mois sans mouvement peut donc apparaître absent. Les pistes de même montant absolu proviennent du mois courant et des deux mois précédents. Une concordance de montant seule ne démontre pas la cause de l’écart.

La clôture conserve uniquement le numéro et le solde final disponible dans un fichier privé par compte et par mois, sous le répertoire de l’utilisateur et de l’entité. Les anciens dossiers déjà clos sans ces données restent comparables à l’historique natif, sans reconstitution artificielle du solde PDF. Un mois précédent encore ouvert peut fournir un solde provisoire.

## Habitudes de saisie

### Mise à jour depuis la 0.23.1

Sauvegarder le répertoire de données privé de Rapproassist et la base. Déployer `module_rapproassist-0.24.2.zip` dans Configuration → Modules/Applications, puis rouvrir le module et actualiser la page sans cache. Aucune migration SQL. Les brouillons et associations de la 0.21.3 restent lisibles. Vérifier les premiers résultats en simulation.

### Récupérer l’historique

Dans **Configuration de Rapproassist → Apprentissages → Gérer mes habitudes**, sélectionner le compte, cliquer sur **Afficher** puis **Récupérer l’historique**. Vérifier les groupes proposés avant de confirmer. L’aperçu couvre le dernier mois rapproché et les onze mois précédents, sans dates futures. Le module ignore les lignes déjà mémorisées, les chèques, les remboursements identifiés et les libellés inexploitables. Une seule occurrence peut alimenter une suggestion.

Seule la mémoire privée du compte est complétée. Les catégories et modes sont relus dans Dolibarr. Un ancien libellé bancaire remplacé dans Dolibarr ne peut pas être reconstitué. Aucune dispense de justificatif n’est déduite. Une nouvelle récupération peut réintégrer des lignes oubliées volontairement. Les écritures du mois en cours de préparation ou des mois suivants ne servent pas à prédire ce mois.

### Suggestions

Les écritures rapprochées des douze mois précédant le relevé alimentent des suggestions distinctes de libellé, de catégorie et de mode de paiement. Les trois derniers mois ont plus de poids. Chaque écriture compte une fois, même avec plusieurs catégories. Les références finales identifiées (REF, mandat, facture) peuvent varier. Le sens de l’opération et le mode détecté distinguent les associations privées. Les anciennes empreintes restent reconnues sur leur libellé d’origine. Les nouvelles variantes se regroupent après rapprochement avec cette version.

Une occurrence donne une piste. Plusieurs occurrences dans un même mois peuvent donner une suggestion probable. Deux mois concordants peuvent suffire au préremplissage, même à montant variable. En cas de conflit, une valeur doit réunir au moins 60 % des voix pondérées et être cohérente avec le dernier mois observé. Un préremplissage exige alors 80 % et trois mois observés concordants en dernier lieu. À égalité le module s’abstient. Le survol du bouton Historique indique le niveau le plus prudent des propositions regroupées.

Le mode détecté sur le relevé, les libellés enrichis par une pièce et les corrections du brouillon restent prioritaires. Une suggestion historique de catégorie en conflit avec le libellé reste à confirmer. Les chèques et remboursements sont exclus des associations automatiques. Une dispense répétée sur deux mois à montant identique est proposée manuellement si aucune pièce ne correspond.

### Gérer mes habitudes

Ouvrir **Configuration de Rapproassist → Apprentissages → Gérer mes habitudes**. Sélectionner le compte puis ouvrir **Modifier** sur une ligne. Le libellé affiché est celui de la dernière écriture rapprochée du groupe. Les corrections sont privées pour l’utilisateur, l’entité et le compte. On peut définir un libellé préféré, une catégorie ou un mode de secours, désactiver les suggestions historiques champ par champ et oublier une association.

La case de dispense permanente suivie d’un enregistrement explicite préremplit « Non requise » pour les nouvelles opérations reconnues sans indice de pièce, même si le montant varie. Réserver ce réglage aux bénéficiaires pour lesquels cette dispense est réellement systématique. Le choix reste modifiable avant simulation.

Les rapprochements confirmés enregistrent les associations dans `habits-<compte>.dat` sous le dossier privé de l’utilisateur, avec une fenêtre de douze mois à partir du dernier mois appris. Les choix explicites sont conservés dans `preferences-<compte>.dat` jusqu’à suppression. Protéger ces fichiers comme les brouillons. La réinitialisation efface les deux mémoires du compte sélectionné. Les écritures natives restent consultées pour les suggestions. La simulation et la création seule n’apprennent rien.

## Gestion des justificatifs

Cette version reprend le moteur de reconnaissance de la 0.22.1. Si une version expérimentale 0.23.x a été installée, sauvegarder les données, remplacer les fichiers du module et actualiser la page sans cache.

- Choisir une pièce principale dans la liste habituelle. Si plusieurs fichiers sont disponibles, **Gérer les pièces…** dans cette liste ouvre les affectations de la ligne. Choisir une autre pièce déjà importée puis cliquer sur **Ajouter**. La première pièce reste la source du libellé proposé.
- Dans la liste des fichiers du relevé, **Voir** ouvre chaque justificatif PDF ou image, même sans affectation, ainsi que le relevé PDF original lorsqu’il est disponible. Le téléchargement reste possible si le navigateur ne dispose pas d’une visionneuse PDF. Pour ajouter un fichier absent de la liste, utiliser la zone de dépôt habituelle.
- Un même justificatif peut servir sur plusieurs lignes. Les numéros de ligne apparaissent dans la fenêtre et dans la simulation. Une seule copie par fichier est jointe au relevé.
- **Retirer** supprime le lien sur cette ligne. Si la pièce principale est retirée, la suivante devient principale. Pour déplacer une pièce, la retirer puis la sélectionner sur la ligne voulue. Les documents déjà joints dans Dolibarr sont conservés.
- Dans chaque relevé, utiliser le filtre **Pièce manquante** du tableau pour retrouver les opérations à compléter.
- Après rapprochement intégral, rouvrir le mois terminé, importer et affecter les pièces puis cliquer sur **Joindre les documents au relevé Dolibarr**. Aucune opération bancaire n’est recréée. Garder le mois ouvert tant que des pièces restent à récupérer. Après clôture définitive, utiliser les documents du relevé natif.

## Justificatifs

Les nouvelles règles de lecture s’appliquent aux nouveaux imports. Les brouillons existants conservent leurs données. Vérifiez les pièces partagées et les propositions fondées sur la date du fichier, notamment pour les notes manuscrites.

## Clore un relevé terminé

Après rapprochement intégral, les écritures sont en lecture seule. Les soldes affichés proviennent du PDF. L’avertissement compare le solde initial du PDF à la somme des écritures dont le numéro de relevé est non vide et inférieur au numéro courant, comme dans Dolibarr 22. Vérifiez tout écart avant de clore.

Pour compléter un relevé, ajoutez les fichiers et vérifiez leur affectation. Le bouton de transfert apparaît si des documents sélectionnés restent à joindre. Une fois le transfert vérifié, « Clore le relevé » supprime après confirmation le dossier de Rapproassist et ses fichiers temporaires non partagés, y compris les pièces non affectées. Le relevé Dolibarr, ses pièces jointes, les écritures et les catégories sont conservés. Une fois le dossier clos, les ajouts restent possibles dans Dolibarr.

## Supprimer un brouillon

Ouvrir un mois en attente puis déplier « Options du brouillon » en bas de page. Vérifier le compte et le mois, cocher la confirmation et cliquer sur « Supprimer le brouillon ». La suppression est définitive. Les pièces partagées avec d’autres mois, les écritures bancaires et les documents déjà joints dans Dolibarr sont conservés. Les relevés terminés ne proposent pas cette action.

## Reconnaissance du relevé

Pour un nouveau mois, le premier compte bancaire actif en euros, par identifiant croissant, est présélectionné. Vérifier ce choix. Un brouillon ouvert conserve son compte. Le module ne valide pas l’IBAN.

La présélection PDF utilise le texte des deux premières pages et de la dernière. Elle combine les mentions de solde, les colonnes débit et crédit, les titres bancaires, les dates et les montants. Le nom du PDF ne détermine pas sa nature. Si plusieurs candidats existent, choisir le bon. Le bouton « Choisir comme relevé » reste visible sur les autres PDF locaux, y compris ceux extraits d’un ZIP. Les imports Drive sont réservés aux justificatifs. CSV et OFX sont candidats par extension, puis leur contenu est vérifié lors de l’analyse. La sélection manuelle ne dispense pas des contrôles de lecture, du mois et des soldes.

## Suivre plusieurs mois

Sélectionnez Nouveau relevé, choisissez le compte, déposez le relevé PDF, CSV ou OFX et vos justificatifs ensemble ou en plusieurs fois sous le compte. Vérifiez le relevé indiqué à droite. Si nécessaire, utilisez « Choisir comme relevé » pour désigner le PDF. Après désignation manuelle du relevé, tous les autres PDF sont inclus comme justificatifs. Retirez les autres relevés éventuels avant analyse. Les exports CSV et OFX supplémentaires doivent être retirés. Retirez tout autre document inutile avant l’analyse. Avec des justificatifs, l’analyse démarre automatiquement une fois le relevé identifié et le mois disponible. Sans justificatif, cliquez sur « Créer et analyser ». Les montants extraits servent aux suggestions et restent masqués dans la liste des fichiers. Un brouillon est identifié par utilisateur, entité, compte et mois. Les modifications sont enregistrées automatiquement. En cas d’échec, corrigez la saisie ou cliquez sur « Réessayer ». Les fichiers en attente sont ajoutés lors de leur analyse. Pour compléter un mois, sélectionnez-le, cliquez sur Ouvrir puis ajoutez les fichiers. Les pièces nouvelles peuvent compléter les lignes en attente ou manquantes. Les pièces déjà affectées restent sélectionnées.

Le brouillon est indépendant du relevé bancaire natif. Dolibarr regroupe les lignes rapprochées par numéro de relevé et compte. Le module déplace le mois dans le groupe Terminés lorsque chaque opération est couverte par une ligne rapprochée du même relevé, avec contrôle du nombre de lignes, des montants signés, des dates à sept jours près et des paiements répétés. Un rapprochement annulé peut donc réafficher le mois en attente. Aucune suppression automatique des données.

## Catégories obligatoires

Les catégories bancaires sont gérées séparément dans Dolibarr. Après une modification, rechargez le brouillon enregistré pour actualiser les choix.

| Catégorie suggérée | Exemples de libellés |
| --- | --- |
| Loyers et charges locatives | Loyer du local, location box |
| Téléphone et Internet | Orange SA, SFR, fibre |
| Carburant | Carburant, essence, gazole |
| Frais de déplacement | Remb. frais kilométriques |
| Repas | Restaurant, repas bénévoles |
| Frais bancaires | Tenue de compte, agios |
| Assurances | Assurance annuelle |
| Imprimerie | Impressions, photocopies |

Les suggestions utilisent le libellé modifiable et les catégories bancaires disponibles. Un clic sur la proposition confirme le choix. En cas de doute ou de catégories concurrentes, utilisez le sélecteur. Un nom de bénéficiaire seul peut nécessiter un libellé plus explicite. Le filtre « Sans catégorie » affiche les lignes à compléter.

Les décisions en brouillon restent possibles. Chaque création ou rapprochement bancaire nécessite une catégorie sur toutes les lignes du mois, même celles masquées.

Le sélecteur Catégorie utilise les rubriques bancaires de l’entité. Il transmet une catégorie à la création ou lors du rapprochement exécuté par le module. Il ne supprime pas les catégories existantes et ne modifie pas rétroactivement les écritures déjà rapprochées.

## Stockage et pièces jointes

Le dossier DOL_DATA_ROOT/rapproassist doit être inscriptible et protégé contre tout accès web direct, comme les autres documents Dolibarr. Il contient les brouillons JSON et les justificatifs originaux, séparés par entité et utilisateur. Prévoir sauvegarde, espace disque et politique de conservation. Les sessions 0.8.1 ne contiennent pas les originaux et ne sont pas importées. Réimporter les données nécessaires.

Le module conserve le PDF bancaire original avec le brouillon. Après validation réelle et rapprochement intégral, il copie automatiquement ce PDF et les justificatifs sélectionnés dans les documents du relevé Dolibarr. Le PDF garde son nom d’origine. Un fichier identique déjà présent sous ce nom est reconnu. Un fichier différent portant ce nom bloque la copie du PDF pour éviter tout écrasement. Les justificatifs reçoivent un suffixe et les pièces identiques sont copiées une seule fois. La limite du PDF est de 25 Mo et les limites PHP de l’hébergeur s’appliquent.

À l’ouverture d’un ancien brouillon sans original, le navigateur recherche le relevé parmi les PDF non affectés conservés sur le serveur. Il vérifie en priorité le nom attendu, puis les indices bancaires du contenu. Le serveur compare les opérations et les soldes au brouillon avant le reclassement. Les autres affectations sont conservées. Si le relevé manque, déposez-le dans la zone habituelle. Si son empreinte est déjà connue, il faut fournir le même fichier.

Les fichiers sont conservés avec le brouillon dès l’import réussi. Les fichiers en attente d’analyse restent dans le navigateur. Après rapprochement intégral et copie réussie, le module vérifie les empreintes des documents joints avant de supprimer leurs copies temporaires. Il conserve les pièces non affectées et les fichiers nécessaires à un autre brouillon. Une copie interrompue laisse les fichiers temporaires disponibles. Pour la reprendre ou joindre un document ajouté après rapprochement, ouvrez le mois dans « Terminés » puis cliquez sur « Joindre les documents au relevé Dolibarr ». Cette action ne crée aucune écriture.

## Tableau mensuel

Dès la fin de l’analyse, consultez le relevé et les correspondances Dolibarr dans le même tableau. Le compte peut déjà contenir des écritures. Les dates et les montants proviennent du relevé. Les modes proposés dépendent des modes actifs. Une ligne avec plusieurs candidats ou un candidat partagé demande un contrôle manuel. Les libellés et modes proposés servent uniquement aux créations. La date de valeur reprend la date de l’opération.

Sélectionnez une pièce après vérification. Le libellé proposé se met à jour si vous ne l’avez pas modifié. Utilisez Appliquer pour remplacer volontairement une correction. Le module signale immédiatement les pièces partagées.

La sauvegarde automatique du brouillon conserve sur le serveur toutes les lignes, y compris celles masquées par les filtres. Les pièces choisies, libellés, modes, chèques, catégories, décisions et numéro de relevé restent disponibles après déconnexion. Les décisions préparées ne déclenchent aucune écriture à l’enregistrement du brouillon.

## Validation réelle du mois

Cette version permet de modifier le compte bancaire. Les anciennes constantes de test ne pilotent plus la validation. Le module reste limité aux administrateurs internes avec lecture et modification bancaires, plus le droit de rapprochement pour les décisions concernées. L’euro est requis comme devise de base. Sur MySQL, les tables bancaires doivent utiliser InnoDB.

1. Sauvegarder la base et les documents avant la première utilisation. Faire un essai sur une copie de Dolibarr si possible.
2. Relire le relevé original. Vérifier le compte, les dates, les répétitions de montant, le nom du relevé et les justificatifs. Le module ne contrôle pas l’IBAN.
3. Choisir les décisions et catégories. Lancer « Simuler la validation bancaire ». Le récapitulatif porte sur tout le mois. Les pièces manquantes ou à examiner sont signalées et ne sont pas copiées.
4. En bas du récapitulatif, cocher la confirmation et cliquer sur « Valider définitivement en banque ». La dernière simulation de la session est utilisable une seule fois pendant dix minutes. Une modification nécessite une nouvelle simulation.
5. Contrôler le bilan et ouvrir le relevé actualisé. « Créer uniquement » laisse le mois en attente. Un rapprochement intégral classe le relevé dans « Terminés ».

Les créations et rapprochements utilisent les méthodes natives de Dolibarr dans une transaction. Le module relit les écritures sous verrou et vérifie les catégories et les lignes avant la validation. En cas d’erreur avant la validation, il demande l’annulation du lot. Si la réponse est perdue ou le résultat incertain, contrôler les lignes du compte avant de recommencer. Une erreur de copie après validation laisse les écritures en place.

## PDF mensuel en priorité

Choisir le compte et le PDF texte. Le module cherche la date d’arrêté ou la fin de période, puis le mois des dates complètes des opérations. Le mois est demandé si nécessaire et pour les exports de secours. Le nom Dolibarr proposé est la date d’arrêté au format AAAAMMJJ. À défaut, le dernier jour du mois est proposé pour vérification. Le navigateur analyse les pages avec PDF.js 5.4.624 inclus localement. Le PDF et les données extraites sont transmis au module. Les justificatifs sont analysés dans le navigateur. Pour un essai, sélectionner novembre 2026 et demo.pdf, avec un solde initial de 100 €, un débit de 24 €, un crédit de 50 € et un solde final de 126 €.

Le lecteur expérimental suppose des colonnes de sens identifiables dans les deux ordres ou des montants explicitement signés en fin de ligne, des dates jour/mois et deux soldes identifiables. Il vérifie la variation et les totaux si reconnus. Contrôler le compte, les libellés et les lignes sur le document original. Le contrôle arithmétique seul ne garantit pas la complétude. Pas de reconnaissance des scans bancaires. Import PDF en lecture seule par défaut. Si la lecture échoue, déposez un CSV ou OFX au même endroit.


Version ciblée Dolibarr 22.0.2 (activation sur DoliAsso à confirmer), PHP ≥ 8.1 avec iconv, ctype et fileinfo, Linux, euros. Décompresser dans htdocs/custom pour obtenir custom/rapproassist/index.php. Activer Banque et caisse puis Rapproassist dans Configuration → Modules. Identifiant provisoire 587413, vérifier sa disponibilité. Accès administrateur interne avec lecture bancaire. Ouvrir Banque et caisse → Rapprochement assisté ou /custom/rapproassist/index.php.

## Essai sans modification des comptes

Sélectionner un compte de test, avril 2026 et exemple.csv. Attendre deux opérations et une variation de −54 €. Joindre éventuellement un PDF contenant 84,00. Contrôler le nombre de fichiers reçus, les totaux et les correspondances. Les données sont conservées dans le brouillon.

CSV UTF-8 ou Windows-1252, date JJ/MM/AAAA, libellé et montant signé ou débit et crédit. Séparateurs point-virgule, tabulation ou virgule. Un seul mois, une ligne physique par opération. Vérifier la période, le compte et l'exhaustivité sur le relevé original. Aucun contrôle des soldes ni de l'IBAN. Numéro proposé selon les dates d'opération et les numéros existants du mois ou des deux mois précédents. Vérifier notamment les changements de mois.

## Pièces

Sélectionnez des PDF, JPEG ou PNG de 25 Mo maximum chacun. Le navigateur analyse chaque page PDF et applique une reconnaissance optique française si aucun montant n’est trouvé dans le texte de la page. Pour un reçu photographié, utiliser directement le JPEG ou PNG. Laisser la page ouverte pendant le traitement. Les originaux et les résultats de lecture sont transmis à votre Dolibarr. Une pièce proposée peut contenir un sous-total ou être proposée plusieurs fois. Contrôler les originaux. Pour Drive, suivre le guide GOOGLE-DRIVE.md inclus dans le module.

Le module embarque PDF.js, Tesseract.js 6.0.1, tesseract.js-core 6.0.0 et fra.traineddata de tessdata_fast (tesseract-ocr, Apache 2.0). Voir js/ocr pour les licences. L’hébergeur doit servir les fichiers locaux et le navigateur autoriser les workers et WebAssembly. Aucune API OCR externe. En cas de blocage, le statut indique OCR indisponible.

## Import OFX expérimental

Choisir un seul export par analyse, classique ou Money. Détection par contenu. Tests synthétiques SGML et XML, à confirmer sur les exports de La Banque Postale. Une liste EUR, dates DTPOSTED toutes dans le mois, montants signés, NAME et/ou MEMO. Contrôle des FITID non vides répétés dans le fichier uniquement. Aucun contrôle automatique du compte ou des soldes OFX. Comparer les totaux avec le PDF officiel.

## Contrôle des totaux

Les débits et crédits affichés sont calculés à partir des opérations. Le lecteur vérifie chaque total imprimé reconnu, y compris les totaux séparés ou répétés à l’identique. Un écart de solde, un total contradictoire ou différent du montant calculé bloque l’analyse. En cas de total absent ou non identifiable, un avertissement invite à comparer le PDF original avec les lignes affichées en lecture seule. Une colonne vide n’est jamais assimilée à un zéro imprimé.

## Diagnostic local

Le diagnostic distingue la détection des dates, opérations, en-têtes et soldes par page. En cas d’échec, copier uniquement le bloc Diagnostic pour le support. Les soldes absents peuvent être recopiés depuis le relevé et restent soumis au contrôle de variation et des totaux identifiés. La lecture du PDF ne crée aucune écriture. Lors d’une analyse réussie, les données extraites sont transmises à votre Dolibarr.

## Lecteur indépendant

Dans un navigateur récent, importer read depuis js/statement.js avec PDF.js et son worker dans le même répertoire. Appeler await read(file, mois) avec un File et un mois AAAA-MM. Les options diagnostic(texte) et missingBalance(champ, titre) sont facultatives. La seconde renvoie un solde en centimes ou undefined.

Le résultat expose operations (date, label, amountCents signé, page, source), opening, closing, delta, checks, warnings et, si reconnus, reference et accountSuffix. Les montants sont en centimes. Le mois est fourni et l’euro présumé. Vérifier la période, le compte, les libellés et la devise sur le document. Le numéro éventuellement extrait ne remplace pas la convention Dolibarr. Pour certains libellés de virement incomplets, la ligne suivante est examinée pour proposer un bénéficiaire. Vérifier systématiquement la proposition sur le PDF. Les autres libellés restent sur une seule ligne. L’identification de la colonne dépend de la géométrie relative des en-têtes. PDF texte uniquement. Le contrôle arithmétique ne garantit pas la complétude. L’aperçu filtrable est réservé au lecteur autonome. Dans Dolibarr, le même moteur alimente le tableau de rapprochement en lecture seule.

## Choix des justificatifs

Les propositions par montant et les pistes par date restent à vérifier. Pour une pièce sans montant, le lecteur cherche une date AAAAMMJJ, AAAA-MM-JJ ou AAAA_MM_JJ dans son nom et la compare au jour de l’opération ou à la date d’achat par carte. Le module présélectionne la meilleure suggestion unique par montant et date, puis montant, puis date seule si le montant est illisible. À égalité, la ligne reste à examiner. En l’absence d’indice, la pièce est marquée manquante. Les choix enregistrés restent prioritaires. Choisir une pièce principale par ligne, laisser à examiner ou signaler une pièce manquante ou non requise. Une pièce utilisée sur plusieurs lignes est signalée dès la sélection. Le brouillon est persistant. Il ne joint pas les fichiers aux écritures et ne modifie aucun compte.

## Libellés proposés dans la préparation du mois

Le module combine le libellé bancaire et, si son nom suit le modèle date-motif-tiers, le justificatif choisi. Il retire le préfixe ACHAT CB, le mode et la date de carte quand ils sont reconnus. Une mention explicite de remboursement est abrégée en « remb. ». Le libellé final est celui affiché dans ce champ. Les saisies enregistrées en brouillon priment sur les propositions. Vérifier les noms et motifs sur les pièces originales.

## Progression de l’analyse

La barre mesure l’avancement de chaque étape. Le lecteur indique la page du relevé puis le numéro, le nom et la page du justificatif. Pendant la reconnaissance optique, le pourcentage correspond à la page en cours et dépend des notifications du moteur OCR. Le compteur affiche le temps écoulé depuis le lancement. Une animation sans pourcentage accompagne la requête à Dolibarr. Le bouton Analyser reste désactivé pendant le traitement. Une erreur locale restitue le formulaire pour correction.



## Stockage des brouillons

La consultation ne nécessite plus de verrou. Les opérations d’écriture utilisent un répertoire temporaire edition-en-cours dans le dossier privé de l’utilisateur. Le module le libère à la fin de la requête. Seule une demande d’écriture concurrente est bloquée. Les fichiers JSON et les justificatifs de la version 0.9.0 restent utilisables. Le fichier .lock de cette version est ignoré.

Si RA02 persiste après une interruption brutale du processus PHP, faire vérifier par l’administrateur qu’aucune écriture n’est en cours avant de retirer uniquement le répertoire vide edition-en-cours de cet utilisateur. Les autres codes précisent l’étape de stockage concernée. Ne jamais publier les chemins de stockage ni le contenu des brouillons dans une demande d’assistance.


## Archives ZIP

Déposez un ZIP dans la zone commune ou sélectionnez-le avec les autres pièces. Les sous-dossiers sont parcourus dans le navigateur avec zip.js 2.31.0 (BSD-3-Clause, js/LICENSE-zipjs). Seuls les PDF, PNG et JPEG extraits et conservés dans la liste sont transmis à Dolibarr. Vérifiez cette liste avant l’analyse. Les archives imbriquées et les fichiers cachés sont ignorés. Les ZIP chiffrés ne sont pas pris en charge. Utiliser un navigateur récent compatible avec DecompressionStream deflate-raw.

Limites par ZIP de 100 Mo compressés et 100 Mo de pièces décompressées, 2 000 entrées, 25 Mo par justificatif et 500 pièces par brouillon. Les limites PHP de l’hébergement s’appliquent aux pièces extraites. Ajouter les pièces en plusieurs envois si nécessaire.

## Simuler la validation bancaire

Dans le brouillon, cliquer sur « Simuler la validation bancaire ». Le module attend la sauvegarde automatique des dernières modifications puis relit le compte, les catégories et les écritures. L’aperçu inclut toutes les lignes, même masquées par un filtre. « Corriger la ligne » efface les filtres et revient à la saisie.

La simulation décrit les décisions demandées, y compris celles qui nécessitent une correction. « Créer et rapprocher » compte dans les deux colonnes. Une écriture existante rapprochée seule ne change pas le solde. La variation indiquée correspond aux nouvelles écritures. Le calcul du relevé utilise les soldes du PDF. Il ne garantit pas le solde global du compte Dolibarr.

Les erreurs de catégorie, décision, mode, chèque, libellé et correspondance sont signalées. Un rapprochement seul requiert une correspondance unique. Les paiements répétés sur PDF sont traités séparément. Les exports ne permettent pas de créer des chèques ou des opérations de montant répété. Les pièces manquantes sont signalées séparément. La copie automatique intervient après validation réelle et rapprochement intégral.

Aucune méthode d’écriture bancaire ni copie de fichier n’est exécutée par la simulation. L’aperçu reflète la situation au moment de la demande. Les contraintes de la base, les extensions installées et les droits réels en écriture ne sont pas éprouvés par cette lecture seule.
