<?php
// SPDX-License-Identifier: GPL-3.0-or-later
define('NOTOKENRENEWAL', 1);
$res = 0;
if (!$res && file_exists(__DIR__.'/../main.inc.php')) $res = @include __DIR__.'/../main.inc.php';
if (!$res && file_exists(__DIR__.'/../../main.inc.php')) $res = @include __DIR__.'/../../main.inc.php';
if (!$res && file_exists(__DIR__.'/../../../main.inc.php')) $res = @include __DIR__.'/../../../main.inc.php';
if (!$res) die('Impossible de charger Dolibarr.');

if (!empty($user->socid) || !isModEnabled('bankbulkcategory') || !isModEnabled('bank') || !isModEnabled('category')
    || !$user->hasRight('banque', 'modifier') || !$user->hasRight('categorie', 'lire')) {
    accessforbidden();
}


require_once __DIR__.'/categories.lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    if ($_SERVER['REQUEST_METHOD']==='GET') {
        $raw = $_GET['lines'] ?? '';
        if (!is_string($raw) || !preg_match('/^[1-9][0-9]{0,9}(,[1-9][0-9]{0,9}){0,99}$/D',$raw)) throw new RuntimeException('Liste invalide.');
        $result = bcb_snapshot($db,array_unique(array_map('intval',explode(',',$raw))));
    } else {
        $token = $_POST['token'] ?? '';
        if ($_SERVER['REQUEST_METHOD']!=='POST' || !is_string($token) || !$token || !hash_equals(currentToken(),$token)) {
            throw new RuntimeException('Session expirée. Actualisez la page.');
        }
        $id = (int)GETPOSTINT('line');
        if ($id<=0 || !is_string($_POST['items']??null) || strlen($_POST['items'])>65536) throw new RuntimeException('Saisie invalide.');
        $detail = null;
        if (isset($_POST['vat'])) {
            if (!is_string($_POST['vat']) || strlen($_POST['vat'])>32768 || !is_array($detail=json_decode($_POST['vat'],true))) {
                throw new RuntimeException('Détail HT invalide.');
            }
        }
        $result = ['row'=>bcb_write_split($db,$id,$_POST['version']??'',json_decode($_POST['items'],true),
            $user->id,($_POST['confirmed']??'')==='1',$detail)];
    }
    echo json_encode($result+['token'=>newToken()], JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    http_response_code(409);
    echo json_encode(['error'=>get_class($e)==='RuntimeException'?$e->getMessage():'Enregistrement impossible. Actualisez la liste.']);
}
$db->close();
