<?php
// The ticket binds a single authenticated session to the reviewed draft and bank snapshot.
function raFingerprint($s,$preview,$bank,$targets){
    global $conf,$user;
    return hash('sha256',serialize([(int)$conf->entity,(int)$user->id,$s,$preview,$bank,$targets]));
}
function raTicket($s,$preview,$bank,$targets){
    unset($_SESSION['raConfirmation']);
    if($preview['invalid']||$preview['issues']||!($preview['create']||$preview['match'])) return null;
    $key=bin2hex(random_bytes(24));
    $_SESSION['raConfirmation']=['key'=>$key,'expires'=>time()+600,'digest'=>raFingerprint($s,$preview,$bank,$targets)];
    return $key;
}
function raConfirmPreview($s,$preview,$bank,$targets,$ticket){
    $proof=$_SESSION['raConfirmation']??null;
    unset($_SESSION['raConfirmation']);
    if(!$proof||!is_string($ticket)||!hash_equals($proof['key'],$ticket)||time()>$proof['expires']||
        $preview['invalid']||$preview['issues']||!($preview['create']||$preview['match'])||
        !hash_equals($proof['digest'],raFingerprint($s,$preview,$bank,$targets))){
        throw new RuntimeException('Simulation expirée ou modifiée. Rouvrez le mois et relancez la simulation.');
    }
}
// Called only within the outer Dolibarr transaction, after a fresh locked simulation.
function raWriteMonth(&$s,$bank,$targets,$modes,$preview){
    global $db,$conf,$user;
    raRequireCategories($s);
    if(!$user->hasRight('banque','modifier')||($preview['match']&&!$user->hasRight('banque','consolidate'))||
        $conf->currency!=='EUR'||!$s['rows']) throw new RuntimeException('Compte ou droits incompatibles.');
    $id=(int)$s['id'];
    $table=MAIN_DB_PREFIX.'bank';
    $number=raName($s);
    $account=new Account($db);
    if($account->fetch($id)<=0) throw new RuntimeException('Compte introuvable.');
    [$matches,$uses]=raMatches($s['rows'],$bank,$s['bankIds']??[]);
    $ids=$created=$reconciled=[];
    foreach($s['rows'] as $i=>[$date,,$amount]){
        $decision=$s['decisions'][$i];
        $candidate=$matches[$i][0]??null;
        $cat=$s['categories'][$i];
        $draft=$s['draft'][$i];
        $error=new RuntimeException('Échec à la ligne '.($i+1).'. Vérifiez les données et les doublons.');
        if($candidate){
            $lineId=(int)$candidate->rowid;
            if(count($matches[$i])!==1||$uses[$lineId]!==1) throw $error;
            if($candidate->rappro){
                if($decision!==''||(string)$candidate->num_releve!==$number) throw $error;
                continue;
            }
            if($decision!=='match'||$lineId!==(int)($targets[$i]??0)) throw $error;
        }else{
            if(!in_array($decision,['create','both'],true)||!isset($modes[$draft['mode']])||trim($draft['label'])==='') throw $error;
            $check=$draft['check'];
            if($check!==''&&raQuery("SELECT rowid FROM $table WHERE fk_account=$id AND num_chq='".$db->escape($check)."' FOR UPDATE")) throw $error;
            $lineId=(int)$account->addline(strtotime($date.' noon'),$draft['mode'],trim($draft['label']),$amount/100,
                $check,$cat,$user,'','','',null,'',null,'Rapproassist '.$s['month'].' · ligne '.($i+1));
            if($lineId<=0) throw $error;
            $created[$i]=$lineId;
        }
        if($decision!=='create'){
            $line=new AccountLine($db);
            if($line->fetch($lineId)<=0||$line->rappro||(int)$line->fk_account!==$id) throw $error;
            $line->num_releve=$number;
            $assign=$candidate&&!raQuery("SELECT lineid FROM ".MAIN_DB_PREFIX."category_bankline WHERE lineid=$lineId AND fk_categ=$cat FOR UPDATE");
            if($line->update_conciliation($user,$assign?$cat:0,1)<=0) throw $error;
            $reconciled[$i]=$lineId;
        }
        $ids[$i]=$lineId;
        $s['bankIds'][$i]=$lineId;
    }
    if(!$ids||count($created)!==$preview['create']||count($reconciled)!==$preview['match']||count(array_unique($ids))!==count($ids)) throw new RuntimeException('Lot différent de la simulation.');
    $rows=raQuery("SELECT rowid,dateo,datev,amount,label,fk_type,num_chq,rappro,num_releve FROM $table WHERE fk_account=$id AND rowid IN (".implode(',',$ids).") FOR UPDATE");
    $saved=[];
    foreach($rows as $b) $saved[(int)$b->rowid]=$b;
    foreach($ids as $i=>$lineId){
        $b=$saved[$lineId]??null;
        $draft=$s['draft'][$i];
        if(!$b||(int)round($b->amount*100)!==$s['rows'][$i][2]||(bool)$b->rappro!==isset($reconciled[$i])||
            ($b->rappro&&(string)$b->num_releve!==$number)||
            (isset($created[$i])&&(substr($b->dateo,0,10)!==$s['rows'][$i][0]||substr($b->datev,0,10)!==$s['rows'][$i][0]||
            $b->label!==trim($draft['label'])||$b->fk_type!==$draft['mode']||(string)$b->num_chq!==$draft['check']))){
            throw new RuntimeException('Contrôle après écriture en échec, ligne '.($i+1).'.');
        }
    }
    raCheckCategories($ids,$s['categories']);
    $complete=$preview['done']+count($reconciled)===count($s['rows']);
    if($complete&&!raFinished($s)) throw new RuntimeException('Le relevé obtenu ne correspond pas au relevé simulé.');
    return ['ids'=>array_values($ids),'created'=>count($created),'matched'=>count($reconciled),'complete'=>$complete];
}

function raAfterCommit($dir,$s,$receipt){
    $receipt['warnings']=[];
    // The database transaction has already committed. A storage failure is non-fatal.
    try{raRemember($dir,$s,$receipt['ids']);}
    catch(Throwable $e){$receipt['warnings'][]='Habitudes non enregistrées. La validation bancaire reste acquise.';}
    $receipt['files']=0;
    $s['nonce']=bin2hex(random_bytes(16));
    $s['batchKey']=bin2hex(random_bytes(16));
    $saved=false;
    try{raStore($dir,$s); $saved=true;}
    catch(Throwable $e){$receipt['warnings'][]='Actualisation du brouillon impossible. Vérifiez le relevé dans Dolibarr.';}
    if($receipt['complete']&&(!empty($s['statementHash'])||array_filter($s['choices'],fn($v)=>str_starts_with($v,'doc')))){
        try{$receipt['files']=raPublish($dir,$s); $receipt['original']=!empty($s['statementHash']);
            if($saved&&!raClearPublished($dir,$s)) $receipt['warnings'][]='Documents joints. Nettoyage temporaire incomplet.';
        }
        catch(Throwable $e){$receipt['warnings'][]='Copie incomplète. Dans le relevé terminé, utilisez « Joindre les documents au relevé Dolibarr » pour reprendre la copie seule.';}
    }
    return $receipt;
}
