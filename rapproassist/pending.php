<?php
require_once __DIR__.'/original.php';
// Listing and opening drafts must work without creating any files.
function raStorage(){
    global $conf,$user;
    return DOL_DATA_ROOT.'/rapproassist/'.(int)$conf->entity.'/'.(int)$user->id;
}

// A single, non-recursive mkdir is exclusive, including on hosts without flock.
// The same release callback is used after a normal request and on PHP shutdown.
function raBeginEdit($dir){
    if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir)){
        throw new RuntimeException('RA01 · Création du dossier des brouillons refusée. Vérifiez les droits sur les documents Dolibarr.');
    }
    $guard=$dir.'/edition-en-cours';
    if(!@mkdir($guard,0700)){
        clearstatcache(true,$guard);
        if(is_dir($guard)) throw new RuntimeException('RA02 · Un autre enregistrement est en cours. Réessayez dans quelques secondes.');
        throw new RuntimeException('RA03 · Écriture refusée dans le dossier des brouillons. Vérifiez les droits et le quota de stockage.');
    }
    $held=true;
    $release=static function()use(&$held,$guard){
        if(!$held) return;
        $held=false;
        if(!@rmdir($guard)) error_log('Rapproassist RA04 · Libération du verrou impossible.');
    };
    register_shutdown_function($release);
    return $release;
}
function raKey($s){return (int)$s['id'].'-'.$s['month'];}
function raLoad($dir,$key){
    if(!preg_match('/^[1-9][0-9]*-20[0-9]{2}-(0[1-9]|1[012])$/D',$key)||!is_file("$dir/$key.json")) throw new RuntimeException('Relevé introuvable.');
    $s=json_decode(file_get_contents("$dir/$key.json"),true,32,JSON_THROW_ON_ERROR);
    if(raKey($s)!==$key) throw new RuntimeException('Relevé incorrect.');
    return $s;
}
function raStore($dir,$s){
    $json=json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    // Write next to the destination so rename never crosses filesystems.
    $tmp=$dir.'/save-'.bin2hex(random_bytes(16)).'.tmp';
    if(@file_put_contents($tmp,$json)!==strlen($json)){
        if(is_file($tmp)) @unlink($tmp);
        throw new RuntimeException('RA05 · Enregistrement du brouillon impossible. Vérifiez le quota de stockage.');
    }
    if(!@rename($tmp,$dir.'/'.raKey($s).'.json')){
        @unlink($tmp);
        throw new RuntimeException('RA06 · Remplacement du brouillon refusé. La version précédente est conservée.');
    }
}
function raAddFiles($dir,$s,$docs,$upload){
    if(count($docs)!==count($upload['tmp_name']??[])||count($docs)+count($s['docs'])>500) throw new RuntimeException('Envoi incomplet. Vérifiez les limites PHP et ajoutez les fichiers en plusieurs fois.');
    $sources=json_decode($_POST['sources']??'[]',true);
    $types=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
    $files=[];
    foreach($docs as $i=>$doc){
        $path=$upload['tmp_name'][$i];
        if($upload['error'][$i]!==UPLOAD_ERR_OK||!is_uploaded_file($path)||filesize($path)>25000000||$doc[0]!==$upload['name'][$i]) throw new RuntimeException('Justificatif non reçu ou trop volumineux.');
        $ext=$types[(new finfo(FILEINFO_MIME_TYPE))->file($path)]??null;
        if(!$ext) throw new RuntimeException('Type de justificatif inconnu.');
        $hash=hash_file('sha256',$path);
        if($hash===($s['statementHash']??null)||isset($files[$hash])||in_array($hash,array_column($s['files']??[],'hash'),true)) continue;
        $origin=in_array($sources[$i]??null,['Drive','ZIP'],true)?$sources[$i]:'Local';
        $files[$hash]=[$path,$ext,$doc,$origin];
    }
    foreach($files as $hash=>[$path,$ext,$doc,$origin]){
        $target="$dir/$hash.bin";
        if(!is_file($target)&&!move_uploaded_file($path,$target)) throw new RuntimeException('Stockage du justificatif impossible.');
        $s['files'][]=compact('hash','ext','origin');
        $s['docs'][]=$doc;
    }
    if($files) foreach($s['choices']??[] as $i=>$choice){
        if(!in_array($choice,['','missing'],true)) continue;
        $next=raDefaultPiece(raSuggestions($s['rows'][$i],$s['docs']));
        if(str_starts_with($next,'doc')){
            $s['choices'][$i]=$next;
            $bank=$s['rows'][$i][1];
            if(($s['draft'][$i]['label']??null)===raCaption($bank)[0]) $s['draft'][$i]['label']=raCaption($bank,$s['docs'][(int)substr($next,3)][0])[0];
        }
    }
    return $s;
}
function raName($s){
    return $s['number']??str_replace('-','',($s['statementDate']??'')?:date('Y-m-t',strtotime($s['month'].'-01')));
}
// Compare all lines of the native statement one-to-one, including repeated amounts.
function raFinished($s){
    global $db;
    $num=raName($s);
    if($num===''||!$s['rows']) return false;
    $lines=raQuery("SELECT dateo,amount,rappro,num_releve FROM ".MAIN_DB_PREFIX."bank WHERE fk_account=".(int)$s['id']." AND num_releve='".$db->escape($num)."'");
    if(count($lines)!==count($s['rows'])) return false;
    $expected=$actual=[];
    foreach($s['rows'] as [$date,,$amount]) $expected[$amount][]=$date;
    foreach($lines as $b){
        if(!$b->rappro||(string)$b->num_releve!==$num) return false;
        $actual[(int)round($b->amount*100)][]=substr($b->dateo,0,10);
    }
    foreach($expected as $amount=>$dates){
        $other=$actual[$amount]??[];
        if(count($other)!==count($dates)) return false;
        sort($dates); sort($other);
        foreach($dates as $i=>$day) if((new DateTimeImmutable($day))->diff(new DateTimeImmutable($other[$i]))->days>7) return false;
    }
    return true;
}
function raDocumentPath($out,$s,$j){
    $file=$s['files'][$j];
    $hash=$file['hash'];
    $name=substr(preg_replace('/[^a-zA-Z0-9_-]+/','_',pathinfo($s['docs'][$j][0],PATHINFO_FILENAME)),0,100);
    return $out.'/'.$name.'-'.substr($hash,0,12).'.'.$file['ext'];
}
function raPublish($dir,$s){
    global $conf,$user;
    $num=raName($s);
    if(!$user->hasRight('banque','modifier')||empty($conf->bank->dir_output)||!preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_.-]{0,29}$~D',$num)||!raFinished($s)) throw new RuntimeException('Vérifiez les droits, le nom du relevé et son rapprochement intégral.');
    require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
    $out=$conf->bank->dir_output.'/'.(int)$s['id'].'/statement/'.dol_sanitizeFileName($num);
    if(!is_dir($out)&&dol_mkdir($out)<0) throw new RuntimeException('Dossier bancaire inaccessible.');
    raPublishOriginal($dir,$s,$out);
    $count=0;
    foreach(raSelected($s) as $choice){
        if(!str_starts_with($choice,'doc')) continue;
        $j=(int)substr($choice,3);
        $file=$s['files'][$j]; $hash=$file['hash'];
        if($hash===($s['statementHash']??null)) continue;
        $dest=raDocumentPath($out,$s,$j);
        if(is_link($dest)) throw new RuntimeException("Destination de pièce invalide.");
        if(!is_file($dest)&&dol_copy("$dir/$hash.bin",$dest,'0',0,1,1)<=0) throw new RuntimeException('Copie interrompue. Vérifiez les documents du relevé puis réessayez.');
        if(hash_file('sha256',$dest)!==$hash) throw new RuntimeException('Copie non conforme, fichier existant conservé.');
        $count++;
    }
    if(!$count&&empty($s['statementHash'])) throw new RuntimeException('Aucune pièce sélectionnée.');
    return $count;
}
function raMenu($dir,$accounts,$active){
    $groups=[[],[]];
    $missing=[];
    $paths=is_dir($dir)?glob($dir.'/*.json'):[];
    if($paths===false) throw new RuntimeException('RA07 · Impossible de lister les brouillons.');
    foreach($paths as $path){
        $key=basename($path,'.json');
        $s=raLoad($dir,$key);
        if(!isset($accounts[$s['id']])) continue;
        $done=(int)raFinished($s);
        $title=$s['month'].' · '.$accounts[$s['id']].' · '.raName($s);
        $groups[$done][$key]=$title;
        foreach($s['rows'] as $i=>[$date,$label,$amount]){
            $choice=$s['choices'][$i]??raDefaultPiece(raSuggestions($s['rows'][$i],$s['docs']));
            if($choice!=='missing')continue;
            $missing[$key]['title']=$title.($done?' · Terminé':' · En attente');
            $missing[$key]['lines'][]=[$i,$date,$s['draft'][$i]['label']??$label,$amount];
        }
    }
    echo '<form method="get" id="raMenu"><label>Relevés <select name="draft"><option value="">Nouveau relevé</option>';
    foreach(['En attente','Terminés · pièces jointes'] as $i=>$title){
        if(!$groups[$i]) continue;
        echo '<optgroup label="'.$title.'">';
        arsort($groups[$i]);
        foreach($groups[$i] as $key=>$name) echo '<option value="'.$key.'"'.($key===$active?' selected':'').'>'.raH($name).'</option>';
        echo '</optgroup>';
    }
    echo '</select></label> <button type="submit">Ouvrir</button> <a class="button" href="index.php">Nouveau relevé</a></form>';
    if($missing){
        $count=array_sum(array_map(fn($m)=>count($m['lines']),$missing));
        uasort($missing,fn($a,$b)=>strcmp($b['title'],$a['title']));
        echo '<details class="ra-missing"><summary>Pièces manquantes · <span>'.$count.'</span></summary>';
        foreach($missing as $key=>$month){
            echo '<details><summary>'.raH($month['title']).' · '.count($month['lines']).'</summary>';
            foreach($month['lines'] as [$i,$date,$label,$amount]){
                echo '<a href="index.php?draft='.rawurlencode($key).'#ra-line-'.($i+1).'"><span>'.raH(date('d/m/Y',strtotime($date))).' · '.raH($label).'</span><strong>'.raH(raMoney($amount)).'</strong></a>';
            }
            echo '</details>';
        }
        echo '</details>';
    }
}

function raDraftActions($s,$account){
    if(raFinished($s)) return;
    $key=raH(raKey($s));
    echo '<details id="raDraftActions" style="margin:22px 0;font-size:13px">
    <summary style="cursor:pointer">Options du brouillon</summary>
    <form method="post" action="index.php" autocomplete="off">
    <input type="hidden" name="token" value="'.raH(newToken()).'">
    <input type="hidden" name="draft" value="'.$key.'">
    <input type="hidden" name="nonce" value="'.raH($s['nonce']).'">
    <p>Cette suppression définitive efface le brouillon et les justificatifs utilisés uniquement par celui-ci. Les écritures et les documents joints dans Dolibarr sont conservés.</p>
    <label><input required type="checkbox" name="confirmDraft" value="'.$key.'"> Je confirme la suppression du brouillon de <strong>'.raH($account).' · '.raH($s['month']).'</strong></label>
    <button type="submit" name="deleteDraft" value="1">Supprimer le brouillon</button></form></details>';
}

// Called under raBeginEdit. A single stored receipt may belong to several months.
function raDeleteDraft($dir,$s,$post){
    $key=raKey($s);
    if(($post['draft']??'')!==$key||($post['confirmDraft']??'')!==$key||
        ($post['deleteDraft']??'')!=='1'||empty($s['nonce'])||!hash_equals($s['nonce'],$post['nonce']??'')||
        array_intersect(['analyse','saveDraft','publish','apply','executeBatch'],array_keys($post))){
        throw new RuntimeException('Confirmation absente ou brouillon modifié. Rouvrez le mois concerné.');
    }
    if(raFinished($s)) throw new RuntimeException('Un relevé terminé ne peut pas être supprimé ici.');
    return raRemoveWorkFiles($dir,$s);
}
function raRemoveWorkFiles($dir,$s){
    $key=raKey($s);
    $unused=array_fill_keys(array_column($s['files']??[],'hash'),true);
    if(isset($s['statementHash'])) $unused[$s['statementHash']]=true;
    $paths=glob($dir.'/*.json');
    if($paths===false||!in_array("$dir/$key.json",$paths,true)) throw new RuntimeException('Vérification des pièces partagées impossible.');
    foreach($paths as $path){
        $other=basename($path,'.json');
        if($other===$key) continue;
        $draft=raLoad($dir,$other);
        if(isset($draft['statementHash'])) unset($unused[$draft['statementHash']]);
        foreach($draft['files']??[] as $file) unset($unused[$file['hash']]);
    }
    if(!@unlink("$dir/$key.json")) throw new RuntimeException('Suppression refusée. Le brouillon est conservé.');
    $clean=true;
    foreach($unused as $hash=>$_){
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash)) continue;
        $path="$dir/$hash.bin";
        if(is_file($path)&&!@unlink($path)) $clean=false;
    }
    return $clean;
}

// Called only under the draft lock after successful publication and persistence.
function raVerifiedCopies($s){
    global $conf;
    $num=raName($s);
    if(empty($conf->bank->dir_output)||!preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_.-]{0,29}$~D',$num)) return [];
    $out=$conf->bank->dir_output.'/'.(int)$s['id'].'/statement/'.dol_sanitizeFileName($num);
    $paths=[];
    if(!empty($s['statementHash'])) $paths[$s['statementHash']]=raOriginalTarget($out,$s);
    foreach(raSelected($s) as $choice){
        if(!preg_match('/^doc([0-9]+)$/D',$choice,$m)) continue;
        $j=(int)$m[1];
        $paths[$s['files'][$j]['hash']]=raDocumentPath($out,$s,$j);
    }
    foreach($paths as $hash=>$path){
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash)||is_link($path)||!is_file($path)||@hash_file('sha256',$path)!==$hash) return [];
    }
    return $paths;
}
function raClearPublished($dir,$s){
    try{
        $safe=raVerifiedCopies($s);
        if(!$safe) return false;
        $paths=glob($dir.'/*.json');
        if(!$paths||!in_array($dir.'/'.raKey($s).'.json',$paths,true)) return false;
        foreach($paths as $path){
            $key=basename($path,'.json');
            if($key===raKey($s)) continue;
            $other=raLoad($dir,$key);
            $refs=array_column($other['files']??[],'hash');
            if(isset($other['statementHash'])) $refs[]=$other['statementHash'];
            $shared=array_intersect_key($safe,array_fill_keys($refs,true));
            if(!$shared) continue;
            $verified=raFinished($other)?raVerifiedCopies($other):[];
            foreach($shared as $hash=>$_) if(!isset($verified[$hash])) unset($safe[$hash]);
        }
        $ok=true;
        foreach($safe as $hash=>$_){
            $tmp="$dir/$hash.bin";
            if(is_file($tmp)&&(is_link($tmp)||@hash_file('sha256',$tmp)!==$hash||!@unlink($tmp))) $ok=false;
        }
        return $ok;
    }catch(Throwable $e){return false;}
}
