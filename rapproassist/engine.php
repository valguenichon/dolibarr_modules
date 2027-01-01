<?php
require_once __DIR__.'/attachments.php';
function raCents($s) {
    $s=preg_replace('/[\s€\x{00a0}\x{202f}]/u','',$s);
    if(!preg_match('/^([+-]?)(\d{1,11})(?:[,.](\d{1,2}))?$/D',$s,$m))
        throw new RuntimeException('Montant invalide');
    return ($m[1]==='-'?-1:1)*(100*(int)$m[2]+(int)str_pad($m[3]??'',2,'0'));
}
function raCsv($file,$month) {
    $raw=file_get_contents($file);
    if(!preg_match('//u',$raw)) $raw=iconv('Windows-1252','UTF-8',$raw);
    $lines=preg_split('/\R/u',$raw);
    $out=[]; $map=null;
    foreach($lines as $k=>$line) {
        if(trim($line," \t;")==='') continue;
        if(!$map) {
            $sep=str_contains($line,';')?';':(str_contains($line,"\t")?"\t":',');
            $cols=array_map(fn($v)=>strtolower(trim(strtr($v,["\xef\xbb\xbf"=>'','é'=>'e','É'=>'e']))),str_getcsv($line,$sep,'"',''));
            $tmp=[];
            foreach($cols as $i=>$v) {
                foreach(['date'=>'/^date(?!.*valeur)/','label'=>'/^(libelle|description|operation)/','sum'=>'/^montant/','d'=>'/^debit/','c'=>'/^credit/'] as $name=>$re)
                    if(preg_match($re,$v)) $tmp[$name]??=$i;
            }
            if(isset($tmp['date'],$tmp['label']) && (isset($tmp['sum'])||isset($tmp['d'],$tmp['c']))) $map=$tmp;
            continue;
        }
        $r=str_getcsv($line,$sep,'"','');
        try {
            if(count($r)!==count($cols)) throw new RuntimeException('Colonnes incohérentes');
            $date=trim($r[$map['date']]);
            $dt=DateTimeImmutable::createFromFormat('!d/m/Y',$date);
            if(!$dt||$dt->format('d/m/Y')!==$date||$dt->format('Y-m')!==$month) throw new RuntimeException('Date invalide ou hors mois');
            if(isset($map['d'],$map['c'])) {
                $d=trim($r[$map['d']]); $c=trim($r[$map['c']]);
                $d=$d===''?0:raCents($d); $c=$c===''?0:raCents($c);
                if(($d&&$c)||$c<0) throw new RuntimeException('Sens ambigu');
                $amount=$c-abs($d);
            } else $amount=raCents($r[$map['sum']]);
            $label=trim($r[$map['label']]);
            if(!$amount||$label==='') throw new RuntimeException('Opération incomplète');
            $out[]=[$dt->format('Y-m-d'),$label,$amount];
        } catch(RuntimeException $e) { throw new RuntimeException('Ligne '.($k+1).' — '.$e->getMessage()); }
    }
    if(!$out) throw new RuntimeException('Aucune opération ou en-tête non reconnu');
    return $out;
}
function raNumber($month,$history) {
    if(isset($history[$month])) return count($history[$month])===1?$history[$month][0]:'';
    $date=new DateTimeImmutable($month.'-01');
    $prev=$date->modify('-1 month'); $before=$date->modify('-2 months');
    $a=$history[$prev->format('Y-m')]??[]; $b=$history[$before->format('Y-m')]??[];
    if(count($a)!==1||count($b)!==1) return '';
    foreach(['Ym','Y-m','m/Y','Y/m','m-Y'] as $f)
        if($prev->format($f)===$a[0]&&$before->format($f)===$b[0]) return $date->format($f);
    if(ctype_digit($a[0].$b[0])&&(int)$a[0]===(int)$b[0]+1)
        return str_pad((string)((int)$a[0]+1),strlen($a[0]),'0',STR_PAD_LEFT);
    return '';
}
function raDocs($json){
    if($json==='') return [];
    $docs=json_decode($json,true,6);
    $error=new RuntimeException('Liste des pièces incorrecte ou trop volumineuse.');
    if(!is_array($docs)||!array_is_list($docs)||count($docs)>500) throw $error;
    foreach($docs as $doc){
        if(!is_array($doc)||!array_is_list($doc)||count($doc)!==3||!is_string($doc[0])||!is_array($doc[1])||!is_string($doc[2])) throw $error;
        foreach($doc[1] as $v) if(!is_int($v)||$v<=0) throw $error;
    }
    return $docs;
}
function raMatches($rows,$bank,$known=[]){
    $matches=$uses=[];
    foreach($rows as $i=>[$date,$label,$amount]){
        $matches[$i]=[];
        foreach($bank as $b){
            if(isset($known[$i])&&(int)$b->rowid!==(int)$known[$i]) continue;
            if(round(100*$b->amount)!==(float)$amount) continue;
            if((new DateTimeImmutable($date))->diff(new DateTimeImmutable(substr($b->dateo,0,10)))->days>7) continue;
            $matches[$i][]=$b;
            $uses[$b->rowid]=1+($uses[$b->rowid]??0);
        }
    }
    return [$matches,$uses];
}

function raOfxValue($block,$tag) {
    if(!preg_match("~<$tag\\s*>([^<]*)~i",$block,$m)) return '';
    return trim(html_entity_decode($m[1],ENT_QUOTES|ENT_XML1,'UTF-8'));
}
function raOfx($raw,$month) {
    if(!preg_match('//u',$raw)) $raw=iconv('Windows-1252','UTF-8',$raw);
    if(!$raw||preg_match_all('~<BANKTRANLIST\s*>~i',$raw)!==1||
       !preg_match('~</OFX\s*>\s*$~i',$raw)||strtoupper(raOfxValue($raw,'CURDEF'))!=='EUR')
        throw new RuntimeException('OFX incomplet, multicomptes ou devise différente de EUR');
    $n=preg_match_all('~<STMTTRN\s*>~i',$raw);
    if(!$n||preg_match_all('~<STMTTRN\s*>(.*?)</STMTTRN\s*>~is',$raw,$parts)!==$n)
        throw new RuntimeException('Liste des transactions OFX illisible');
    $rows=$ids=[];
    foreach($parts[1] as $t){
        $posted=substr(raOfxValue($t,'DTPOSTED'),0,8);
        $dt=DateTimeImmutable::createFromFormat('!Ymd',$posted);
        if(!$dt||$dt->format('Ymd')!==$posted||$dt->format('Y-m')!==$month)
            throw new RuntimeException('Date OFX incorrecte ou hors mois');
        $amount=raCents(raOfxValue($t,'TRNAMT'));
        $id=raOfxValue($t,'FITID');
        if($id!==''&&isset($ids[$id])) throw new RuntimeException('Identifiant OFX répété');
        $ids[$id]=true;
        $label=implode(' — ',array_unique(array_filter([raOfxValue($t,'NAME'),raOfxValue($t,'MEMO')])));
        if(!$amount||!$label||raOfxValue($t,'CORRECTFITID')!=='') throw new RuntimeException('Opération OFX à vérifier');
        $rows[]=[$dt->format('Y-m-d'),$label,$amount,$id];
    }
    return $rows;
}
function raStatement($file,$month){
    $raw=file_get_contents($file);
    return preg_match('~<OFX\s*>~i',$raw)?raOfx($raw,$month):raCsv($file,$month);
}

function raPdfCheck($data,$month){
    $pdf=json_decode($data,true,8);
    $error=new RuntimeException('Lecture PDF incohérente. Vérifiez le mois ou utilisez le CSV ou OFX de secours.');
    if(!is_int($pdf['opening']??null)||!is_int($pdf['closing']??null)||empty($pdf['rows'])||!is_array($pdf['rows'])) throw $error;
    $debit=$credit=0;
    foreach($pdf['rows'] as $r){
        if(!is_array($r)||!array_is_list($r)||count($r)!==3||!is_string($r[0])||!is_string($r[1])||!trim($r[1])||!is_int($r[2])||!$r[2]||abs($r[2])>9999999999999) throw $error;
        $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$r[0]);
        if(!$dt||$dt->format('Y-m-d')!==$r[0]||$dt->format('Y-m')!==$month) throw $error;
        if($r[2]<0) $debit-=$r[2]; else $credit+=$r[2];
    }
    if($pdf['opening']+$credit-$debit!==$pdf['closing']) throw new RuntimeException('Les soldes ne concordent pas avec les opérations.');
    $printed=$pdf['totals']??[null,null];
    if(!is_array($printed)||!array_is_list($printed)||count($printed)!==2) throw $error;
    $missing=[]; $inferred=null;
    foreach([$debit,$credit] as $i=>$sum){
        $kind=['débits','crédits'][$i];
        if($printed[$i]===null){
            if($sum===0&&$printed[1-$i]!==null&&empty($pdf['supplied'])&&empty($pdf['unclear'])) $inferred=$kind;
            else $missing[]=$kind;
        }
        elseif($printed[$i]!==$sum) throw new RuntimeException('Total des '.$kind.' incohérent. Somme calculée '.number_format($sum/100,2,',',' ').' €. Vérifiez les lignes du relevé.');
    }
    $pages=$pdf['unclear']??[];
    if(!is_array($pages)||array_filter($pages,fn($v)=>!is_int($v)||$v<1)) throw $error;
    $warning=$missing?'Total imprimé non vérifié pour les '.implode(' et les ',$missing).'. ':'';
    if($inferred) $warning.='Total des '.$inferred.' de 0,00 € déduit des soldes et du total opposé. ';
    if($pages) $warning.='Ligne de total à contrôler sur le PDF (page '.implode(', ',$pages).').';
    if(!empty($pdf['supplied'])) $warning.=' Solde saisi manuellement. Vérifiez les deux soldes sur le PDF.';
    return [$pdf['rows'],[$pdf['opening'],$debit,$credit,$pdf['closing']],$warning];
}

function raSuggestions($row,$docs){
    [$day,$label,$amount]=$row;
    $days=[$day=>'date bancaire'];
    if(preg_match('/\b(?:CB|CARTE)\b.*?\b(\d{2})[.\/-](\d{2})[.\/-](\d{4}|\d{2})\b/i',$label,$m)){
        $buy=(strlen($m[3])===2?'20':'').$m[3].'-'.$m[2].'-'.$m[1];
        $days[$buy]='date d’achat';
    }
    $byAmount=$byDate=[];
    foreach($docs as $j=>[$name,$values]){
        $hint='';
        if(preg_match('/(?<!\d)(20\d{2})[-_]?(\d{2})[-_]?(\d{2})(?!\d)/',$name,$m)){
            $hint=$days[$m[1].'-'.$m[2].'-'.$m[3]]??'';
        }
        if(in_array(abs($amount),$values,true)) $byAmount[$j]='Montant'.($hint?' et '.$hint:'');
        elseif(!$values&&$hint) $byDate[$j]='Indice · '.$hint.' seule, montant à vérifier';
    }
    return $byAmount+$byDate;
}

function raReview($session,$post){
    if(!hash_equals($session['nonce'],$post['nonce']??'')||!is_array($post['piece']??null)||
       array_keys($post['piece'])!==array_keys($session['rows'])) throw new RuntimeException('Session expirée ou formulaire incomplet. Rechargez la page.');
    foreach($post['piece'] as $choice){
        if(!in_array($choice,['','missing','exempt'],true)&&
           !(is_string($choice)&&preg_match('/^doc([0-9]+)$/D',$choice,$m)&&isset($session['docs'][$m[1]])))
            throw new RuntimeException('Justificatif inconnu.');
    }
    return $post['piece'];
}
