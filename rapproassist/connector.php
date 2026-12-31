<?php
use DoliDriveConnect\Api;

function raConnectorState(): string {
    try {
        $path=dol_buildpath('/dolidriveconnect/class/Api.php',0);
        if(!isModEnabled('dolidriveconnect')){
            return is_readable($path)||is_readable(dol_buildpath('/dolidriveconnect/core/modules/modDoliDriveConnect.class.php',0))?'disabled':'absent';
        }
        if(!is_readable($path)) return 'incompatible';
        require_once $path;
        if(!class_exists(Api::class,false)||Api::VERSION!==1||!method_exists(Api::class,'isConfigured')||
            !is_callable([Api::class,'button'])||!is_callable([Api::class,'status'])) return 'incompatible';
        return Api::isConfigured()?'validated':'incomplete';
    } catch(Throwable $e){return 'unavailable';}
}

function raIniSize($key){
    $v=trim(ini_get($key));
    $size=(int)$v*match(strtolower(substr($v,-1))){'g'=>1073741824,'m'=>1048576,'k'=>1024,default=>1};
    return $size>0?$size:0;
}
function raLimits(){
    $post=raIniSize('post_max_size');
    return ['post'=>$post,'file'=>min(25000000,raIniSize('upload_max_filesize')?:25000000),
        'count'=>max(0,(int)ini_get('max_file_uploads'))];
}
function raConnectorUI(){
    if(!getDolGlobalInt('RAPPROASSIST_USE_DOLIDRIVE')||raConnectorState()!=='validated') return '';
    try{
        $state=Api::status();
        if(in_array($state,['unlinked','consent'],true)){
            $url=htmlspecialchars(dol_buildpath('/dolidriveconnect/oauth/account.php',1),ENT_QUOTES,'UTF-8');
            return '<a class="ra-connect" target="_blank" rel="noopener noreferrer" href="'.$url.'">'.
                ($state==='consent'?'Renouveler mon autorisation Google':'Connecter mon Google Drive').' ↗</a>';
        }
        if($state!=='ready') return '';
        $limits=raLimits();
        $total=min(104857600,$limits['post']?max(0,$limits['post']-65536):104857600);
        if(!$total||!$limits['count']) return '';
        $options=['label'=>'Rapproassist · Justificatifs','accept'=>['pdf','jpg','jpeg','png'],
            'maxFiles'=>min(100,$limits['count']),'maxFileBytes'=>min($limits['file'],$total),'maxTotalBytes'=>$total];
        $features=method_exists(Api::class,'supports');
        if($features&&Api::supports('directPicker')) $options['directPicker']=true;
        if($features&&Api::supports('progressive')) $options['progressive']=true;
        $button=Api::button('rapproassist',$options);
        if($button!==''&&$features&&Api::supports('dolidriveconnect:open')){
            return '<div data-ra-open-event'.(!empty($options['progressive'])?' data-ra-progressive':'').'>'.$button.'</div>';
        }
        return $button;
    }catch(Throwable $e){return '';}
}
function raCheckImport(){
    if(empty($_POST['token'])||!is_string($_POST['token'])||!hash_equals(currentToken(),$_POST['token']))
        throw new RuntimeException('Session expirée. Rouvrez Rapproassist avant de réessayer.');
    $limits=raLimits();
    $sizes=$_FILES['receipts']['size']??[];
    if(!is_array($sizes)) throw new RuntimeException('Lot de pièces invalide.');
    if(isset($_FILES['statement']['size'])) $sizes[]=$_FILES['statement']['size'];
    if(count($sizes)>$limits['count']||($limits['post']&&max(array_sum($sizes),(int)($_SERVER['CONTENT_LENGTH']??0))>$limits['post']))
        throw new RuntimeException('Envoi trop volumineux. Ajoutez les pièces en plusieurs lots.');
    foreach($sizes as $size) if(!is_int($size)||$size>$limits['file']) throw new RuntimeException('Fichier trop volumineux.');
}
