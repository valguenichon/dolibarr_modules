<?php
// Only selected receipts and the statement are published. Never infer success from the name.
function raNeedsPublish($s){
    if(empty($s['statementHash'])&&!raSelected($s)) return false;
    require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
    return !raVerifiedCopies($s);
}

function raCloseMonth($dir,$s,$post){
    global $user;
    if(!$s||!$user->hasRight('banque','modifier')||($post['closeMonth']??'')!=='1'||
        ($post['confirmClose']??'')!==raKey($s)||!is_string($post['token']??null)||empty($post['token'])||
        !hash_equals(currentToken(),$post['token'])||!hash_equals($s['nonce'],$post['nonce']??'')||
        array_intersect(['analyse','saveDraft','publish','deleteDraft','restorePdf','simulate','confirmBank','autosave'],array_keys($post))||
        !raFinished($s)) throw new RuntimeException('Clôture refusée. Rouvrez le relevé terminé.');
    if(raReview($s,$post)!==($s['choices']??array_fill(0,count($s['rows']),''))||raAdditional($s,$post,$s['choices']??[])!==($s['additional']??[])||raNeedsPublish($s))
        throw new RuntimeException('Enregistrez les choix et joignez les documents sélectionnés avant de clore le relevé.');
    return raRemoveWorkFiles($dir,$s);
}

function raShowFinished($s,$name,$matches,$modes){
    global $db,$user;
    $num=raName($s);
    $pending=raNeedsPublish($s);
    $url=dol_buildpath('/compta/bank/account_statement_document.php',1).'?account='.(int)$s['id'].'&num='.rawurlencode($num);
    echo '<form method="post" action="index.php" id="raChoices" data-finished="1" autocomplete="off">';
    foreach(['draft'=>raKey($s),'token'=>newToken(),'nonce'=>$s['nonce'],'batchKey'=>$s['batchKey'],'statementNo'=>$num,'confirmClose'=>''] as $k=>$v)
        echo '<input type="hidden" name="'.$k.'" value="'.raH($v).'">';
    raAdditionalInput($s);
    echo '<div class="ra-meta"><h3>'.raH($name.' · '.$s['month'].' · Relevé '.$num).'</h3><a href="'.raH($url).'">Documents du relevé Dolibarr ↗</a></div>';
    if(!empty($s['summary'])){
        echo '<div class="ra-summary">';
        foreach(['Solde initial du PDF','Débits','Crédits','Solde final du PDF'] as $i=>$text)
            echo '<div>'.$text.'<strong>'.raMoney($s['summary'][$i]).'</strong></div>';
        echo '</div>';
        // Dolibarr 22, compta/bank/releve.php uses the statement number for its opening balance.
        $prev=raQuery("SELECT SUM(amount) AS opening FROM ".MAIN_DB_PREFIX."bank WHERE fk_account=".(int)$s['id']." AND num_releve <> '' AND num_releve < '".$db->escape($num)."'");
        $opening=(int)round(100*($prev[0]->opening??0));
        $gap=$opening-$s['summary'][0];
        if($gap) echo '<p class="ra-alert">Écart de solde initial · Dolibarr '.raMoney($opening).' · PDF '.raMoney($s['summary'][0]).' · Écart '.raMoney($gap).'. Vérifiez les relevés précédents et leur numérotation.</p>';
    }
    echo '<div class="ra-tools"><select aria-label="Filtrer les opérations" id="raFilter"><option value="">Toutes les opérations</option><option value="missing">Pièce manquante</option><option value="pending">À examiner</option><option value="linked">Pièce choisie</option></select>
    <input type="search" id="raSearch" aria-label="Rechercher" placeholder="Libellé, date, montant…"><span id="raCount"></span><span id="raSave" role="status">Relevé terminé</span><button hidden id="raRetry" type="button">Réessayer</button></div>
    <div class="ra-scroll"><table><thead><tr><th>Date</th><th>Montant</th><th>Libellé</th><th>Mode et catégorie</th><th>Justificatif</th><th>Dolibarr</th></tr></thead><tbody>';
    foreach($s['rows'] as $i=>[$date,$label,$amount]){
        $found=array_values(array_filter($matches[$i],fn($b)=>$b->rappro&&(string)$b->num_releve===$num));
        $line=count($found)===1?$found[0]:null;
        $choice=$s['choices'][$i]??'';
        echo '<tr id="ra-line-'.($i+1).'" data-entry><td>'.date('d/m/Y',strtotime($date)).'</td><td class="ra-money">'.raMoney($amount).'</td><td>'.raH($line->label??$label).'</td><td>'.raH($line?($modes[$line->fk_type]??$line->fk_type):'—').'<small>'.raH(implode(', ',$s['knownCats'][$i]??[])).'</small></td><td>';
        echo '<select data-ra-piece data-initial="'.raH($choice).'" name="piece['.$i.']" aria-label="Pièce ligne '.($i+1).'">';
        $options=[''=>'À examiner','missing'=>'Pièce manquante','exempt'=>'Non requise'];
        foreach($s['docs'] as $j=>$doc) $options['doc'.$j]=$doc[0];
        foreach($options as $v=>$text) echo '<option value="'.raH($v).'"'.($choice===$v?' selected':'').'>'.raH($text).'</option>';
        echo '</select><small data-share></small></td><td>'.($line?'#'.(int)$line->rowid.' · ':'').'Rapprochée</td></tr>';
    }
    echo '</tbody></table></div><div class="ra-meta"><span id="raAttachments" role="status"></span>';
    if($user->hasRight('banque','modifier')){
        echo '<button class="button" type="submit" name="publish" value="1"'.($pending?'':' hidden').'>Joindre les documents au relevé Dolibarr</button>
        <button class="button" type="submit" name="closeMonth" value="1"'.($pending?' disabled':'').'>Clore le relevé</button>';
    }
    echo '</div></form><script type="module" src="'.raH(dol_buildpath('/rapproassist/js/labels.js',1)).'?v=0230multi"></script>';
}
