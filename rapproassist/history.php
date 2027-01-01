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
            !is_int($item[2])||($item[3]!==null&&!is_bool($item[3]))) throw new RuntimeException();
    }
    return $items;
}
function raRemember($dir,$s,$ids){
    $id=(int)$s['id'];
    $items=raHabits($dir,$id);
    foreach($s['bankIds']??[] as $i=>$line){
        if(!in_array($line,$ids,true)||!in_array($s['decisions'][$i],['both','match'],true)) continue;
        [, $label,$amount]=$s['rows'][$i];
        $key=raProfileKey($label,$amount);
        if($key==='') continue;
        $items[$line]=[$key,$s['month'],$amount,$s['choices'][$i]==='exempt'];
    }
    if(!$items)return;
    $latest=max(array_column($items,1));
    $cutoff=(new DateTimeImmutable($latest.'-01'))->modify('-11 months')->format('Y-m');
    $items=array_filter($items,fn($row)=>$row[1]>=$cutoff);
    raSaveHabits($dir,$id,$items);
}
function raSaveHabits($dir,$id,$items){
    $tmp=$dir.'/habits-'.bin2hex(random_bytes(12)).'.tmp';
    $json=json_encode($items,JSON_THROW_ON_ERROR);
    if(@file_put_contents($tmp,$json)!==strlen($json)||!@rename($tmp,$dir.'/habits-'.$id.'.dat')){
        @unlink($tmp);
        throw new RuntimeException();
    }
}

// Strip only marked, changing references. Do not merge unrelated numbered merchants.
function raParty($label){
    $party=raCaption($label)[0];
    $party=preg_replace('/\s+(?:r[eé]f(?:[eé]rence)?\.?|mandat|facture|n[°º])\s*[:#-]?\s*(?=[a-z0-9_-]*\d)[a-z0-9_-]{4,}$/iu','',$party);
    return trim($party);
}
function raProfileKey($label,$amount,$fallback=''){
    if(raHabitKey($label,$amount)===''||preg_match('/\bremb/iu',$label))return '';
    $party=raParty($label);
    if(raHistoryKey($party,$amount)==='')return '';
    $name=strtr(strtolower($party),['É'=>'é','È'=>'è','À'=>'à','Ê'=>'ê','Ç'=>'ç']);
    $name=trim(preg_replace('/[^\pL\pN]+/u',' ',$name));
    return hash('sha256',($amount<0?'-':'+').(raMode($label)?:$fallback).'|'.$name);
}
// Imported observations have no evidence about the original receipt decision.
function raRecoverHistory($lines,$memory){
    $added=$preview=[];
    foreach($lines as $line){
        $id=(int)$line->rowid;
        if(isset($memory[$id])||isset($added[$id]))continue;
        $amount=(int)round($line->amount*100);
        $month=substr($line->dateo,0,7);
        $label=trim((string)$line->label);
        $mode=(string)$line->fk_type;
        if(!$amount||$mode==='CHQ'||!preg_match('/^20[0-9]{2}-(0[1-9]|1[012])$/D',$month))continue;
        if(!in_array($mode,['CB','PRE','VIR'],true))$mode='';
        if($mode&&raMode($label)&&raMode($label)!==$mode)continue;
        $key=raProfileKey($label,$amount,$mode);
        if(!$key)continue;
        $added[$id]=[$key,$month,$amount,null];
        $preview[$key]??=['label'=>$label,'sign'=>$amount<0?'Débit':'Crédit','mode'=>raMode($label)?:$mode,'count'=>0,'last'=>$month];
        $preview[$key]['count']++;
    }
    return [$added,$preview];
}
function raPreferences($dir,$id){
    $path=$dir.'/preferences-'.(int)$id.'.dat';
    if(!is_file($path))return [];
    $rules=json_decode((string)file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
    if(!is_array($rules))throw new RuntimeException();
    foreach($rules as $key=>$rule){
        if(!preg_match('/^[a-f0-9]{64}$/D',$key)||!is_array($rule)||!is_array($rule['off']??null))throw new RuntimeException();
    }
    return $rules;
}
function raSavePreferences($dir,$id,$rules){
    $tmp=$dir.'/preferences-'.bin2hex(random_bytes(12)).'.tmp';
    $json=json_encode($rules,JSON_THROW_ON_ERROR);
    if(@file_put_contents($tmp,$json)!==strlen($json)||!@rename($tmp,$dir.'/preferences-'.(int)$id.'.dat')){
        @unlink($tmp);
        throw new RuntimeException();
    }
}
// Keep one observation per bank line, including lines with multiple category links.
function raHistoryIndex($lines,$memory=[],$month='',$rules=[]){
    $history=['rules'=>$rules,'month'=>$month];
    foreach($lines as $line){
        $id=(int)$line->rowid;
        $amount=(int)round($line->amount*100);
        $record=$memory[$id]??null;
        $key=raHistoryKey((string)$line->label,$amount);
        $keys=[];
        if($key!=='')$keys[$key]=substr($line->dateo,0,7);
        if($record&&$record[1]<$month&&$record[2]===$amount)$keys['@'.$record[0]]=$record[1];
        foreach($keys as $k=>$period){
            $entry=&$history[$k][$id];
            if($entry===null){
                $entry=['month'=>$period,'amount'=>$amount,'label'=>trim($line->label),'mode'=>(string)$line->fk_type,
                    'category'=>(int)$line->fk_categ,'exempt'=>$k[0]==='@'&&$record[3]!==null?(int)$record[3]:null];
            }elseif($entry['category']!==(int)$line->fk_categ)$entry['category']=0;
            unset($entry);
        }
    }
    return $history;
}
// 3 = fill, 2 = offer, 1 = tentative, 0 = abstain. A field never votes for another.
function raVote($rows,$field,$month){
    $votes=$counts=$periods=[];
    foreach($rows as $row){
        $v=$row[$field];
        if($v===null)continue;
        $date=$row['month'];
        $age=12*((int)substr($month,0,4)-(int)substr($date,0,4))+(int)substr($month,5)-(int)substr($date,5);
        if($age<1||$age>12)continue;
        $votes[$v]=($votes[$v]??0)+($age<=3?3:($age<=6?2:1));
        $counts[$v]=($counts[$v]??0)+1;
        $periods[$date][$v]=true;
    }
    if(!$votes)return [null,0];
    arsort($votes);
    krsort($periods);
    $best=array_key_first($votes);
    $ratio=$votes[$best]/array_sum($votes);
    $streak=0;
    foreach($periods as $values){
        if(count($values)!==1||!isset($values[$best]))break;
        $streak++;
    }
    // A recent change must be repeated before it can override a previous habit.
    if(count($votes)>1){
        if($ratio<0.6||!$streak)return [null,0];
        return [$best,($streak>=3&&$ratio>=0.8)?3:($streak>=2?2:1)];
    }
    return [$best,$streak>=2?3:($counts[$best]>=2?2:1)];
}
function raAdvice($history,$label,$amount){
    $key=raProfileKey($label,$amount);
    if(!$key)return [];
    $legacy=raHabitKey($label,$amount);
    $aliases=($history['@'.$key]??[])+($history['@'.$legacy]??[]);
    $other=$history[raHistoryKey(raParty($label),$amount)]??[];
    $rule=$history['rules'][$key]??$history['rules'][$legacy]??[];
    $result=[];
    foreach(['label','category','mode','exempt'] as $field){
        if(in_array($field,$rule['off']??[],true))continue;
        if(!empty($rule[$field])){
            $result[$field]=[$rule[$field],3];
            continue;
        }
        $rows=match($field){
            'exempt'=>$aliases,
            'label'=>$aliases?:$other,
            default=>$aliases+$other
        };
        [$value,$level]=raVote($rows,$field,$history['month']);
        if(!$level||!$value)continue;
        if($field==='exempt'){
            $rows=array_values(array_filter($rows,fn($row)=>$row['exempt']!==null));
            if($level<3||count(array_unique(array_column($rows,'exempt')))!==1||
                array_unique(array_column($rows,'amount'))!==[$amount])continue;
            $level=2;
        }
        if($field==='label'&&!$aliases)$level=min($level,2);
        $result[$field]=[$value,$level];
    }
    return $result;
}
function raHistoryButton($suggestions,$titles,$levels){
    if(!$suggestions)return;
    $confidence=[1=>'Possible',2=>'Probable',3=>'Très probable'][min($levels)];
    echo '<button type="button" title="'.raH($confidence.' · historique des 12 derniers mois').'" data-titles="'.raH(json_encode($titles)).'" data-history="'.raH(json_encode($suggestions)).'">Historique · '.raH(implode(' · ',$titles)).' — Appliquer</button>';
}
