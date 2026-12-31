<?php
require_once __DIR__.'/batch.php';
// Ephemeral index of reconciled entries. No bank data is stored in the browser.
function raHistoryKey($label,$amount){
    $party=preg_split('/\s+[-–—]\s+/u',raCaption($label)[0],2)[0];
    $party=strtr(strtolower($party),['É'=>'é','È'=>'è','À'=>'à','Ê'=>'ê','Ç'=>'ç']);
    $party=trim(preg_replace('/[^\pL\pN]+/u',' ',$party));
    if(!preg_match('/\pL{3}/u',$party)||preg_match('/^(?:site marchand|virement|carte|paiement|retrait|ch[eè]que|chq|pr[eé]l[eè]vement|remb)\b/u',$party)) return '';
    return ($amount<0?'-':'+').$party;
}
// Keep a fingerprint and matching metadata. Read labels and categories from Dolibarr.
function raHabitKey($label,$amount){
    if(raHistoryKey($label,$amount)===''||raMode($label)==='CHQ') return '';
    $name=raCaption($label)[0];
    $name=strtr(strtolower($name),['É'=>'é','È'=>'è','À'=>'à','Ê'=>'ê','Ç'=>'ç']);
    $name=trim(preg_replace('/[^\pL\pN]+/u',' ',$name));
    return hash('sha256',($amount<0?'-':'+').raMode($label).'|'.$name);
}
function raHabits($dir,$id){
    $path=$dir.'/habits-'.(int)$id.'.dat';
    if(!is_file($path)) return [];
    $items=json_decode((string)@file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
    if(!is_array($items)) throw new RuntimeException();
    foreach($items as $item){
        if(!is_array($item)||!array_is_list($item)||count($item)!==4||
            !is_string($item[0])||!preg_match('/^[a-f0-9]{64}$/D',$item[0])||
            !is_string($item[1])||!preg_match('/^20[0-9]{2}-(0[1-9]|1[012])$/D',$item[1])||
            !is_int($item[2])||!is_bool($item[3])) throw new RuntimeException();
    }
    return $items;
}
function raRemember($dir,$s,$ids){
    $id=(int)$s['id'];
    $items=raHabits($dir,$id);
    foreach($s['bankIds']??[] as $i=>$line){
        if(!in_array($line,$ids,true)||!in_array($s['decisions'][$i],['both','match'],true)) continue;
        [, $label,$amount]=$s['rows'][$i];
        $key=raHabitKey($label,$amount);
        if($key==='') continue;
        $items[$line]=[$key,$s['month'],$amount,$s['choices'][$i]==='exempt'];
    }
    if(!$items)return;
    $latest=max(array_column($items,1));
    $cutoff=(new DateTimeImmutable($latest.'-01'))->modify('-11 months')->format('Y-m');
    $items=array_filter($items,fn($row)=>$row[1]>=$cutoff);
    $tmp=$dir.'/habits-'.bin2hex(random_bytes(12)).'.tmp';
    $json=json_encode($items,JSON_THROW_ON_ERROR);
    if(@file_put_contents($tmp,$json)!==strlen($json)||!@rename($tmp,$dir.'/habits-'.$id.'.dat')){
        @unlink($tmp);
        throw new RuntimeException();
    }
}
function raHistoryIndex($lines,$memory=[],$month=''){
    $history=[];
    foreach($lines as $line){
        $key=raHistoryKey((string)$line->label,$line->amount);
        $date=substr($line->dateo??'',0,7);
        $keys=[];
        if($key!=='')$keys[$key]=$date;
        $record=$memory[$line->rowid??0]??null;
        $amount=(int)round($line->amount*100);
        if($record&&$record[1]<$month&&$record[2]===$amount){
            $alias='@'.$record[0];
            $keys[$alias]=$record[1];
            $history[$alias]['exempt'][(int)$record[3]]=true;
        }
        foreach($keys as $k=>$period){
            $history[$k]['months'][$period]=true;
            $history[$k]['amounts'][$amount]=true;
            $history[$k]['label'][trim($line->label)]=true;
            $history[$k]['mode'][(string)$line->fk_type]=true;
            $history[$k]['category'][(int)$line->fk_categ]=true;
        }
    }
    return $history;
}
function raHabitGroup($history,$label,$amount){
    $key=raHabitKey($label,$amount);
    if($key==='')return [];
    $alias=$history['@'.$key]??[];
    $ordinary=$history[raHistoryKey($label,$amount)]??[];
    if(!$alias)return $ordinary;
    // Keep conflicting historical classifications visible to the consensus check.
    foreach(['category','mode'] as $field)$alias[$field]+=$ordinary[$field]??[];
    return $alias;
}
function raRecurring($group,$amount){
    return count($group['months']??[])>=2 && count($group['amounts']??[])===1 && isset($group['amounts'][$amount]);
}
function raHistoryButton($history,$op,$original,$suggested,$category,$modes,$categories){
    $group=raHabitGroup($history,$original,$op['amount']);
    if(!$group) return;
    $fields=$titles=[];
    foreach(['label','mode','category'] as $field){
        $values=$group[$field]??[];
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
