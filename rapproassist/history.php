<?php
// Ephemeral index of reconciled entries. No bank data is stored in the browser.
function raHistoryKey($label,$amount){
    $party=preg_split('/\s+[-–—]\s+/u',raCaption($label)[0],2)[0];
    $party=strtr(strtolower($party),['É'=>'é','È'=>'è','À'=>'à','Ê'=>'ê','Ç'=>'ç']);
    $party=trim(preg_replace('/[^\pL\pN]+/u',' ',$party));
    if(!preg_match('/\pL{3}/u',$party)||preg_match('/^(?:site marchand|virement|carte|paiement|retrait|ch[eè]que|chq|pr[eé]l[eè]vement|remb)\b/u',$party)) return '';
    return ($amount<0?'-':'+').$party;
}
function raHistoryIndex($lines){
    $history=[];
    foreach($lines as $line){
        $key=raHistoryKey((string)$line->label,$line->amount);
        if($key==='') continue;
        $history[$key]['label'][trim($line->label)]=true;
        $history[$key]['mode'][(string)$line->fk_type]=true;
        $history[$key]['category'][(int)$line->fk_categ]=true;
    }
    return $history;
}
function raHistoryButton($history,$op,$original,$suggested,$category,$modes,$categories){
    $group=$history[raHistoryKey($original,$op['amount'])]??[];
    if(!$group) return;
    $fields=$titles=[];
    foreach($group as $field=>$values){
        if(count($values)!==1) continue;
        $value=array_key_first($values);
        if($field==='label'){
            if($op['label']!==$suggested||$suggested!==raCaption($original)[0]||$value===$suggested||
                !is_string($value)||strlen($value)>200||preg_match('/\b(?:remb\w*|achat)\b|\d{2}[.\/-]\d{2}|[<>]/iu',$value)||
                preg_match('/\bremb/iu',$suggested)) continue;
            $titles[]=$value;
        }elseif($field==='mode'){
            if($op['mode']!==''||!isset($modes[$value])||$value==='CHQ') continue;
            $titles[]=$modes[$value];
        }else{
            if($category||!$value||!isset($categories[$value])) continue;
            $titles[]=$categories[$value];
        }
        $fields[$field]=$value;
    }
    if($fields) echo '<button type="button" data-titles="'.raH(json_encode(array_combine(array_keys($fields),$titles))).'" data-history="'.raH(json_encode($fields)).'">Historique · '.raH(implode(' · ',$titles)).' — Appliquer</button>';
}
