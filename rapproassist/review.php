<?php
function raMoney($amount){
    return number_format($amount/100,2,',',' ').' €';
}
function raSaveReview($s,$plan,$post,$modes,$categories){
    raApplyReceipts($s,$post);
    $s['draft']=raDraft($s,$plan,$post,$modes);
    $s['number']=trim($post['statementNo']??'');
    if(!preg_match('~^[A-Za-z0-9_./-]{0,30}$~D',$s['number'])) throw new RuntimeException('Numéro de relevé incorrect.');
    foreach($plan as $i=>$_){
        $cat=$post['category'][$i]??'';
        if(!is_string($cat)||!ctype_digit($cat)||!isset($categories[(int)$cat])) throw new RuntimeException('Catégorie indisponible, ligne '.($i+1));
        if((int)$cat) unset($s['clearedCategories'][$i]);
        elseif(isset($post['clearedCategory'][$i])) $s['clearedCategories'][$i]=true;
        $s['categories'][$i]=(int)$cat;
        $value=$post['decision'][$i]??null;
        if(!in_array($value,['','match','both','create'],true)) throw new RuntimeException('Décision absente ou inconnue, ligne '.($i+1));
        $s['decisions'][$i]=$value;
    }
    return $s;
}
function raDefaultPiece($hints){
    if(!$hints) return 'missing';
    $best=[];
    $score=0;
    foreach($hints as $j=>$hint){
        $rank=str_starts_with($hint,'Montant et ')?3:($hint==='Montant'?2:1);
        if($rank>$score){$best=[];$score=$rank;}
        if($rank===$score) $best[]=$j;
    }
    return count($best)===1?'doc'.$best[0]:'';
}
function raAnalyzedFiles($s){
    $name=$s['statementFile']??('Relevé '.raName($s));
    $original=!empty($s['statementHash'])?'<button type="button" data-preview="statement" aria-label="Voir le relevé original">Voir</button>':'';
    $html='<ul id="raAnalyzed"><li><span>'.raH($name).'</span><small>Local</small><i>'.(!empty($s['statementHash'])?'PDF original':(!empty($s['summary'])?'Relevé attendu':'Relevé')).'</i>'.$original.'</li>';
    foreach($s['docs'] as $j=>$doc){
        $origin=$s['files'][$j]['origin']??'Local';
        $html.='<li><span>'.raH($doc[0]).'<small data-doc="doc'.$j.'"></small></span><small>'.raH($origin==='Drive'?'Google Drive':$origin).' · '.raH($doc[2]??'').'</small><i>Analysé</i><button type="button" data-preview="doc'.$j.'" aria-label="Voir '.raH($doc[0]).'">Voir</button></li>';
    }
    $html.='</ul>';
    if(!empty($s['summary'])&&empty($s['statementHash'])){
        $html.='<p id="raOriginal" data-name="'.raH($s['statementFile']??'').'" data-candidates="'.raH(json_encode(empty($s['lostOriginal'])?raStoredCandidates($s):[])).'"
            data-month="'.raH($s['month']).'" data-opening="'.(int)$s['summary'][0].'" data-closing="'.(int)$s['summary'][3].'"
            style="color:#994600" role="status">Relevé original manquant</p>';
    }
    return $html;
}
function raShowReview($s,$plan,$modes,$name,$number,$bank,$matches,$uses,$categories){
    $month=$s['month'];
    $current=count(array_filter($bank,fn($b)=>substr($b->dateo,0,7)===$month));
    $found=count(array_filter($matches));
    $pdf=!empty($s['summary']);
    if($pdf){
        $end=($s['statementDate']??'')?:date('Y-m-t',strtotime($month.'-01'));
        $number=str_replace('-','',$end);
    }
    $number=$s['number']??($number!==''?$number:($s['ref']??''));
    echo '<form method="post" action="index.php" id="raChoices">';
    foreach(['draft'=>raKey($s),'token'=>newToken(),'nonce'=>$s['nonce'],'batchKey'=>$s['batchKey']] as $k=>$v) echo '<input type="hidden" name="'.$k.'" value="'.raH($v).'">';
    raAdditionalInput($s);
    echo '<h3>'.raH($name).' · '.$month.' · '.count($plan).' opérations</h3>';
    echo '<div class="ra-meta">';
    echo '<label>Nom du relevé Dolibarr <input name="statementNo" size="12" maxlength="30" value="'.raH($number).'"></label> ';
    if($pdf&&empty($s['statementDate'])) echo 'Date d’arrêté inconnue · fin du mois proposée, à vérifier. ';
    echo '<span>'.($found?$found.' opération(s) avec correspondance possible':'Aucune correspondance').' à ± 7 jours</span></div>';
    echo '<div class="ra-summary">';
    $stats=$pdf?array_combine(['Solde initial','Débits','Crédits','Solde final'],$s['summary']):['Variation'=>array_sum(array_column($plan,'amount'))];
    foreach($stats as $title=>$value){
        echo '<div><span class="ra-stat-label">'.$title.'</span><strong class="ra-price">'.raMoney($value).'</strong>';
        if($title===array_key_first($stats))raBalanceBadge($s['continuity']??null);
        echo '</div>';
    }
    echo '<div>Écritures du mois<strong>'.$current.' dans Dolibarr</strong></div></div>';
    $warning=trim(str_replace(['Total des crédits de 0,00 € déduit des soldes et du total opposé.', 'Total des débits de 0,00 € déduit des soldes et du total opposé.'],'',$s['warning']??''));
    if($warning!=='') echo '<p class="warning">'.raH($warning).'</p>';
    if(!$pdf) echo '<p class="warning">Export de secours · Soldes non contrôlés</p>';
    echo '<div class="ra-checks" role="group" aria-label="Suivi du relevé entier. Cliquer pour filtrer les lignes.">';
    foreach(['uncategorized'=>'Sans catégorie','missing'=>'Pièce manquante','pending'=>'Pièce à examiner','exempt'=>'Pièce non requise'] as $key=>$label){
        echo '<button type="button" data-check-filter="'.$key.'" aria-pressed="false" aria-controls="raFilter" title="Filtrer les lignes · '.$label.'">'.$label.'<strong>–</strong></button>';
    }
    echo '</div>';
    if(count($categories)===1) echo '<p class="warning">Aucune catégorie bancaire disponible. Créez par exemple « Loyers et charges locatives » et « Téléphone et Internet », puis rechargez le brouillon enregistré.</p>';
    echo '<div class="ra-tools"><select aria-label="Filtrer les opérations" id="raFilter"><option value="">Toutes les opérations</option><option value="uncategorized">Sans catégorie</option><option value="pending">Pièce à examiner</option><option value="missing">Pièce manquante</option><option value="linked">Pièce choisie</option><option value="exempt">Pièce non requise</option><option value="repeat">Montant répété</option><option value="match">Avec candidat</option><option value="new">Sans candidat</option></select>
    <input type="search" placeholder="Libellé, date, montant…" aria-label="Rechercher" id="raSearch">
    <span role="status" id="raCount"></span>
    <span id="raSave" role="status">Brouillon enregistré</span><button hidden id="raRetry" type="button">Réessayer</button></div>';
    echo '<div class="ra-scroll"><table><thead><tr><th>Date</th><th>Montant</th><th>Libellé proposé</th><th>Mode et catégorie</th><th>Justificatif</th><th>Dolibarr</th><th>Décision prévue</th></tr></thead><tbody>';
    foreach($plan as $i=>$op){
        $n=$i+1;
        $matchesHere=$matches[$i];
        $candidate=$matchesHere[0]??null;
        $unique=$candidate&&count($matchesHere)===1&&$uses[$candidate->rowid]===1;
        $repeat=$op['repeat'];
        $original=$op['label'];

        $advice=$candidate||empty($s['history'])?[]:raAdvice($s['history'],$original,$op['amount']);
        $fresh=!isset($s['draft'][$i]);
        $learned=$offers=$titles=$levels=[];
        $exemption=$advice['exempt'][1]??0;
        $hints=raSuggestions($s['rows'][$i],$s['docs']);
        $choice=$s['choices'][$i]??null;
        // Earlier drafts stored the untouched placeholder as an empty string.
        if($choice===null||($choice===''&&empty($s['explicitChoices']))) $choice=raDefaultPiece($hints);
        if($fresh&&$exemption===3&&!$hints&&$choice==='missing'&&!isset($s['choices'][$i])){
            $choice='exempt';
            $learned[]='dispense explicite';
        }
        $piece=match($choice){
            ''=>'À examiner','missing'=>'Pièce manquante','exempt'=>'Non requise',
            default=>$s['docs'][(int)substr($choice,3)][0]??'À vérifier'
        };
        [$suggested]=raCaption($original,str_starts_with($choice,'doc')?$piece:'');
        $op['label']=$suggested;
        $op=($s['draft'][$i]??[])+$op;
        $recurring=false;
        foreach(['label','mode','category'] as $field){
            if(!isset($advice[$field]))continue;
            [$value,$level]=$advice[$field];
            if($field==='label'){
                if(!$fresh||$suggested!==raCaption($original)[0]||$value===$suggested||
                    !is_string($value)||preg_match('/\b(?:r[eé]f(?:[eé]rence)?\.?|mandat|facture|n[°º])\s*[:#-]?\s*(?=[a-z0-9_-]*\d)[a-z0-9_-]{4,}$/iu',$value)||!preg_match('/^[^<>\x00-\x1F]{1,200}$/uD',$value)||
                    preg_match('/\b(?:remb\w*|achat)\b|\d{2}[.\/-]\d{2}/iu',$value)||
                    preg_match('/\bremb/iu',$suggested))continue;
                $title=$value;
            }elseif($field==='mode'){
                if(!$fresh||$op['mode']!==''||$value==='CHQ'||!isset($modes[$value]))continue;
                $title=$modes[$value];
            }else{
                if(!empty($s['categories'][$i])||!empty($s['clearedCategories'][$i])||!isset($categories[$value]))continue;
                $title=$categories[$value];
                $recurring=$fresh&&$level===3;
            }
            if($field!=='category'&&$level===3){
                $op[$field]=$value;
                $learned[]=$field==='label'?'libellé':'mode';
            }else{
                $offers[$field]=$value;
                $titles[$field]=$title;
                $levels[$field]=$level;
            }
        }
        echo '<tr data-entry data-recurring="'.(int)$recurring.'" data-match="'.(int)(bool)$candidate.'" data-repeat="'.(int)$repeat.'"><td><strong>'.date('d/m/Y',strtotime($op['date'])).'</strong><small>Ligne '.$n.'</small></td>';
        echo '<td class="ra-money '.($op['amount']<0?'ra-out':'ra-in').'">'.raMoney($op['amount']).'</td>';
        echo '<td><input aria-label="Libellé ligne '.$n.'" type="text" maxlength="200" name="caption['.$i.']" value="'.raH($op['label']).'">';
        echo '<small>Relevé · '.raH($original).'</small><button type="button" data-ra-use hidden>Appliquer la proposition</button>';
        if($learned)echo '<small data-learned>Historique · '.implode(' et ',$learned).'</small>';
        raHistoryButton($offers,$titles,$levels);
        echo '</td><td><select data-pay aria-label="Mode ligne '.$n.'" name="pay['.$i.']"><option value="">Choisir</option>';
        foreach($modes as $code=>$title) echo '<option value="'.$code.'"'.($op['mode']===$code?' selected':'').'>'.$title.'</option>';
        echo '</select><small data-vir>Vérifier le bénéficiaire</small><label data-check>N° chèque <input size="10" maxlength="20" name="cheque['.$i.']" value="'.raH($op['check']).'"></label>';
        echo '<select data-category data-cleared="'.(int)!empty($s['clearedCategories'][$i]).'" autocomplete="off" aria-required="true" aria-label="Catégorie ligne '.$n.'" name="category['.$i.']">';
        foreach($categories as $cat=>$text) echo '<option value="'.$cat.'"'.(($s['categories'][$i]??0)===$cat?' selected':'').'>'.raH($text).'</option>';
        echo '</select><button type="button" data-suggest hidden></button></td><td>';
        $opts=[''=>'À examiner','missing'=>'Pièce manquante','exempt'=>'Non requise'];
        foreach($hints+$s['docs'] as $j=>$_) $opts['doc'.$j]=$s['docs'][$j][0];
        echo '<select autocomplete="off" data-ra-piece data-initial="'.raH($choice).'"  aria-label="Pièce ligne '.($i+1).'" name="piece['.$i.']">';
        foreach($opts as $value=>$caption){
            $isDoc=str_starts_with($value,'doc');
            [$proposal]=raCaption($original,$isDoc?$caption:'');
            echo '<option data-label="'.raH($proposal).'" value="'.$value.'"'.($value===$choice?' selected':'').'>'.raH($caption).'</option>';
        }
        echo '</select>';
        if($exemption&&$choice==='missing'&&!$hints){
            echo '<button type="button" data-exemption>Historique · Non requise — Appliquer</button>';
        }
        echo '<small data-share></small></td><td>';
        if(!$candidate) echo 'Aucun candidat';
        foreach($matchesHere as $b){
            echo '<small>#'.(int)$b->rowid.' · '.raH(substr($b->dateo,0,10).' '.$b->label).($b->rappro?' · Rapprochée '.raH($b->num_releve):'').'</small>';
        }
        if(!empty($s['knownCats'][$i])) echo '<small>Catégories actuelles · '.raH(implode(', ',$s['knownCats'][$i])).'</small>';
        if($repeat) echo '<small class="ra-alert">Montant répété</small>';
        if($candidate&&!$unique) echo '<small class="ra-alert">Correspondance ambiguë</small>';
        echo '</td><td>';
        $options=[];
        if(!$candidate) $options=['create'=>'Créer','both'=>'Créer et rapprocher'];
        elseif($unique&&!$candidate->rappro){
            $options=['match'=>'Rapprocher'];
            echo '<input type="hidden" name="target['.$i.']" value="'.(int)$candidate->rowid.'">';
        }
        if($options){
            echo '<select data-action aria-label="Décision ligne '.$n.'" name="decision['.$i.']"><option value="">À décider</option>';
            foreach($options as $k=>$v) echo '<option value="'.$k.'"'.(($s['decisions'][$i]??'')===$k?' selected':'').'>'.$v.'</option>';
            echo '</select>';
        }else echo '<input type="hidden" name="decision['.$i.']" value="">'.($unique?'Déjà rapprochée':'Contrôle manuel');
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo '<div class="ra-preview-bar">';
    if(!$found) echo '<div class="ra-month-actions" role="group" aria-label="Décision pour tout le mois"><span>Décision pour tout le mois</span> <button type="button" data-all="create">Créer</button> <button type="button" data-all="both">Créer et rapprocher</button> <button type="button" data-all="">Effacer les décisions</button> <small>Brouillon uniquement</small></div>';
    echo '<button type="button" id="raPreview" title="Tout le mois · Vérifier avant de confirmer">Simuler la validation bancaire</button></div>';
    echo '<small class="ra-simulation-note">La simulation est sans effet bancaire. Seule la confirmation finale modifie le compte. Chaque ligne doit avoir une catégorie avant toute validation bancaire.</small>';
    echo '</form><script type="module" src="'.raH(dol_buildpath('/rapproassist/js/labels.js',1)).'?v=0242"></script>';
}
