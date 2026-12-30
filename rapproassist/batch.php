<?php
require_once __DIR__.'/labels.php';
// Pure preparation: one entry per statement position, including identical payments.
function raMode($label){
    if(preg_match('/\b(?:CH[EÈ]QUE|CHQ)\b/iu',$label)) return 'CHQ';
    if(preg_match('/\b(?:CB|CARTE)\b/iu',$label)) return 'CB';
    if(preg_match('/\b(?:PRLV|PRELEVEMENT|PRÉLÈVEMENT|SEPA DD)\b/iu',$label)) return 'PRE';
    if(preg_match('/\b(?:VIR|VIREMENT)\b/iu',$label)) return 'VIR';
    return '';
}
function raCheque($label){
    return preg_match('/\b(?:CH[EÈ]QUE|CHQ)\s*(?:N[°ºO]?\s*)?([0-9]{1,20})\b/iu',$label,$m)?$m[1]:'';
}
function raPrepareRows($s,$modes){
    $counts=array_count_values(array_column($s['rows'],2));
    $plan=[]; $debit=$credit=0;
    foreach($s['rows'] as $i=>[$date,$label,$amount]){
        $mode=raMode($label);
        if(!array_key_exists($mode,$modes)) $mode='';
        $plan[]=['date'=>$date,'label'=>$label,'amount'=>$amount,'mode'=>$mode,'check'=>raCheque($label),'repeat'=>$counts[$amount]>1];
        if($amount<0) $debit-=$amount; else $credit+=$amount;
    }
    return [$plan,$debit,$credit];
}
function raRequireCategories($s){
    foreach($s['rows'] as $i=>$_){
        $id=$s['categories'][$i]??0;
        if(!is_int($id)||$id<1) throw new RuntimeException('Catégorie obligatoire à la ligne '.($i+1).'. Complétez tout le mois avant de valider en banque.');
    }
}
// Dolibarr may return success from update_conciliation even when the link failed.
function raCheckCategories($ids,$categories){
    $links=raQuery('SELECT lineid,fk_categ FROM '.MAIN_DB_PREFIX.'category_bankline WHERE lineid IN ('.implode(',',array_map('intval',$ids)).')');
    $assigned=[];
    foreach($links as $link) $assigned[$link->lineid][$link->fk_categ]=true;
    foreach($ids as $i=>$id){
        if(!isset($assigned[$id][$categories[$i]])) throw new RuntimeException('Catégorie non enregistrée à la ligne '.($i+1).'. Opération annulée.');
    }
}
function raDraft($s,$plan,$post,$modes){
    if(empty($s['batchKey'])||!hash_equals($s['batchKey'],$post['batchKey']??'')) throw new RuntimeException('Brouillon expiré. Rechargez la page.');
    $draft=[];
    foreach($plan as $i=>$op){
        $label=$post['caption'][$i]??null;
        $mode=$post['pay'][$i]??null;
        $check=$post['cheque'][$i]??null;
        if(!is_string($label)||!preg_match('/^[^<>\x00-\x1F]{0,200}$/uD',$label)||
           !is_string($check)||!preg_match('/^\d{0,20}$/D',$check)||
           !is_string($mode)||($mode!==''&&!isset($modes[$mode]))) throw new RuntimeException('Brouillon incomplet ou valeur incorrecte, ligne '.($i+1));
        $draft[]=compact('label','mode','check');
    }
    return $draft;
}
