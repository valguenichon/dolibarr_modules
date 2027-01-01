<?php
// The statement is separate from the numbered receipts so existing choices stay stable.
function raOriginalName($name){
    if(!is_string($name)||strlen($name)>240||!preg_match("~^[\\p{L}\\p{M}\\p{N}_() +,'’&@#\\[\\]–—-][\\p{L}\\p{M}\\p{N}_.() +,'’&@#\\[\\]–—-]*[.]pdf$~iuD",$name)
        ||str_contains($name,'..')||preg_match('~[.](?:php[0-9]*|phtml|phar|cgi|pl|html?|js|shtml|sh|exe|asp[x]?)[.]~i',$name)){
        throw new RuntimeException('Nom de PDF incompatible. Renommez le fichier avec un nom simple terminé par .pdf.');
    }
    return $name;
}
function raKeepOriginal($dir,$s,$upload){
    $path=$upload['tmp_name']??'';
    if(($upload['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($path)||filesize($path)>25000000||
        (new finfo(FILEINFO_MIME_TYPE))->file($path)!=='application/pdf'||file_get_contents($path,false,null,0,5)!=='%PDF-'){
        throw new RuntimeException('PDF original non reçu ou invalide. Vérifiez la taille autorisée par le serveur.');
    }
    $name=raOriginalName($upload['name']);
    $hash=hash_file('sha256',$path);
    if(!$hash) throw new RuntimeException('Lecture du PDF impossible.');
    $target="$dir/$hash.bin";
    if((!is_file($target)&&!move_uploaded_file($path,$target))||hash_file('sha256',$target)!==$hash)
        throw new RuntimeException('Impossible de conserver le PDF original.');
    $s['statementFile']=$name;
    $s['statementHash']=$hash;
    return $s;
}
function raOriginalTarget($out,$s){
    return $out.'/'.raOriginalName($s['statementFile']);
}
function raOriginalStatus($dir,$s,$out=null){
    if(empty($s['summary'])) return null;
    if(empty($s['statementHash'])) return ['state'=>'absent','name'=>$s['statementFile']??''];
    $hash=$s['statementHash'];
    $state='ready';
    if(!preg_match('/^[a-f0-9]{64}$/D',$hash)||@hash_file('sha256',"$dir/$hash.bin")!==$hash) $state='unavailable';
    if($out!==null&&preg_match('/^[a-f0-9]{64}$/D',$hash)){
        $dest=raOriginalTarget($out,$s);
        if(is_link($dest)) $state='conflict';
        elseif(file_exists($dest)) $state=is_file($dest)&&@hash_file('sha256',$dest)===$hash?'present':'conflict';
    }
    return ['state'=>$state,'name'=>$s['statementFile']];
}
function raPublishOriginal($dir,$s,$out){
    $status=raOriginalStatus($dir,$s,$out);
    if(!$status||in_array($status['state'],['absent','present'],true)) return;
    if($status['state']==='conflict') throw new RuntimeException('Un autre document porte le nom du relevé. Aucun remplacement effectué.');
    if($status['state']!=='ready') throw new RuntimeException('PDF original indisponible.');
    $dest=raOriginalTarget($out,$s);
    $hash=$s['statementHash'];
    if(dol_copy("$dir/$hash.bin",$dest,'0',0,1,1)<=0||@hash_file('sha256',$dest)!==$hash)
        throw new RuntimeException('Copie du PDF original interrompue. Vérifiez les documents du relevé.');
}

function raStoredCandidates($s){
    if(empty($s['summary'])||!empty($s['statementHash'])) return [];
    $found=[];
    $used=array_flip(raSelected($s));
    foreach($s['files']??[] as $j=>$file){
        if(($file['origin']??'')==='Drive'||$file['ext']!=='pdf'||isset($used['doc'.$j])) continue;
        $found[$file['hash']]=$s['docs'][$j][0];
    }
    return $found;
}

function raRestoreStatement($dir,$s,$checked=null){
    if(raMissingStoredPdf($dir,$s)){
        $upload=$_FILES['statement']['tmp_name']??'';
        if(!is_uploaded_file($upload)||hash_file('sha256',$upload)!==$s['statementHash'])
            throw new RuntimeException('Fournissez le PDF original identique à celui du brouillon.');
        unset($s['statementHash']);
    }
    if(empty($s['summary'])||!empty($s['statementHash'])) throw new RuntimeException('Rouvrez le brouillon pour ajouter le PDF.');
    [$rows,$summary]=$checked??raPdfCheck($_POST['pdfdata']??'',$s['month']);
    if($rows!==$s['rows']||$summary!==$s['summary']) throw new RuntimeException('Ce PDF ne correspond pas aux opérations et aux soldes enregistrés.');
    if(isset($_POST['storedHash'])){
        $hash=$_POST['storedHash'];
        if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!isset(raStoredCandidates($s)[$hash])||
            @hash_file('sha256',"$dir/$hash.bin")!==$hash||file_get_contents("$dir/$hash.bin",false,null,0,5)!=='%PDF-')
            throw new RuntimeException('Fichier temporaire indisponible.');
        $s['statementFile']=raOriginalName(raStoredCandidates($s)[$hash]);
        $s['statementHash']=$hash;
    }else $s=raKeepOriginal($dir,$s,$_FILES['statement']??[]);
    // Receipt numbers are positional. Rebuild them without changing any other assignment.
    foreach($s['files']??[] as $j=>$file){
        if($file['hash']!==$s['statementHash']) continue;
        foreach($s['choices']??[] as $i=>$choice){
            if(!is_string($choice)||!preg_match('/^doc([0-9]+)$/D',$choice,$m)) continue;
            $n=(int)$m[1];
            if($n===$j) throw new RuntimeException('Retirez le relevé des justificatifs affectés aux opérations avant de le reclasser.');
            if($n>$j) $s['choices'][$i]='doc'.($n-1);
        }
        foreach($s['additional']??[] as $i=>$list)foreach($list as $pos=>$value){
            $n=(int)substr($value,3);
            if($n===$j)throw new RuntimeException('Retirez le relevé des pièces supplémentaires avant de le reclasser.');
            if($n>$j)$s['additional'][$i][$pos]='doc'.($n-1);
        }
        array_splice($s['files'],$j,1);
        array_splice($s['docs'],$j,1);
        break;
    }
    return $s;
}

// A published document remains available even after its temporary copy is gone.
function raMissingStoredPdf($dir,$s){
    global $conf;
    if(empty($s['statementHash'])||empty($s['summary'])) return false;
    if(is_file("$dir/".$s['statementHash'].'.bin')) return false;
    $num=raName($s);
    if(empty($conf->bank->dir_output)||!preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_.-]{0,29}$~D',$num)) return true;
    require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
    $out=$conf->bank->dir_output.'/'.(int)$s['id'].'/statement/'.dol_sanitizeFileName($num);
    return raOriginalStatus($dir,$s,$out)['state']==='unavailable';
}
