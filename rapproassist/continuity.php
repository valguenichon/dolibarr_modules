<?php
function raBalancePath($dir,$id,$month){
    if((int)$id<1||!preg_match('/^20\d\d-(0[1-9]|1[012])$/D',$month))throw new RuntimeException('Période incorrecte.');
    return $dir.'/balance-'.(int)$id.'-'.$month.'.dat';
}
function raKeepBalance($dir,$s){
    $path=raBalancePath($dir,$s['id'],$s['month']);
    $json=json_encode(['number'=>raName($s),'closing'=>$s['summary'][3]??null],JSON_THROW_ON_ERROR);
    $tmp=$dir.'/balance-'.bin2hex(random_bytes(12)).'.tmp';
    if(@file_put_contents($tmp,$json)!==strlen($json)||!@rename($tmp,$path)){
        @unlink($tmp);
        throw new RuntimeException('Impossible de conserver le solde de clôture. Le dossier reste ouvert.');
    }
}
function raPreviousBalance($dir,$id,$month){
    $path=raBalancePath($dir,$id,$month);
    $key=(int)$id.'-'.$month;
    if(is_file($dir.'/'.$key.'.json')){
        $s=raLoad($dir,$key);
        return ['number'=>raName($s),'closing'=>$s['summary'][3]??null,'pending'=>!raFinished($s)];
    }
    if(!is_file($path))return null;
    $data=json_decode((string)@file_get_contents($path),true,4);
    if(!is_array($data)||!is_string($data['number']??null)||!array_key_exists('closing',$data)||
        ($data['closing']!==null&&!is_int($data['closing'])))throw new RuntimeException('Solde précédent illisible.');
    return ['number'=>$data['number'],'closing'=>$data['closing'],'pending'=>false];
}
function raNativePeriod($number,$last){
    if(preg_match('/^(20\d\d)[-\/]?(0[1-9]|1[012])(?:[-\/]?(0[1-9]|[12]\d|3[01]))?$/D',$number,$m)
        &&checkdate((int)$m[2],(int)($m[3]??1),(int)$m[1]))return $m[1].'-'.$m[2];
    if(preg_match('/^(0[1-9]|1[012])[-\/](20\d\d)$/D',$number,$m))return $m[2].'-'.$m[1];
    return substr((string)$last,0,7);
}
// Opening follows Dolibarr 22 compta/bank/releve.php, including the native ordering of references.
function raBalanceData($id,$num,$month){
    global $db;
    $table=MAIN_DB_PREFIX.'bank';
    $ref=$db->escape($num);
    $id=(int)$id;
    $month=$db->escape($month);
    $row=raQuery("SELECT SUM(CASE WHEN num_releve<>'' AND num_releve<'$ref' THEN amount ELSE 0 END) AS opening,
        SUM(CASE WHEN num_releve<>'' AND num_releve<'$ref' THEN 1 ELSE 0 END) AS prior_count,
        SUM(CASE WHEN num_releve='$ref' THEN amount ELSE 0 END) AS movement,
        SUM(CASE WHEN num_releve='$ref' THEN 1 ELSE 0 END) AS existing_count,
        SUM(CASE WHEN dateo<'$month-01' AND (rappro=0 OR rappro IS NULL) THEN amount ELSE 0 END) AS outstanding,
        SUM(CASE WHEN dateo<'$month-01' AND (rappro=0 OR rappro IS NULL) THEN 1 ELSE 0 END) AS outstanding_count
        FROM $table WHERE fk_account=$id")[0]??null;
    if(!$row)throw new RuntimeException('Historique indisponible.');
    $periods=[];
    foreach(raQuery("SELECT num_releve, MAX(dateo) AS last_day FROM $table WHERE fk_account=$id AND rappro=1
        AND num_releve IS NOT NULL AND num_releve<>'' AND num_releve<>'0' GROUP BY num_releve ORDER BY num_releve") as $item){
        $period=raNativePeriod((string)$item->num_releve,$item->last_day);
        if($period&&$period<=$month)$periods[$period][]=(string)$item->num_releve;
    }
    return ['opening'=>(int)round(100*($row->opening??0)),'prior'=>(int)$row->prior_count,
        'movement'=>(int)round(100*($row->movement??0)),'existing'=>(int)$row->existing_count,
        'openCount'=>(int)$row->outstanding_count,'openAmount'=>(int)round(100*($row->outstanding??0)),'periods'=>$periods];
}
function raBalanceReport($s,$bank,$native,$prev,$finished){
    $month=$s['month'];
    $start=new DateTimeImmutable($month.'-01');
    $last=$start->modify('-1 month')->format('Y-m');
    $pdf=$s['summary']??null;
    $periods=$native['periods'];
    $details=$warnings=$gaps=[];
    if($prev){
        if($prev['pending'])$warnings[]='Le relevé de '.$last.' reste en attente. Son solde est provisoire.';
        elseif(!in_array($prev['number'],$periods[$last]??[],true))$warnings[]='Vérifier le numéro ou les dates du relevé précédent dans Dolibarr.';
        $periods[$last][]=$prev['number'];
    }
    $prior=array_filter(array_keys($periods),fn($m)=>$m<$month);
    if(!$prior)$warnings[]='Aucun mois antérieur identifié pour ce compte.';
    else{
        $missing=[];
        $earliest=min($prior);
        for($i=1;$i<=12;$i++){
            $period=$start->modify("-$i months")->format('Y-m');
            if($period<$earliest)break;
            if(empty($periods[$period]))$missing[]=$period;
        }
        if($missing)$warnings[]='Mois sans relevé identifié · '.implode(', ',array_reverse($missing)).'. Vérifier les périodes sans mouvement et la numérotation.';
    }
    if($finished)$details[]='Relevé déjà rapproché dans Dolibarr.';
    elseif($native['existing']||!empty($periods[$month]))$warnings[]='Écritures déjà présentes pour ce numéro ou ce mois. Vérifier les rapprochements partiels et doublons.';
    if(!$pdf)$warnings[]='Export sans soldes contrôlés. Comparaison des soldes indisponible.';
    else{
        [$initial,$debit,$credit,$final]=$pdf;
        $details[]='Relevé importé · '.raMoney($initial).' → '.raMoney($final);
        if(isset($prev['closing'])){
            $details[]='Clôture du PDF de '.$last.' · '.raMoney($prev['closing']);
            if($initial!==$prev['closing'])$gaps['PDF actuel moins clôture précédente']=$initial-$prev['closing'];
        }else $warnings[]='Solde du PDF précédent indisponible. Continuité entre les deux PDF non vérifiée.';
        if($native['prior']&&raName($s)!==''){
            $opening=$native['opening'];
            $details[]='Ouverture Dolibarr · '.raMoney($opening).' (cumul des numéros antérieurs à '.raName($s).')';
            if($initial!==$opening)$gaps['Ouverture du PDF moins Dolibarr']=$initial-$opening;
            $end=$opening+($finished?$native['movement']:$credit-$debit);
            $details[]=($finished?'Solde final Dolibarr':'Solde projeté après rapprochement intégral').' · '.raMoney($end);
            if($finished&&$final!==$end)$gaps['Clôture du PDF moins Dolibarr']=$final-$end;
        }else $warnings[]='Solde d’ouverture Dolibarr non vérifiable sans relevé de numéro antérieur.';
    }
    if($native['openCount'])$warnings[]=$native['openCount'].' écriture(s) antérieure(s) non rapprochée(s) · '.raMoney($native['openAmount']);
    [$matches,$uses]=raMatches($s['rows'],$bank,$s['bankIds']??[]);
    $seen=$hints=[];
    $absent=$ambiguous=$shift=$matched=$waiting=0;
    foreach($matches as $i=>$list){
        if(!$list){$absent++;continue;}
        foreach($list as $b)$seen[$b->rowid]=true;
        if(count($list)>1||$uses[$list[0]->rowid]>1){$ambiguous++;continue;}
        $b=$list[0];
        if($b->rappro)$matched++;else $waiting++;
        $date=substr($b->dateo,0,10);
        $value=substr($b->datev??'',0,10);
        if($date!==$s['rows'][$i][0]||($value&&$value!==$date)){
            $shift++;
            if(count($hints)<6)$hints[]='Ligne '.($i+1).' · relevé '.$s['rows'][$i][0].', opération '.$date.($value?', valeur '.$value:'');
        }
    }
    $details[]="Correspondances · $matched rapprochée(s), $waiting à rapprocher, $absent sans écriture correspondante.";
    if($ambiguous)$warnings[]="$ambiguous ligne(s) ambiguë(s). Vérifier les doublons potentiels.";
    $extra=0;$possible=[];
    foreach($bank as $b){
        $date=substr($b->dateo,0,10);
        $amount=(int)round($b->amount*100);
        $orphan=substr($date,0,7)===$month&&!isset($seen[$b->rowid]);
        if($orphan)$extra++;
        if(count($possible)<6&&($orphan||(!$b->rappro&&$date<$month.'-01'))&&
            (in_array($amount,$gaps,true)||in_array(-$amount,$gaps,true))){
            $possible[]='Piste à vérifier · #'.(int)$b->rowid.' du '.$date.' · '.raMoney($amount).' · '.$b->label.' (même montant absolu que l’écart)';
        }
    }
    if($extra)$warnings[]="$extra écriture(s) du mois sans ligne correspondante sur le relevé.";
    if($shift)$details[]="$shift différence(s) de dates. Les dates de valeur peuvent différer des dates d’opération.";
    $alerts=[];
    foreach($gaps as $name=>$value)$alerts[]=$name.' · '.raMoney($value);
    return ['state'=>$gaps?'gap':($warnings?'check':'ok'),'ack'=>(bool)$gaps,
        'title'=>$gaps?'Écart de solde':($warnings?'À vérifier':'Soldes concordants'),
        'lines'=>array_merge($alerts,$possible,$warnings,$details,$hints)];
}
function raContinuity($dir,$s,$bank,$finished=false){
    $last=(new DateTimeImmutable($s['month'].'-01'))->modify('-1 month')->format('Y-m');
    $prev=null;$native=['prior'=>0,'existing'=>0,'openCount'=>0,'periods'=>[]];
    $errors=[];
    try{$prev=raPreviousBalance($dir,$s['id'],$last);}
    catch(Throwable $e){$errors[]='Lecture du mois précédent impossible.';}
    try{$native=raBalanceData($s['id'],raName($s),$s['month']);}
    catch(Throwable $e){$errors[]='Historique Dolibarr indisponible.';}
    $report=raBalanceReport($s,$bank,$native,$prev,$finished);
    if($errors){
        $report['lines']=array_merge($errors,$report['lines']);
        if(!$report['ack']){
            $report['state']='check';
            $report['title']='À vérifier';
        }
    }
    return $report;
}
function raBalanceBadge($report,$finished=false){
    if(!$report)return;
    $label=raH($report['title'].' — Voir le détail des contrôles');
    echo '<button type="button" class="ra-balance-trigger" data-state="'.raH($report['state']).'" aria-haspopup="dialog" aria-controls="raBalanceDialog" aria-label="'.$label.'" title="'.$label.'">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M10.3 3a2 2 0 0 1 3.4 0l9 16a2 2 0 0 1-1.7 3H3a2 2 0 0 1-1.7-3Z"/>
            <path stroke="white" stroke-width="2.3" stroke-linecap="round" d="M12 9v5m0 4v.1"/>
        </svg>
        <svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <circle cx="12" cy="12" r="11"/><path fill="none" stroke="white" stroke-width="2.5" d="m6 12 4 4 8-8"/>
        </svg>
    </button>';
    echo '<dialog class="ra-balance" id="raBalanceDialog" aria-labelledby="raBalanceTitle" data-state="'.raH($report['state']).'">
        <h3 id="raBalanceTitle">'.raH($report['title']).'</h3>';
    if(!$finished && $report['state']!=='ok'){
        echo '<p>Cette alerte n’empêche pas le rapprochement du mois affiché.';
        if(!empty($report['ack']))echo ' Confirmez l’écart dans la simulation avant de valider.';
        echo '</p>';
    }
    echo '<ul>';
    foreach($report['lines'] as $line)echo '<li>'.raH($line).'</li>';
    echo '</ul><button type="button" class="button" autofocus>Fermer</button></dialog>';
}
function raCheckBalanceConsent($preview,$post){
    if(!empty($preview['continuity']['ack'])&&($post['acceptGap']??null)!=='yes')
        throw new RuntimeException('Confirmez explicitement les écarts de solde dans la simulation.');
}
