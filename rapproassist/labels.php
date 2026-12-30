<?php
// Suggestions only. The bank line remains the source for amounts, dates and modes.
function raCaption($bank,$filename=''){
    $refundPattern='/\b(?:remb(?:oursements?)?|rembours[ée]e?)\b\.?/iu';
    $refund=(bool)preg_match($refundPattern,$bank);
    $tail='';
    if($refund){
        [$before,$after]=preg_split($refundPattern,$bank,2);
        $before=trim($before," -");
        if($before!==''&&!preg_match('/^(?:VIR(?:EMENT)?(?: INSTANTAN[ÉE])?(?: [AÀ]| POUR| DE)?|CB|ACHAT CB)$/iu',$before)){
            $bank=$before;
            $tail=trim(preg_replace('/\s+/u',' ',$after)," -");
            if(preg_match('/^frais\s+(?:km|kilom[ée]triques?)\b(.*)$/iu',$tail,$m)){
                $tail='frais kilométriques'.($m[1]!==''?' '.ucfirst(strtolower(trim($m[1]))):'');
            }
        }
    }
    $party=trim(preg_replace('/\s+/u',' ',preg_replace($refundPattern,' ',$bank)));
    $party=preg_replace('/^(?:(?:ACHAT|PAIEMENT)\s+)?(?:PAR\s+)?(?:CB|CARTE)\s+|^(?:ACHAT|PAIEMENT)\s+|^(?:VIREMENT|VIR)(?:\s+INSTANTAN[ÉE])?(?:\s+(?:POUR|[AÀ]|DE))?(?:\s+|$)|^(?:PR[ÉE]L[ÈE]VEMENT|PRLV)(?:\s+SEPA)?(?:\s+DE)?\s+/iu','',$party);
    $party=trim(preg_replace('/\s+\d{2}[.\/-]\d{2}[.\/-](?:\d{2}|\d{4})$/','',$party)," -");
    $party=preg_replace('/^(?:PPG[.*]|SUMUP\s*\*)\s*/i','',$party);
    $reason='';
    $possible=false;
    $stem=pathinfo($filename,PATHINFO_FILENAME);
    if(preg_match('/^(?:20\d{2}[-_]?\d{2}[-_]?\d{2}[-_ ]+)?(.+)[-_]([^\-_]+)$/uD',$stem,$m)){
        $topic=trim($m[1]); $vendor=trim($m[2]);
        if(preg_match('/^\p{L}[\p{L}0-9 &’\'.]{1,60}$/uD',$vendor)
           &&preg_match('/^[\p{L}][\p{L} _’\'-]{1,80}$/uD',$topic)
           &&!preg_match('/^(?:facture|ticket|reçu|justificatif|scan|document)\b/iu',$topic)){
            $refund=$refund||preg_match($refundPattern,$topic);
            $topic=preg_replace($refundPattern,' ',$topic);
            $topic=trim(preg_replace('/\bachats?\b/iu',' ',str_replace('_',' ',$topic))," -");
            $topic=preg_replace('/(\p{Ll})(\p{Lu})/u','$1 $2',$topic);
            $topic=preg_replace('/\s+/u',' ',$topic);
            $possible=(bool)preg_match('/^frais\s*(?:km|kilom[ée]triques?)$/iu',$topic);
            $reason=$possible?'frais kilométriques':str_ireplace(['mange debout','location camion'],['mange-debout','location de camion'],$topic);
            if($party===''||preg_match('/^(?:SITE MARCHAND|CH[EÈ]QUE\b.*|CHQ\b.*)$/iu',$party)||strcasecmp($party,$vendor)===0){
                $party=strtolower($vendor)===$vendor?strtoupper($vendor):$vendor;
            }
        }
    }
    if($party==='') $party=trim(preg_replace($refundPattern,'',$bank));
    if($tail!=='') $reason=$tail;
    $reason=$refund?'remb. '.$reason:ucfirst($reason);
    $label=trim($party.($reason!==''?' - '.$reason:''));
    return [$label!==''?$label:$bank,$possible&&!$refund];
}
