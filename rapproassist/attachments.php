<?php
// The original choice remains the primary receipt and drives label suggestions.
function raSelected($s){
    $all=$s['choices']??[];
    foreach($s['additional']??[] as $list)foreach($list as $doc)$all[]=$doc;
    return array_values(array_unique(array_filter($all,fn($v)=>str_starts_with($v,'doc'))));
}
function raAdditional($s,$post,$choices){
    $invalid=new RuntimeException('Liste des justificatifs incomplète ou incorrecte. Rechargez le relevé.');
    if(!array_key_exists('additional',$post)){
        if(!empty($s['additional']))throw $invalid;
        return [];
    }
    $raw=$post['additional'];
    if(!is_string($raw)||strlen($raw)>1000000)throw $invalid;
    $groups=json_decode($raw,true,4);
    if(!is_array($groups))throw $invalid;
    $out=[];
    foreach($groups as $i=>$list){
        if(!isset($choices[$i])||!str_starts_with($choices[$i],'doc')||!is_array($list)||!array_is_list($list)||!$list||count($list)>499)throw $invalid;
        $seen=[$choices[$i]=>true];
        foreach($list as $v){
            if(!is_string($v)||!preg_match('/^doc(0|[1-9]\d*)$/D',$v,$m)||!isset($s['docs'][$m[1]],$s['files'][$m[1]])||isset($seen[$v]))throw $invalid;
            $seen[$v]=true;
        }
        $out[$i]=$list;
    }
    ksort($out);
    return $out;
}
function raApplyReceipts(&$s,$post){
    $choices=raReview($s,$post);
    $s['additional']=raAdditional($s,$post,$choices);
    $s['choices']=$choices;
    $s['explicitChoices']=true;
}
function raAdditionalInput($s){
    echo '<input type="hidden" name="additional" value="'.raH(json_encode((object)($s['additional']??[]),JSON_THROW_ON_ERROR)).'">';
}
function raPreviewReceipt($dir,$s,$j){
    global $conf;
    $original=$j==='statement';
    $file=$original?['hash'=>$s['statementHash']??'','ext'=>'pdf']:($s['files'][$j]??null);
    $hash=$file['hash']??'';
    $types=['pdf'=>'application/pdf','jpg'=>'image/jpeg','png'=>'image/png'];
    $mime=$types[$file['ext']??'']??null;
    if(!$mime||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new RuntimeException('Pièce inconnue.');
    $path="$dir/$hash.bin";
    if(!is_file($path)){
        $num=raName($s);
        if(empty($conf->bank->dir_output)||!preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_.-]{0,29}$~D',$num)||!raFinished($s))throw new RuntimeException('Pièce indisponible.');
        require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
        $out=$conf->bank->dir_output.'/'.(int)$s['id'].'/statement/'.dol_sanitizeFileName($num);
        $path=$original?raOriginalTarget($out,$s):raDocumentPath($out,$s,$j);
    }
    if(is_link($path)||!is_file($path)||filesize($path)>25000000||@hash_file('sha256',$path)!==$hash||
        (new finfo(FILEINFO_MIME_TYPE))->file($path)!==$mime)throw new RuntimeException('Pièce indisponible ou altérée.');
    header('Content-Type: '.$mime);
    header('Content-Disposition: attachment; filename="justificatif.'.$file['ext'].'"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}
