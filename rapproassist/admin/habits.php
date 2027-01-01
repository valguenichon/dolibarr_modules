<?php
require __DIR__.'/../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
require_once __DIR__.'/../history.php';
require_once __DIR__.'/../pending.php';
if(!$user->admin||$user->socid||!isModEnabled('rapproassist')||!isModEnabled('banque')||
    !$user->hasRight('banque','lire'))accessforbidden();
function raH($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function raRows($sql){
    global $db;
    $res=$db->query($sql);
    if(!$res)throw new RuntimeException();
    while($row=$db->fetch_object($res))yield $row;
}
function raOptions($items,$selected){
    foreach($items as $value=>$text)echo '<option value="'.raH($value).'"'.((string)$selected===(string)$value?' selected':'').'>'.raH($text).'</option>';
}
function raHidden($items){
    foreach($items as $k=>$v)echo '<input type="hidden" name="'.$k.'" value="'.raH($v).'">';
}
$post=$_SERVER['REQUEST_METHOD']==='POST';
if($post&&(!is_string($_POST['token']??null)||empty($_POST['token'])||!hash_equals(currentToken(),$_POST['token'])))accessforbidden();
header('Cache-Control: no-store');
try{
    $entity=(int)$conf->entity;
    $prefix=MAIN_DB_PREFIX;
    $accounts=[];
    foreach(raRows("SELECT rowid,label FROM ".$prefix."bank_account WHERE entity=$entity AND clos=0 AND currency_code='EUR' AND courant<>2 ORDER BY rowid") as $a)$accounts[(int)$a->rowid]=$a->label;
    $id=(int)($post?($_POST['account']??0):($_GET['account']??array_key_first($accounts)));
    if(!$id||!isset($accounts[$id]))throw new RuntimeException();
    $dir=raStorage();
    if($post)$release=raBeginEdit($dir);
    $memory=raHabits($dir,$id);
    $rules=raPreferences($dir,$id);
    $version=hash('sha256',serialize([$id,$memory,$rules]));
    $categories=[0=>'Automatique'];
    $type=(int)(new Categorie($db))->getMapId()[Categorie::TYPE_BANK_LINE];
    foreach(raRows("SELECT rowid,label FROM ".$prefix."categorie WHERE entity=$entity AND type=$type ORDER BY label") as $c)$categories[(int)$c->rowid]=$c->label;
    $modes=[''=>'Automatique'];
    $supported=['CB'=>'Carte','PRE'=>'Prélèvement','VIR'=>'Virement'];
    foreach(raRows("SELECT code FROM ".$prefix."c_paiement WHERE active=1 AND entity IN (".getEntity('c_paiement').")") as $m)
        if(isset($supported[$m->code]))$modes[$m->code]=$supported[$m->code];
    $import=$post&&($_POST['action']??'')==='recover';
    $inspect=!$post&&isset($_GET['preview']);
    if($inspect||$import){
        $today=date('Y-m-d');
        $where="fk_account=$id AND rappro=1 AND dateo<='$today 23:59:59' AND dateo>='2000-01-01'";
        $latest=raRows("SELECT MAX(dateo) AS last_date FROM ".$prefix."bank WHERE $where")->current()->last_date??null;
        $added=$preview=[];
        if($latest){
            $end=new DateTimeImmutable(substr($latest,0,7).'-01');
            $from=$end->modify('-11 months')->format('Y-m-d');
            $lines=raRows("SELECT rowid,dateo,label,amount,fk_type FROM ".$prefix."bank WHERE $where AND dateo>='$from' ORDER BY dateo DESC,rowid DESC");
            [$added,$preview]=raRecoverHistory($lines,$memory);
        }
        $digest=hash('sha256',serialize([$version,$added,$preview]));
        if($import){
            if(!$added||$version!==($_POST['version']??'')||$digest!==($_POST['digest']??'')){
                setEventMessages('Aperçu périmé. Relancez la récupération.',null,'warnings');
                header('Location: habits.php?account='.$id,true,303);
                exit;
            }
            raSaveHabits($dir,$id,$memory+$added);
            $release();
            setEventMessages(count($added).' écriture(s) intégrée(s) aux habitudes privées.',null,'mesgs');
            header('Location: habits.php?account='.$id,true,303);
            exit;
        }
    }
    $groups=[];
    foreach(array_chunk(array_map('intval',array_keys($memory)),250) as $ids){
        $sql="SELECT b.rowid,b.label,b.amount,b.fk_type,cl.fk_categ FROM ".$prefix."bank b LEFT JOIN ".$prefix."category_bankline cl ON cl.lineid=b.rowid WHERE b.fk_account=$id AND b.rappro=1 AND b.rowid IN (".implode(',',$ids).")";
        foreach(raRows($sql) as $b){
            [$key,$period,$amount]=$memory[$b->rowid];
            if($amount!==(int)round($b->amount*100))continue;
            $groups[$key]['ids'][$b->rowid]=true;
            $groups[$key]['categories'][(int)$b->fk_categ]=true;
            if(($groups[$key]['last']??'')<=$period){
                $groups[$key]['last']=$period;
                $groups[$key]['name']=$b->label;
                $groups[$key]['sign']=$amount<0?'Débit':'Crédit';
                $groups[$key]['mode']=$b->fk_type;
            }
        }
    }
    foreach($rules as $key=>$rule)$groups[$key]??=['name'=>$rule['label']?:'Association sans ligne active','last'=>'','ids'=>[],'categories'=>[],'sign'=>'','mode'=>''];
    $fields=['label'=>'Libellé','category'=>'Catégorie','mode'=>'Mode','exempt'=>'Dispense'];
    if($post){
        $action=$_POST['action']??'';
        $key=$_POST['profile']??'';
        if(($version!==($_POST['version']??''))||!is_string($key)||($action!=='reset'&&!isset($groups[$key])))throw new RuntimeException();
        if($action==='save'){
            $label=$_POST['caption']??null;
            $category=$_POST['category']??'';
            $mode=$_POST['mode']??null;
            $off=$_POST['off']??[];
            if(!is_string($label)||!preg_match('/^[^<>\x00-\x1F]{0,200}$/uD',$label)||
                !is_string($category)||!ctype_digit($category)||!isset($categories[(int)$category])||
                !is_string($mode)||!isset($modes[$mode])||!is_array($off)||array_diff($off,array_keys($fields)))throw new RuntimeException();
            $rule=['label'=>trim($label),'category'=>(int)$category,'mode'=>$mode,'off'=>array_values($off),
                'exempt'=>($_POST['exempt']??'')==='yes'&&!in_array('exempt',$off,true)];
            if(array_filter($rule))$rules[$key]=$rule;
            else unset($rules[$key]);
        }elseif(in_array($action,['reset','forget'],true)&&($_POST['confirm']??'')==='yes'){
            if($action==='reset')$rules=$memory=[];
            else{
                unset($rules[$key]);
                $memory=array_filter($memory,fn($row)=>$row[0]!==$key);
            }
        }else throw new RuntimeException();
        raSavePreferences($dir,$id,$rules);
        if($action!=='save')raSaveHabits($dir,$id,$memory);
        $release();
        setEventMessages('Apprentissages mis à jour.',null,'mesgs');
        header('Location: habits.php?account='.$id,true,303);
        exit;
    }
    uasort($groups,fn($a,$b)=>strcmp($b['last'],$a['last']));
}catch(Throwable $e){
    setEventMessages('Compte indisponible ou modification impossible. Vérifiez le compte, la confirmation et les fichiers privés puis rechargez la page.',null,'errors');
    header('Location: setup.php',true,303);
    exit;
}
llxHeader('','Apprentissages');
print load_fiche_titre('Rapproassist · Apprentissages','<a href="setup.php">Configuration</a>','title_setup');
echo '<form method="get"><label>Compte <select name="account">';
raOptions($accounts,$id);
echo '</select></label> <button class="button">Afficher</button></form>
<p>Vos associations privées pour ce compte. Les corrections concernent les prochaines préparations. Les écritures et brouillons enregistrés restent intacts.</p>
<p>Oublier retire la mémoire privée. Les écritures rapprochées dans Dolibarr peuvent encore fournir des suggestions. Pour les masquer, désactivez les champs concernés.</p>';
$hidden=['account'=>$id,'version'=>$version,'token'=>newToken()];
if(!$inspect){
    echo '<p><a class="button" href="habits.php?account='.$id.'&amp;preview=1">Récupérer l’historique</a></p>';
}else{
    echo '<h3>Aperçu · '.raH($accounts[$id]).'</h3>';
    if(!$added)echo '<p>Aucune nouvelle écriture rapprochée exploitable sur cette période.</p>';
    else{
        echo '<p>'.count($added).' écriture(s) à intégrer, de '.substr($from,0,7).' à '.$end->format('Y-m').'. Les libellés, modes et catégories seront relus dans Dolibarr. Aucune dispense ne sera déduite.</p>
        <table class="noborder centpercent"><tr class="liste_titre"><th>Dernier libellé</th><th>Sens</th><th>Mode</th><th>Occurrences à ajouter</th><th>Dernier mois</th></tr>';
        foreach($preview as $item)echo '<tr class="oddeven"><td>'.raH($item['label']).'</td><td>'.$item['sign'].'</td><td>'.raH($item['mode']?($modes[$item['mode']]??$item['mode']):'—').'</td><td>'.$item['count'].'</td><td>'.$item['last'].'</td></tr>';
        echo '</table><form method="post">';
        raHidden($hidden+['action'=>'recover','digest'=>$digest]);
        echo '<button class="button">Confirmer la récupération</button></form>';
    }
    echo '<p><a href="habits.php?account='.$id.'">Retour aux habitudes</a></p>';
    llxFooter();
    $db->close();
    exit;
}
if(!$groups)echo '<p>Aucune association active.</p>';
else echo '<table class="noborder centpercent"><tr class="liste_titre"><th>Bénéficiaire · dernière écriture</th><th>Catégorie observée</th><th>Occurrences</th><th>Dernier mois</th><th>Réglages</th></tr>';
foreach($groups as $key=>$group){
    $rule=$rules[$key]??[];
    $cat=count($group['categories'])===1?array_key_first($group['categories']):null;
    echo '<tr class="oddeven"><td>'.raH($group['name']).'<br><small>'.raH($group['sign'].' · '.$group['mode'].' · '.substr($key,0,8)).'</small></td>
    <td>'.raH($cat?($categories[$cat]??'Indisponible'):'Variable ou absente').'</td><td>'.count($group['ids']).'</td><td>'.raH($group['last']).'</td>
    <td><details><summary>'.($rule?'Modifier · personnalisé':'Modifier').'</summary><form method="post">';
    raHidden($hidden+['profile'=>$key,'action'=>'save']);
    echo '<p><label>Libellé préféré <input name="caption" maxlength="200" placeholder="Automatique" value="'.raH($rule['label']??'').'"></label></p>
    <p><label>Catégorie <select name="category">';
    raOptions($categories,$rule['category']??0);
    echo '</select></label> <label>Mode si inconnu <select name="mode">';
    raOptions($modes,$rule['mode']??'');
    echo '</select></label></p><p><label><input type="checkbox" name="exempt" value="yes"'.(!empty($rule['exempt'])?' checked':'').'> Toujours dispenser sans pièce correspondante, quel que soit le montant</label></p><p>Désactiver les suggestions historiques<br>';
    foreach($fields as $field=>$title)echo '<label><input type="checkbox" name="off[]" value="'.$field.'"'.(in_array($field,$rule['off']??[],true)?' checked':'').'> '.$title.'</label> ';
    echo '</p><button class="button">Enregistrer</button></form><hr><form method="post">';
    raHidden($hidden+['profile'=>$key,'action'=>'forget']);
    echo '<label><input type="checkbox" required name="confirm" value="yes"> Confirmer</label> <button class="button">Oublier</button></form></details></td></tr>';
}
if($groups)echo '</table>';
if($memory||$rules){
    echo '<form method="post">';
    raHidden($hidden+['action'=>'reset']);
    echo '<p><label><input type="checkbox" required name="confirm" value="yes"> Effacer toutes mes associations et mes règles pour ce compte</label> <button class="button">Réinitialiser</button></p></form>';
}
llxFooter();
$db->close();
