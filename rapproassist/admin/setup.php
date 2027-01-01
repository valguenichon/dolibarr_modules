<?php
require __DIR__.'/../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once __DIR__.'/../connector.php';
if(empty($user->admin)||$user->socid||!isModEnabled('rapproassist')) accessforbidden();
$key='RAPPROASSIST_USE_DOLIDRIVE';
$enabled=(bool)getDolGlobalInt($key);
$state=raConnectorState();
$ok=$state==='validated';
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(empty($_POST['token'])||!hash_equals(currentToken(),$_POST['token'])||!in_array($_POST['enable']??null,['0','1'],true)) accessforbidden();
    $want=$_POST['enable']==='1';
    if($want&&!$ok) setEventMessages('Validez la configuration de DoliDrive Connect avant activation.',null,'errors');
    elseif(dolibarr_set_const($db,$key,$want?'1':'0','yesno',0,'',(int)$conf->entity)>0){
        $enabled=$want;
        setEventMessages('Configuration enregistrée.',null,'mesgs');
    }else setEventMessages('Enregistrement impossible.',null,'errors');
}
llxHeader('','Configuration de Rapproassist');
print load_fiche_titre('Rapproassist · Sources de justificatifs','','title_setup');
$states=['absent'=>'Module non détecté','disabled'=>'Module installé et désactivé','incompatible'=>'API incompatible ou inaccessible. Version 0.7.0 avec API v1 requise.',
    'incomplete'=>'Module actif · Configuration de cette entité non validée','validated'=>'Module actif · API v1 · Configuration validée',
    'unavailable'=>'Vérification indisponible'];
echo '<form method="post"><input type="hidden" name="token" value="'.htmlspecialchars(newToken(),ENT_QUOTES,'UTF-8').'">
<table class="noborder centpercent"><tr class="liste_titre"><th>Source facultative</th><th>État du connecteur</th><th>Réglage</th></tr>
<tr class="oddeven"><td>Utiliser DoliDrive Connect</td><td>'.$states[$state].'</td><td>
<select name="enable" aria-label="Utiliser DoliDrive Connect"><option value="0">Non</option><option value="1"'.($enabled?' selected':'').(!$ok&&!$enabled?' disabled':'').'>Oui</option></select>
<button class="button" type="submit">Enregistrer</button></td></tr></table></form>
<p>Ce réglage concerne cette entité. L’import local et les ZIP restent disponibles. La connexion personnelle se gère dans DoliDrive Connect.</p>';
if(!$ok&&$enabled) echo '<p class="warning">Option enregistrée, accès suspendu tant que le connecteur est indisponible.</p>';
if(isModEnabled('banque')&&$user->hasRight('banque','lire')){
    echo '<h3>Apprentissages</h3><a class="button" href="habits.php">Gérer mes habitudes</a>';
}
llxFooter();
$db->close();
