<?php
// SPDX-License-Identifier: GPL-3.0-or-later
if (!defined('DOL_DOCUMENT_ROOT')) exit;
require_once __DIR__.'/vat.lib.php';

// Shared v1 contract: one signed integer per category. No row = native allocation.
function bcb_install_splits($db)
{
    $table = MAIN_DB_PREFIX.'bank_category_split';
    $engine = in_array($db->type, ['mysql','mysqli'], true) ? ' ENGINE=InnoDB' : '';
    return $db->query("CREATE TABLE IF NOT EXISTS $table (
        lineid integer NOT NULL, fk_categ integer NOT NULL, entity integer NOT NULL,
        fk_account integer NOT NULL, cents bigint NOT NULL, revision varchar(32) NOT NULL,
        fk_user integer NOT NULL, date_update timestamp NOT NULL,
        PRIMARY KEY (lineid, fk_categ))".$engine)
        && $db->query("SELECT lineid,fk_categ,entity,fk_account,cents,revision,fk_user,date_update FROM $table WHERE 1=0")
        && bcb_install_vat($db,$engine);
}

function bcb_query($db, $sql)
{
    $res = $db->query($sql);
    if (!$res) throw new RuntimeException('Erreur de stockage. Vérifiez l’activation du module 0.5.1.');
    return $res;
}

function bcb_splits($db, $ids, $lock = false)
{
    if (!$ids) return [];
    $sql = 'SELECT lineid,fk_categ,entity,fk_account,cents,revision FROM '.MAIN_DB_PREFIX.'bank_category_split'
        .' WHERE lineid IN ('.implode(',', array_map('intval', $ids)).') ORDER BY lineid,fk_categ'.($lock ? ' FOR UPDATE' : '');
    $res = bcb_query($db, $sql);
    $out = [];
    while ($r = $db->fetch_object($res)) {
        $out[(int)$r->lineid][(int)$r->fk_categ] = [(int)$r->cents,(int)$r->entity,(int)$r->fk_account,$r->revision];
    }
    return $out;
}

function bcb_cents($amount)
{
    if (!preg_match('/^(-?)([0-9]{1,12})(?:\.([0-9]{1,2})0*)?$/D', (string)$amount, $m)) {
        throw new RuntimeException('Montant non représentable en centimes.');
    }
    return ($m[1] === '-' ? -1 : 1) * ((int)$m[2]*100 + (int)str_pad($m[3] ?? '', 2, '0'));
}

// Same predicate for the count, pagination and the list. Never filter after pagination.
function bcb_views()
{
    return ['review'=>'À vérifier','missing'=>'Catégories introuvables','none'=>'Sans catégorie','multiple'=>'Catégories multiples sans ventilation','complete'=>'Ventilations complètes','invalid'=>'Ventilations incohérentes'];
}

function bcb_filter($view)
{
    $p = MAIN_DB_PREFIX;
    $s = " FROM {$p}bank_category_split s WHERE s.lineid=b.rowid";
    $c = " FROM {$p}category_bankline cb WHERE cb.lineid=b.rowid";
    $has = "EXISTS (SELECT 1$s)";
    // An orphan has no target at all. An existing target outside the allowed scope stays protected.
    $missing = "EXISTS (SELECT 1$c AND NOT EXISTS (SELECT 1 FROM {$p}categorie t WHERE t.rowid=cb.fk_categ))";
    if ($view === 'missing') return $missing;
    $restricted = "EXISTS (SELECT 1$c AND EXISTS (SELECT 1 FROM {$p}categorie t WHERE t.rowid=cb.fk_categ
        AND (t.type<>8 OR t.entity NOT IN (".getEntity('category')."))))";
    if ($view === 'protected') return "($has OR $restricted OR EXISTS (SELECT 1 FROM {$p}bank_category_vat v WHERE v.lineid=b.rowid))";
    if ($view === 'review') {
        return "((NOT $has AND ((SELECT COUNT(DISTINCT cb.fk_categ)$c)<>1 OR $missing OR $restricted))
            OR (".bcb_filter('invalid')."))";
    }
    if ($view === 'none' || $view === 'multiple') {
        return "NOT $has AND (SELECT COUNT(DISTINCT cb.fk_categ)$c)".($view === 'multiple' ? '>1' : '=0');
    }
    $valid = "(ROUND(b.amount,2)=b.amount AND ROUND(b.amount*100)=(SELECT SUM(s.cents)$s)
        AND (SELECT COUNT(*)$s)=(SELECT COUNT(*)$c)
        AND NOT EXISTS (SELECT 1$s AND (s.entity<>ba.entity OR s.fk_account<>b.fk_account
        OR SIGN(s.cents)<>SIGN(b.amount) OR s.cents=0
        OR NOT EXISTS (SELECT 1$c AND cb.fk_categ=s.fk_categ)
        OR NOT EXISTS (SELECT 1 FROM {$p}categorie cat WHERE cat.rowid=s.fk_categ AND cat.type=8
            AND cat.entity IN (".getEntity('category').")))))";
    return $has.' AND '.($view === 'invalid' ? 'NOT ' : '').$valid;
}

function bcb_snapshot($db, $ids, $lock = false)
{
    $p = MAIN_DB_PREFIX;
    $res = bcb_query($db, "SELECT b.rowid,b.label,b.amount,b.dateo,b.fk_account,ba.entity,ba.currency_code
        FROM {$p}bank b INNER JOIN {$p}bank_account ba ON ba.rowid=b.fk_account
        WHERE ba.entity IN (".getEntity('bank_account').') AND b.rowid IN ('.implode(',',array_map('intval',$ids)).')
        ORDER BY b.rowid'.($lock ? ' FOR UPDATE' : ''));
    $lines = [];
    while ($r = $db->fetch_object($res)) $lines[(int)$r->rowid] = $r;
    if (count($lines) !== count($ids)) throw new RuntimeException('Écriture inaccessible ou supprimée.');
    $links = bcb_links($db, $ids, $lock);
    $splits = bcb_splits($db, $ids, $lock);
    $details = bcb_vat_details($db,$ids,$lock);
    $labels = bcb_categories($db, $lock);
    if ($links === false || $labels === false) throw new RuntimeException('Catégories indisponibles.');
    $absent = bcb_missing_ids($db,$links,$labels,$lock);
    $rows = [];
    foreach ($lines as $id=>$line) {
        $parts = $splits[$id] ?? [];
        $native = $links[$id];
        $missing = array_values(array_intersect($native,$absent));
        $restricted = array_diff($native,array_keys($labels),$missing);
        foreach (array_keys($parts) as $cat) {
            if (!isset($labels[$cat]) && !in_array($cat,$missing,true)) $restricted[] = $cat;
        }
        try {
            $total = bcb_cents($line->amount);
        } catch (RuntimeException $e) {
            // Keep the remaining lines on the page available.
            $total = 0;
        }
        $values = [];
        $invalid = false;
        foreach ($parts as $cat=>list($cents,$entity,$account)) {
            if ($entity !== (int)$line->entity) {
                $total = 0;
                $invalid = true;
                $values = [];
                break;
            }
            if ($account !== (int)$line->fk_account || !$cents || ($cents<0) !== ($total<0) || !isset($labels[$cat])) $invalid = true;
            if (isset($labels[$cat])) $values[$cat] = abs($cents);
        }
        if ($parts && (array_keys($parts) !== $native || array_sum($values) !== abs($total))) $invalid = true;
        $vat = null;
        $record = $details[$id] ?? null;
        if ($record) {
            try {
                [$gross,$decoded] = bcb_vat_compute(json_decode($record[1],true),$labels);
                if ($gross!==$values || array_unique(array_column($parts,3))!==[$record[0]]) $invalid = true;
                else $vat = $decoded;
            } catch (RuntimeException $e) {
                $invalid = true;
            }
        }
        $rows[$id] = ['vat'=>$vat,'id'=>$id,'label'=>$line->label,'date'=>dol_print_date($db->jdate($line->dateo),'day'),
            'currency'=>$line->currency_code ?: $GLOBALS['conf']->currency,'total'=>$total,
            'entity'=>(int)$line->entity,'account'=>(int)$line->fk_account,'native'=>$native,
            'parts'=>(object)$values,'saved'=>(bool)$parts,'invalid'=>$invalid,
            'missing'=>$missing,'restricted'=>(bool)$restricted,
            'blocked'=>(bool)$restricted || !$total || !$labels,
            'version'=>hash('sha256',serialize([$line,$native,$missing,$parts,$record,array_intersect_key($labels,array_flip(array_merge($native,array_keys($parts))))]))];
    }
    return ['rows'=>$rows,'labels'=>$labels];
}

function bcb_write_split($db, int $id, $version, $items, $author, $confirm, $detail = null)
{
    if ($id <= 0 || (int)$author <= 0) throw new RuntimeException('Écriture ou utilisateur invalide.');
    if (!$db->begin()) throw new RuntimeException('Impossible de démarrer la transaction.');
    try {
        $snap = bcb_snapshot($db, [$id], true);
        $row = $snap['rows'][$id];
        if ($row['blocked'] || $version !== $row['version']) throw new RuntimeException('Écriture ou ventilation modifiée ou inaccessible. Actualisez la page.');
        if (!is_array($items) || !$items || count($items)>count($snap['labels'])) throw new RuntimeException('Répartition invalide.');
        $data = [];
        foreach ($items as $item) {
            if (!is_array($item) || count($item)!==2 || !is_int($item[0]??null) || !is_int($item[1]??null)
                || !isset($snap['labels'][$item[0]]) || isset($data[$item[0]]) || $item[1]<=0 || $item[1]>abs($row['total'])) {
                throw new RuntimeException('Chaque catégorie doit être accessible, unique et avoir un montant positif.');
            }
            $data[$item[0]] = $item[1];
        }
        if (array_sum($data)!==abs($row['total'])) throw new RuntimeException('La répartition doit correspondre au montant exact.');
        ksort($data,SORT_NUMERIC);
        $vat = null;
        if ($detail!==null) {
            [$gross,$vat] = bcb_vat_compute($detail,$snap['labels']);
            if ($gross!==$data) throw new RuntimeException('Les totaux TTC ne correspondent pas au détail HT.');
        }
        $keep = $vat!==null || count($data)>1;
        $removed = array_diff($row['native'],array_keys($data));
        if (($removed || $row['invalid'] || ($row['saved'] && !$keep) || ($row['vat'] && !$vat)) && !$confirm) throw new RuntimeException('Confirmez le remplacement.');
        $p = MAIN_DB_PREFIX;
        if ($row['missing']) {
            bcb_query($db,"DELETE FROM {$p}category_bankline WHERE lineid=$id AND fk_categ IN (".implode(',',$row['missing']).")
                AND NOT EXISTS (SELECT 1 FROM {$p}categorie c WHERE c.rowid={$p}category_bankline.fk_categ)");
            $removed = array_diff($removed,$row['missing']);
        }
        if ($removed) bcb_query($db,"DELETE FROM {$p}category_bankline WHERE lineid=$id AND fk_categ IN (".implode(',',$removed).')');
        bcb_query($db,"DELETE FROM {$p}bank_category_split WHERE lineid=$id");
        bcb_query($db,"DELETE FROM {$p}bank_category_vat WHERE lineid=$id");
        $rev = bin2hex(random_bytes(16));
        foreach ($data as $cat=>$value) {
            if (!in_array($cat,$row['native'],true)) bcb_query($db,"INSERT INTO {$p}category_bankline (lineid,fk_categ) VALUES ($id,$cat)");
            if (!$keep) continue;
            $signed = $row['total']<0 ? -$value : $value;
            bcb_query($db,"INSERT INTO {$p}bank_category_split (lineid,fk_categ,entity,fk_account,cents,revision,fk_user,date_update)
                VALUES ($id,$cat,".$row['entity'].",".$row['account'].",$signed,'$rev',".(int)$author.",CURRENT_TIMESTAMP)");
        }
        if ($vat) {
            // Only validated integer arrays are serialized.
            $json = $db->escape(json_encode($vat,JSON_THROW_ON_ERROR));
            bcb_query($db,"INSERT INTO {$p}bank_category_vat (lineid,revision,detail) VALUES ($id,'$rev','$json')");
        }
        $after = bcb_snapshot($db,[$id],true)['rows'][$id];
        if ($after['native']!==array_keys($data) || $after['invalid'] || (array)$after['parts']!==($keep?$data:[]) || $after['vat']!==$vat) throw new RuntimeException('Contrôle final impossible.');
        if ($db->commit()<=0) throw new RuntimeException('Échec de l’enregistrement.');
        return $after;
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

function bcb_split_assets()
{
    $dir = dol_buildpath('/bankbulkcategory/',1);
    return '<link rel="stylesheet" href="'.dol_escape_htmltag($dir.'split.css?v=053').'">'
        .'<script defer nonce="'.dol_escape_htmltag(getNonce()).'" data-url="'.dol_escape_htmltag($dir.'split.php').'"'
        .' src="'.dol_escape_htmltag($dir.'js/split.js?v=053').'"></script>';
}
