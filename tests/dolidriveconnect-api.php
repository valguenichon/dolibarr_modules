<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\{Api, Failure};
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../dolidriveconnect/class/Api.php';

$enabled = ['dolidriveconnect', 'example'];
function isModEnabled($name) { return in_array($name, $GLOBALS['enabled'], true); }
function check(bool $ok): void { if (!$ok) throw new RuntimeException('check failed'); }

$conf = (object) ['entity'=>1];
$user = (object) ['id'=>4, 'admin'=>true, 'socid'=>0];
$rules = ['label'=>'Factures', 'accept'=>['pdf','png','pdf'], 'maxFiles'=>3, 'maxTotalBytes'=>5000];
$options = Api::options($rules);
check(Api::VERSION === 1 && $options['accept'] === ['pdf','png'] && $options['maxFileBytes'] === 5000);
check(Api::supports('directPicker') && Api::supports('dolidriveconnect:open') && !Api::supports('unknown'));
check(!$options['directPicker'] && Api::options(['directPicker'=>true] + $rules)['directPicker']);
check(!Api::options(['directPicker'=>false] + $rules)['directPicker']);
check(Api::supports('progressive') && Api::supports('dolidriveconnect:file'));
check(!$options['progressive'] && Api::options(['progressive'=>true] + $rules)['progressive']);
foreach ([['progressive'=>null],['progressive'=>1],['progressive'=>'true'],['directPicker'=>'true'],['directPicker'=>null],['directPicker'=>1],['accept'=>[]],['accept'=>['exe']],['accept'=>['pdf',2]],['maxFiles'=>0],['maxFiles'=>101],
    ['maxTotalBytes'=>'5'],['maxTotalBytes'=>104857601],['maxFileBytes'=>26214401],['maxSize'=>3],
    ['label'=>'<script>'], ['label'=>'']] as $invalid) {
    try {
        Api::options($invalid + $rules);
        throw new RuntimeException('invalid options accepted');
    } catch (InvalidArgumentException $expected) {}
}
$ref = str_repeat('e',32);
$record = ['module'=>'example','user'=>4,'entity'=>1,'until'=>time()+60,'options'=>$options];
$_SESSION['ddc_requests'][$ref] = $record;
check(Api::request($ref) === $options);
foreach ([['user'=>5],['entity'=>2],['until'=>time()-1],['module'=>'other']] as $change) {
    $_SESSION['ddc_requests'][$ref] = $change + $record;
    try {
        Api::request($ref);
        throw new RuntimeException('invalid request accepted');
    } catch (Failure $expected) {}
}
$user->socid = 7;
check(Api::status()==='denied');
$enabled = ['example'];
check(Api::status()==='disabled' && Api::button('example',$rules)==='');
echo "API restrictions and session checks passed\n";
