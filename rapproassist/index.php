<?php
require __DIR__.'/../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
require_once __DIR__.'/engine.php';
require_once __DIR__.'/batch.php';
require_once __DIR__.'/review.php';
require_once __DIR__.'/history.php';
require_once __DIR__.'/pending.php';
require_once __DIR__.'/finished.php';
require_once __DIR__.'/continuity.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
if(!isModEnabled('rapproassist')||!isModEnabled('banque')||!$user->admin||$user->socid||!$user->hasRight('banque','lire')) accessforbidden();
require_once __DIR__.'/connector.php';
if(isset($_GET['refreshSource'])){
    if($_SERVER['REQUEST_METHOD']!=='GET'||($_SERVER['HTTP_X_RA_REFRESH']??'')!=='1') accessforbidden();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['html'=>raConnectorUI(),'token'=>newToken()],JSON_THROW_ON_ERROR);
    exit;
}
function raH($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function raQuery($sql){
    global $db;
    $res=$db->query($sql);
    if(!$res) throw new RuntimeException('Lecture bancaire impossible');
    $rows=[];
    while($o=$db->fetch_object($res)) $rows[]=$o;
    return $rows;
}
$prefix=MAIN_DB_PREFIX;
$active=''; $shown=false;
$accounts=[]; $locked=false; $committing=false;
$autosave=isset($_POST['autosave']);
$simulate=isset($_POST['simulate']);
$confirmBank=isset($_POST['confirmBank']);
$restorePdf=isset($_POST['restorePdf']);
$candidateRequest=isset($_GET['candidatePdf'])&&$_SERVER['REQUEST_METHOD']==='GET';
$previewRequest=isset($_GET['receipt'])&&$_SERVER['REQUEST_METHOD']==='GET';
$jsonRequest=$previewRequest||$candidateRequest||$autosave||$simulate||$confirmBank||$restorePdf;
if($jsonRequest){
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}else llxHeader('','Rapprochement assisté');
try {
    foreach(raQuery("SELECT rowid, label FROM ".$prefix."bank_account WHERE entity=".(int)$conf->entity." AND clos=0 AND currency_code='EUR' AND courant<>2 ORDER BY rowid") as $a) $accounts[$a->rowid]=$a->label;
    if(!$jsonRequest){
    echo '<link rel="stylesheet" href="'.raH(dol_buildpath('/rapproassist/review.css',1)).'?v=0242">';
    echo '<div class="ra-kicker">Rapproassist &nbsp; / &nbsp; Banque et caisse &nbsp; · &nbsp; 0.24.2</div><h2 class="ra-title">Rapprochement mensuel</h2>';
    }
    $dir=raStorage();
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&!$_POST) throw new RuntimeException('Envoi vide ou trop volumineux. Créez le relevé seul puis ajoutez les pièces en petits lots.');
    if(isset($_POST['apply'])||isset($_POST['executeBatch'])) throw new RuntimeException('Utilisez la simulation pour valider les écritures.');
    if($confirmBank&&($simulate||($_POST['confirmBank']??'')!=='yes'||!is_string($_POST['token']??null)||
        empty($_POST['token'])||!hash_equals(currentToken(),$_POST['token']))) throw new RuntimeException('Confirmation invalide. Relancez la simulation.');
    if(($simulate||$confirmBank) && (($_SERVER['REQUEST_METHOD']??'')!=='POST'||empty($_POST['draft'])||
        array_intersect(['analyse','saveDraft','autosave','apply','publish','executeBatch','deleteDraft'],array_keys($_POST)))) throw new RuntimeException('Simulation invalide.');
    if($_POST&&!$simulate) $releaseDraft=raBeginEdit($dir);
    $active=$_POST['draft']??$_GET['draft']??'';
    $s=$active!==''?raLoad($dir,$active):null;
    if($s&&!isset($accounts[$s['id']])) throw new RuntimeException('Compte indisponible.');
    if($previewRequest){
        $j=$_GET['receipt'];
        if(!$s||!is_string($j)||!preg_match('/^(statement|0|[1-9]\d{0,2})$/D',$j)||empty($s['nonce'])||
            !hash_equals($s['nonce'],$_SERVER['HTTP_X_RA_DRAFT']??''))throw new RuntimeException('Aperçu indisponible.');
        raPreviewReceipt($dir,$s,$j==='statement'?$j:(int)$j);
    }
    if(isset($_POST['closeMonth'])){
        $clean=raCloseMonth($dir,$s,$_POST);
        echo '<p class="ok" role="status">Relevé '.raH(raName($s)).' clos dans Rapproassist. Écritures et documents conservés dans Dolibarr.</p>';
        if(!$clean) echo '<p class="warning">Nettoyage temporaire incomplet.</p>';
        $s=null;
        $active='';
    }
    if($candidateRequest){
        $hash=$_SERVER['HTTP_X_RA_FILE']??'';
        if(!$s||!isset(raStoredCandidates($s)[$hash])||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!hash_equals($s['nonce'],$_SERVER['HTTP_X_RA_DRAFT']??'')||
            @hash_file('sha256',"$dir/$hash.bin")!==$hash) throw new RuntimeException('PDF indisponible.');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment');
        header('X-Content-Type-Options: nosniff');
        readfile("$dir/$hash.bin");
        exit;
    }
    if($restorePdf){
        if(!$s||empty($s['summary'])||!empty($s['statementHash'])||$_SERVER['REQUEST_METHOD']!=='POST'||
            array_intersect(['analyse','saveDraft','autosave','simulate','confirmBank','publish','deleteDraft'],array_keys($_POST))||
            !hash_equals($s['nonce'],$_POST['nonce']??'')||!hash_equals(currentToken(),$_POST['token']??'')) throw new RuntimeException('Rouvrez le brouillon pour ajouter le PDF.');
        [$checkRows,$checkSummary]=raPdfCheck($_POST['pdfdata']??'',$s['month']);
        if($checkRows!==$s['rows']||$checkSummary!==$s['summary']){
            echo json_encode(['mismatch'=>true,'token'=>newToken()]);
            return;
        }
        $s=raRestoreStatement($dir,$s,[$checkRows,$checkSummary]);
        $s['nonce']=bin2hex(random_bytes(16));
        $s['batchKey']=bin2hex(random_bytes(16));
        raStore($dir,$s);
        echo json_encode(['restored'=>true,'token'=>newToken()]);
        return;
    }
    if($autosave && (!$s || $_SERVER['REQUEST_METHOD']!=='POST' || !isset($_POST['saveDraft']) || isset($_POST['deleteDraft']))) throw new RuntimeException('Brouillon indisponible.');
    if(isset($_POST['deleteDraft'])){
        if(!$s||($_SERVER['REQUEST_METHOD']??'')!=='POST') throw new RuntimeException('Brouillon introuvable.');
        $clean=raDeleteDraft($dir,$s,$_POST);
        echo '<p class="ok" role="status">Brouillon supprimé · '.raH($accounts[$s['id']]).' · '.raH($s['month']).'</p>';
        if(!$clean) echo '<p class="warning">Certains fichiers privés du brouillon n’ont pas pu être retirés.</p>';
        $s=null;
        $active='';
    }
    $append=isset($_POST['analyse'])&&$s!==null;
    $new=isset($_POST['analyse'])&&!$append;
    if($new||$append) raCheckImport();
    if($new){


        $id=(int)$_POST['account']; $month=$_POST['month'];
        if(!isset($accounts[$id])||!preg_match('/^20[0-9]{2}-(0[1-9]|1[012])$/D',$month)) throw new RuntimeException('Compte, mois ou fichier incorrect');
        $summary=null; $warning='';
        if(!empty($_POST['pdfdata'])) [$rows,$summary,$warning]=raPdfCheck($_POST['pdfdata'],$month);
        elseif(($_FILES['statement']['error']??1)===0&&$_FILES['statement']['size']<=2000000&&preg_match('/[.](csv|ofx)$/iD',$_FILES['statement']['name'])) $rows=raStatement($_FILES['statement']['tmp_name'],$month);
        else throw new RuntimeException('Choisissez un relevé PDF, CSV ou OFX.');
        if(is_file("$dir/$id-$month.json")) throw new RuntimeException('Ce mois existe déjà. Ouvrez-le pour ajouter des justificatifs.');
        $docs=raDocs($_POST['docdata']??'');
        $ref=json_decode($_POST['pdfdata']??'',true)['reference']??'';
        if(!is_string($ref)||!preg_match('~^[0-9/-]{1,30}$~D',$ref)) $ref='';
        $end=json_decode($_POST['pdfdata']??'',true)['statementDate']??'';
        $statementDate='';
        if(is_string($end)&&preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$end)&&substr($end,0,7)===$month&&checkdate((int)substr($end,5,2),(int)substr($end,8),(int)substr($end,0,4))) $statementDate=$end;
        $nonce=bin2hex(random_bytes(16));
        $s=compact('statementDate','ref','warning','summary','id','month','rows','nonce')+['docs'=>[],'files'=>[]];
        $filename=$_POST['statementFile']??'';
        if(is_string($filename)&&preg_match('~^[^<>/\x00-\x1f]{1,255}\.(?:pdf|csv|ofx)$~iuD',$filename)) $s['statementFile']=$filename;
        if($summary) $s=raKeepOriginal($dir,$s,$_FILES['statement']??[]);
        $s=raAddFiles($dir,$s,$docs,$_FILES['receipts']??[]);
        $active=raKey($s);
    }
    if($s){
        $id=(int)$s['id']; $month=$s['month']; $rows=$s['rows'];
        $lock=$confirmBank?' FOR UPDATE':'';
        if($confirmBank){
            if(in_array($db->type??'',['mysql','mysqli'],true)){
                $tables=raQuery("SELECT ENGINE AS storage_engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".$prefix."bank','".$prefix."category_bankline','".$prefix."bank_account')");
                if(count($tables)!==3||array_filter($tables,fn($t)=>strtolower($t->storage_engine)!=='innodb')) throw new RuntimeException('Validation refusée. Vérifiez le support des transactions InnoDB pour les tables bancaires.');
            }
            if(!empty($db->transaction_opened)||!$db->begin()) throw new RuntimeException('Transaction indisponible.');
            $locked=true;
            $accountRow=raQuery("SELECT rowid,label FROM ".$prefix."bank_account WHERE rowid=$id AND entity=".(int)$conf->entity." AND clos=0 AND currency_code='EUR' AND courant<>2 FOR UPDATE");
            if(!$accountRow||$accountRow[0]->label!==$accounts[$id]) throw new RuntimeException('Compte indisponible ou modifié.');
        }
        $catType=(int)(new Categorie($db))->getMapId()[Categorie::TYPE_BANK_LINE];
        $categories=[0=>'Choisir une catégorie'];
        foreach(raQuery("SELECT rowid,label FROM ".$prefix."categorie WHERE entity=".(int)$conf->entity." AND type=".$catType." ORDER BY label".$lock) as $cat) $categories[(int)$cat->rowid]=$cat->label;

        if(!isset($accounts[$id])) throw new RuntimeException('Compte inaccessible');
        $start=new DateTimeImmutable($month.'-01');
        $from=$start->modify('-2 months')->format('Y-m-d');
        $until=$start->modify('+1 month +7 days')->format('Y-m-d');
        $sql="SELECT rowid,dateo,datev,label,amount,rappro,num_releve,fk_type FROM ".$prefix."bank WHERE fk_account=".$id." AND dateo>='$from' AND dateo<'$until' ORDER BY dateo,rowid";
        $modes=[];
        $supported=['CB'=>'Carte','CHQ'=>'Chèque','VIR'=>'Virement','PRE'=>'Prélèvement'];
        foreach(raQuery("SELECT code FROM ".$prefix."c_paiement WHERE active=1 AND entity IN (".getEntity('c_paiement').")".$lock) as $pay){
            if(isset($supported[$pay->code])) $modes[$pay->code]=$supported[$pay->code];
        }
        [$plan]=raPrepareRows($s,$modes);
        $finished=raFinished($s);
        if($finished&&($simulate||$confirmBank)) throw new RuntimeException('Ce relevé est déjà terminé.');
        if($simulate||$confirmBank){
            require_once __DIR__.'/simulation.php';
            require_once __DIR__.'/validation.php';
            $snapshot=raSaveReview($s,$plan,$_POST,$modes,$categories);
            $targets=$_POST['target']??[];
            $bank=raQuery($sql.$lock);
            $result=raSimulate($snapshot,$plan,$bank,$categories,$modes,$dir,$accounts[$id],$targets,$confirmBank);
            $result['continuity']=raContinuity($dir,$snapshot,$bank);
            if($simulate){
                $result['ticket']=raTicket($snapshot,$result,$bank,$targets);
                echo json_encode(['preview'=>$result,'token'=>newToken()],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
                return;
            }
            raCheckBalanceConsent($result,$_POST);
            raConfirmPreview($snapshot,$result,$bank,$targets,$_POST['ticket']??'');
            $receipt=raWriteMonth($snapshot,$bank,$targets,$modes,$result);
            if(isset($db->transaction_opened)&&(int)$db->transaction_opened!==1) throw new RuntimeException('Transaction désynchronisée.');
            $committing=true;
            if(!$db->commit()) throw new RuntimeException('Résultat de la validation incertain.');
            $locked=false;
            $receipt=raAfterCommit($dir,$snapshot,$receipt);
            echo json_encode(['receipt'=>$receipt,'token'=>newToken()],JSON_THROW_ON_ERROR);
            return;
        }
        $publish=isset($_POST['publish']);
        if((int)$publish+(int)isset($_POST['analyse'])+(int)isset($_POST['saveDraft'])>1) throw new RuntimeException('Action ambiguë.');
        if($publish&&trim($_POST['statementNo']??'')!==raName($s)) throw new RuntimeException('Enregistrez le nouveau nom et vérifiez le relevé avant de joindre les pièces.');
        if($append||$publish||isset($_POST['saveDraft'])){
            if($finished){
                raApplyReceipts($s,$_POST);
            }else $s=raSaveReview($s,$plan,$_POST,$modes,$categories);
            if($autosave){
                $s['nonce']=bin2hex(random_bytes(16));
                $s['batchKey']=bin2hex(random_bytes(16));
                raStore($dir,$s);
                echo json_encode(['pending'=>$finished&&raNeedsPublish($s),'nonce'=>$s['nonce'],'batchKey'=>$s['batchKey'],'token'=>newToken()]);
                return;
            }
            if($append&&!empty($_POST['pdfdata'])) $s=raRestoreStatement($dir,$s);
            if($append) $s=raAddFiles($dir,$s,raDocs($_POST['docdata']??''),$_FILES['receipts']??[]);
            if($publish){
                $n=raPublish($dir,$s);
                echo '<p class="ok">'.(!empty($s['statementHash'])?'PDF original et ':'').$n.' justificatif(s) présent(s) sur le relevé Dolibarr.</p>';
            }
        }
        $bank=raQuery($sql);
        [$matches,$uses]=raMatches($rows,$bank,$s['bankIds']??[]);
        if(isset($_POST['analyse'])) echo '<p role="status" class="ok">Analyse terminée · '.count($rows).' opérations bancaires · '.count($s['docs']).' justificatifs traités</p>';
        $hist=[];
        foreach($bank as $b) if($b->rappro&&$b->num_releve){
            $m=substr($b->dateo,0,7);
            if(!in_array($b->num_releve,$hist[$m]??[],true)) $hist[$m][]=$b->num_releve;
        }
        if($append||$publish||isset($_POST['saveDraft'])){
            $s['nonce']=bin2hex(random_bytes(16));
            unset($s['batchKey']);
            if(isset($_POST['saveDraft'])) echo '<p class="ok" role="status">Brouillon enregistré sur Dolibarr. Aucune écriture bancaire modifiée.</p>';
        }
        if(!isset($s['number'])&&empty($s['summary'])) $s['number']=raNumber($month,$hist)?:raName($s);
        $s['batchKey']??=bin2hex(random_bytes(16));
        if($new||$append||$publish||isset($_POST['saveDraft'])) raStore($dir,$s);
        if($publish&&!raClearPublished($dir,$s)) echo '<p class="warning">Documents joints. Nettoyage temporaire incomplet.</p>';
        $existing=[];
        if($bank){
            foreach(raQuery("SELECT cl.lineid,cl.fk_categ FROM ".$prefix."category_bankline cl INNER JOIN ".$prefix."bank b ON b.rowid=cl.lineid WHERE b.fk_account=".$id." AND b.dateo>='$from' AND b.dateo<'$until'") as $link){
                if(isset($categories[$link->fk_categ])) $existing[$link->lineid][]=(int)$link->fk_categ;
            }
        }
        foreach($matches as $i=>$candidates){
            if(count($candidates)!==1||$uses[$candidates[0]->rowid]!==1) continue;
            $cats=$existing[$candidates[0]->rowid]??[];
            if(count($cats)===1) $s['categories'][$i]??=$cats[0];
            $s['knownCats'][$i]=array_map(fn($v)=>$categories[$v],$cats);
        }
        raMenu($dir,$accounts,$active);
        raImportForm($accounts,$s);
        $shown=true;
        $s['continuity']=raContinuity($dir,$s,$bank,$finished);
        if($finished) raShowFinished($s,$accounts[$id],$matches,$modes);
        else {
            $since=$start->modify('-12 months')->format('Y-m-d');
            $before=$start->format('Y-m-d');
            try{
                $memory=raHabits($dir,$id);
                $rules=raPreferences($dir,$id);
                $s['history']=raHistoryIndex(raQuery("SELECT b.rowid,b.dateo,b.label,b.amount,b.fk_type,cl.fk_categ
                FROM ".$prefix."bank b LEFT JOIN ".$prefix."category_bankline cl ON cl.lineid=b.rowid
                WHERE b.fk_account=".$id." AND b.rappro=1 AND b.dateo>='$since' AND b.dateo<'$before'
                ORDER BY b.dateo DESC,b.rowid DESC"),$memory,$month,$rules);
            }catch(Throwable $e){
                $s['history']=[];
                echo '<p class="warning">Habitudes de saisie indisponibles.</p>';
            }
            raShowReview($s,$plan,$modes,$accounts[$id],raName($s),$bank,$matches,$uses,$categories);
        }
        $orphans=array_filter($bank,fn($b)=>substr($b->dateo,0,7)===$month&&!isset($uses[$b->rowid]));
        if($orphans) echo '<h3>Lignes du mois sans correspondance</h3>';
        foreach($orphans as $b) echo '<p>'.raH($b->dateo.' '.$b->label.' '.$b->amount).' €</p>';
        raDraftActions($s,$accounts[$id]);
    }else{
        raMenu($dir,$accounts,'');
        raImportForm($accounts,null);
        $shown=true;
    }
} catch(Throwable $e){
    if($locked){
        do{
            $depth=(int)($db->transaction_opened??1);
            if(!$db->rollback()){ $committing=true; break; }
        }while($depth>1&&(int)$db->transaction_opened<$depth&&$db->transaction_opened>0);
    }
    if($previewRequest){
        http_response_code(404);
        echo json_encode(['error'=>'Pièce indisponible.']);
        return;
    }
    if($jsonRequest){
        $message=$e instanceof RuntimeException?$e->getMessage():'Opération interrompue, vérifiez le compte.';
        if($locked&&!$committing) $message='Lot annulé. '.$message;
        if($committing) $message='Résultat incertain. Vérifiez le relevé dans Dolibarr avant toute nouvelle validation.';
        echo json_encode(['error'=>$message,'token'=>newToken()]);
        return;
    }
    if(!$shown&&isset($dir)){
        try{raMenu($dir,$accounts,'');}catch(Throwable $ignored){}
        raImportForm($accounts,null);
    }

    echo '<p class="error">'.raH($e instanceof RuntimeException?$e->getMessage():'Analyse interrompue, vérifier la configuration.').'</p>';
}
finally {
    if(isset($releaseDraft)) $releaseDraft();
}
llxFooter();
$db->close();

function raImportForm($accounts,$s){
    if($s&&raMissingStoredPdf(raStorage(),$s)){
        $s['lostOriginal']=true;
        unset($s['statementHash']);
    }
    $append=$s!==null;
    $key=$append?raKey($s):'';
    $hashes=array_column($s['files']??[],'hash');
    if(isset($s['statementHash'])) $hashes[]=$s['statementHash'];
    echo '<form id="raImport" data-limits="'.raH(json_encode(raLimits())).'" data-hashes="'.raH(json_encode($hashes)).'" action="index.php" data-max-files="'.(int)ini_get('max_file_uploads').'" data-append="'.(int)$append.'" method="post" enctype="multipart/form-data"><input type="hidden" name="token" value="'.raH(newToken()).'"><input type="hidden" name="draft" value="'.$key.'"><div class="ra-import-grid"><section><h3>Compte bancaire</h3>';
    if($append) echo '<strong>'.raH($accounts[$s['id']]).'</strong><input type="hidden" name="account" value="'.$s['id'].'">';
    else{
        echo '<select name="account" aria-label="Compte bancaire" required>';
        foreach($accounts as $id=>$name) echo '<option value="'.$id.'"'.($id===array_key_first($accounts)?' selected':'').'>'.raH($name).'</option>';
        echo '</select>';
        if(!$accounts) echo '<p class="warning">Aucun compte bancaire actif en euros.</p>';
    }
    if($append) echo '<p>Relevé '.raH(raName($s)).' · '.$s['month'].' · '.count($s['docs']).' pièces enregistrées</p>';
    echo '<input type="file" name="statement" hidden>
        <label id="raDrop"><strong>'.($append?(!empty($s['summary'])&&empty($s['statementHash'])?'Déposer le relevé original ou des justificatifs':'Ajouter des justificatifs'):'Déposer le relevé et les justificatifs').'</strong>
        <span>Glissez les fichiers ici ou cliquez pour les choisir</span>
        <span>'.($append?'':'PDF, CSV, OFX · ').'Justificatifs en PDF, JPEG, PNG ou ZIP</span>
        <input type="file" multiple id="pieces" aria-label="Ajouter des fichiers" accept=".zip,.pdf,.png,.jpg,.jpeg'.($append?'':',.csv,.ofx').'"></label>
        <div id="raSource">'.raConnectorUI().'</div>
        <input type="hidden" name="sources">
        <label id="raMonth"  hidden>Mois du relevé <input type="month" name="month"></label>
        </section><section><h3>'.($append?'Fichiers du relevé':'Fichiers à analyser').' <span id="raTotal" data-count="'.count($s['docs']??[]).'"  role="status"></span></h3>
        <div id="raStatementName" role="status"></div><div id="raFileError" role="alert"></div>
        '.($append?raAnalyzedFiles($s):'').'<ul id="raFileList"></ul></section></div>
        <input type="hidden" name="pdfdata"><input type="hidden" name="analyse" value="1">
        <input type="hidden" name="docdata"><div class="ra-bottom"><small>Le relevé PDF original, les justificatifs et les données extraites sont conservés dans Dolibarr.</small><button type="submit" aria-describedby="raWhy" class="button" disabled>'.($append?'Analyser les nouvelles pièces':'Créer et analyser').'</button></div><div id="raWhy" role="status"></div><output></output>
        </form><script type="module" src="'.raH(dol_buildpath('/rapproassist/js/read.js',1)).'?v=0230multi"></script>';
}
