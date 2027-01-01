<?php
// Read-only snapshot. No transaction, draft write, upload, or Dolibarr mutation.
function raSimulate($s,$plan,$bank,$categories,$modes,$dir,$account,$targets,$locked=false){
    global $db,$conf,$user;
    $lock=$locked?' FOR UPDATE':'';
    $num=raName($s);
    $id=(int)$s['id'];
    $pdf=!empty($s['summary']);
    $issues=$notes=$lines=$docs=$checks=$linked=[];
    $new=$match=$done=$debit=$credit=$missing=$exempt=$pending=0;
    [$matches,$uses]=raMatches($s['rows'],$bank,$s['bankIds']??[]);
    $month=$s['month'];
    $current=array_filter($bank,fn($b)=>substr($b->dateo,0,7)===$month);
    $validNum=preg_match('~^[A-Za-z0-9_./-]{1,30}$~D',$num);
    if(!$validNum) $issues[]='Vérifiez le nom du relevé.';
    if(!$user->hasRight('banque','modifier')) $issues[]='Droit de modification bancaire absent.';
    if(($conf->currency??'EUR')!=='EUR') $issues[]='La devise de base doit être l’euro.';
    if(!$pdf) $notes[]='Export de secours. Soldes non contrôlés.';
    if($pdf){
        [$initial,$d,$c,$final]=$s['summary'];
        [, $calcD,$calcC]=raPrepareRows($s,$modes);
        if($d!==$calcD||$c!==$calcC||$initial+$c-$d!==$final) $issues[]='Soldes ou totaux incohérents.';
    }
    foreach($plan as $i=>$op){
        $errors=[];
        $draft=$s['draft'][$i];
        $action=$s['decisions'][$i];
        $candidate=$matches[$i][0]??null;
        $unique=$candidate&&count($matches[$i])===1&&$uses[$candidate->rowid]===1;
        $cat=$s['categories'][$i];
        if(!$cat) $errors[]='Choisir une catégorie';
        $label=trim($draft['label']);
        $mode=$modes[$draft['mode']]??'';
        $check=$draft['check'];
        $description='À décider';
        if(isset($s['bankIds'][$i])&&!$candidate) $errors[]='Écriture validée introuvable ou modifiée · vérifiez le compte';
        if($candidate&&!$unique){
            $errors[]='Correspondance ambiguë · contrôle manuel';
        }elseif($candidate&&$candidate->rappro){
            $description='Déjà rapprochée';
            if((string)$candidate->num_releve!==$num) $errors[]='Autre relevé · '.$candidate->num_releve;
            else { $done++; $linked[$candidate->rowid]=true; }
            if($action!=='') $errors[]='Écriture modifiée · rouvrir le mois';
        }elseif($action==='match'){
            $description='Rapprocher';
            if(!$unique||(int)($targets[$i]??0)!==(int)$candidate->rowid) $errors[]='Correspondance modifiée · rouvrir le mois';
            else $match++;
        }elseif($action==='create'||$action==='both'){
            $description=$action==='both'?'Créer et rapprocher':'Créer uniquement';
            if($candidate) $errors[]='Écriture déjà présente · vérifier le doublon';
            if($label==='') $errors[]='Compléter le libellé';
            if(!$mode) $errors[]='Choisir le mode de paiement';
            if($draft['mode']==='CHQ'){
                if(!$pdf) $errors[]='Chèque non pris en charge en création sur export';
                if($check==='') $errors[]='Préciser le numéro de chèque';
                elseif(isset($checks[$check])) $errors[]='Chèque répété · ligne '.$checks[$check];
                else{
                    $checks[$check]=$i+1;
                    if(raQuery("SELECT rowid FROM ".MAIN_DB_PREFIX."bank WHERE fk_account=$id AND num_chq='".$db->escape($check)."'".$lock)) $errors[]='Chèque déjà enregistré';
                }
            }elseif($check!=='') $errors[]='Vérifier le numéro de chèque';
            if(!$pdf&&$op['repeat']) $errors[]='Montant répété sur export · contrôle manuel';
            if(!$candidate){
                $new++;
                if($action==='both') $match++;
                if($op['amount']<0) $debit-=$op['amount']; else $credit+=$op['amount'];
            }
        }else $errors[]='Choisir une décision';
        if($unique){
            $label='#'.$candidate->rowid.' · '.$candidate->label;
            $mode='Mode existant conservé';
            $check='';
        }
        $choice=$s['choices'][$i];
        if($choice==='missing'){ $piece='Pièce manquante'; $missing++; }
        elseif($choice==='exempt'){ $piece='Non requise'; $exempt++; }
        elseif($choice===''){ $piece='À examiner'; $pending++; }
        else{
            $names=[];
            foreach(array_merge([$choice],$s['additional'][$i]??[]) as $choice){
                $j=(int)substr($choice,3);
                $piece=$s['docs'][$j][0];
                $names[]=$piece;
                $hash=$s['files'][$j]['hash']??'';
                if(!isset($docs[$choice])){
                    $path=$dir.'/'.$hash.'.bin';
                    $ok=preg_match('/^[a-f0-9]{64}$/D',$hash)&&is_file($path)&&is_readable($path)&&@hash_file('sha256',$path)===$hash;
                    $docs[$choice]=['name'=>$piece,'ok'=>$ok,'rows'=>[]];
                }
                $docs[$choice]['rows'][]=$i+1;
            }
            $piece=implode(' · ',$names);
        }
        $lines[]=['date'=>date('d/m/Y',strtotime($op['date'])),'amount'=>raMoney($op['amount']),'label'=>$label,
            'mode'=>$mode.($check!==''?' · n° '.$check:''),'category'=>$cat?$categories[$cat]:'','action'=>$description,
            'piece'=>$piece,'errors'=>$errors];
    }
    if($match&&!$user->hasRight('banque','consolidate')) $issues[]='Droit de rapprochement absent.';
    if($match&&$validNum){
        $existing=raQuery("SELECT rowid FROM ".MAIN_DB_PREFIX."bank WHERE fk_account=$id AND num_releve='".$db->escape($num)."'".$lock);
        foreach($existing as $b) if(!isset($linked[$b->rowid])){ $issues[]='Nom du relevé déjà utilisé par une autre écriture.'; break; }
        $regex=function_exists('getDolGlobalString')?getDolGlobalString('BANK_STATEMENT_REGEX_RULE'):'';
        if($regex&&@preg_match('/'.$regex.'/',$num)!==1) $issues[]='Nom du relevé refusé par la règle Dolibarr.';
    }
    if(!empty($s['warning'])&&!str_starts_with($s['warning'],'Total des ')) $notes[]=$s['warning'];
    $extra=array_filter($current,fn($b)=>!isset($uses[$b->rowid]));
    if($extra) $notes[]=count($extra).' écriture(s) Dolibarr du mois sans correspondance, conservées.';
    if($done) $notes[]='Les écritures déjà rapprochées conservent leurs catégories.';
    $invalid=count(array_filter($lines,fn($line)=>!empty($line['errors'])));
    $complete=!$invalid&&!$issues&&$match+$done===count($plan);
    $attachments=[];
    if(!$complete) $attachments[]='La copie attendra le rapprochement intégral du relevé.';
    $out=null;
    $hasDocuments=$docs||!empty($s['statementHash']);
    if($hasDocuments){
        if(!empty($conf->bank->dir_output)&&$user->hasRight('banque','modifier')&&preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_.-]{0,29}$~D',$num)){
            require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
            $out=$conf->bank->dir_output.'/'.$id.'/statement/'.dol_sanitizeFileName($num);
            foreach($docs as $choice=>$doc){
                $j=(int)substr($choice,3);

                $dest=raDocumentPath($out,$s,$j);
                if(is_link($dest)) $docs[$choice]['ok']=false;
                elseif(is_file($dest)){
                    if(@hash_file('sha256',$dest)===$s['files'][$j]['hash']) $docs[$choice]['ok']=$docs[$choice]['present']=true;
                    else $docs[$choice]['ok']=false;
                }
            }
        }
        if(!preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_.-]{0,29}$~D',$num)) $attachments[]='Nom du relevé incompatible avec la copie.';
        if(empty($conf->bank->dir_output)||!$user->hasRight('banque','modifier')) $attachments[]='Accès aux documents bancaires indisponible.';
        if(array_filter($docs,fn($doc)=>!$doc['ok'])) $attachments[]='Pièce indisponible, altérée ou en conflit avec un fichier joint. Vérifiez les fichiers signalés.';
    }
    $original=raOriginalStatus($dir,$s,$out);
    if(($original['state']??'')==='conflict') $attachments[]='Un fichier différent porte le nom du PDF original. Aucun remplacement effectué.';
    if(($original['state']??'')==='unavailable') $attachments[]='Le PDF original enregistré est illisible ou altéré.';
    if($complete&&$hasDocuments&&$attachments) $issues[]='Corrigez les problèmes de pièces jointes avant la validation.';
    return ['account'=>$account,'month'=>$month,'number'=>$num,'issues'=>$issues,'notes'=>$notes,'lines'=>$lines,
        'invalid'=>$invalid,'create'=>$new,'match'=>$match,'done'=>$done,'debit'=>raMoney($debit),'credit'=>raMoney($credit),
        'delta'=>raMoney($credit-$debit),'balances'=>$pdf?array_map('raMoney',$s['summary']):null,
        'original'=>$original,'docs'=>array_values($docs),'attachments'=>$attachments,'missing'=>$missing,'exempt'=>$exempt,'pending'=>$pending];
}
