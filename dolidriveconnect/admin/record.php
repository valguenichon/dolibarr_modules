<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\{Web, Wizard};
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_DDC_TEST'] ?? '') !== '1'
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
    http_response_code(403);
    exit;
}
define('DDC_PAGE', 'admin');
require __DIR__.'/../bootstrap.inc.php';
require_once __DIR__.'/../class/Wizard.php';
header('Content-Type: application/json; charset=utf-8');
header('Cross-Origin-Resource-Policy: same-origin');
header_remove('Access-Control-Allow-Origin');
try {
    $test = Web::post('test');
    if (!in_array($test, ['picker','demo'], true)) throw new RuntimeException();
    $wizard = new Wizard($db, (int) $conf->entity, (int) $user->id, Web::addresses());
    $wizard->record($test, Web::post('ok') === '1', Web::post('ref'), Web::vault());
} catch (Throwable $e) {
    http_response_code(409);
}
echo json_encode(['csrf'=>newToken()]);
exit;
