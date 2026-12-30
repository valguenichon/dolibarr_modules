<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\{Api, Configuration, Picker, Web};

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_DDC_PICKER'] ?? '') !== '1'
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
    http_response_code(403);
    exit;
}
define('DDC_PAGE', 'picker');
require __DIR__.'/../bootstrap.inc.php';
require_once __DIR__.'/../class/Picker.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
header('Cache-Control: no-store, private');
header_remove('Access-Control-Allow-Origin');

try {
    if (isset($_POST['ddc_request'])) {
        require_once __DIR__.'/../class/Api.php';
        Api::request(Web::post('ddc_request'));
    }
    $vault = Web::vault();
    $settings = Picker::settings($vault, new Configuration($db, (int) $conf->entity));
    // Only the short-lived bearer and restricted browser key may reach the picker.
    $access = Web::connection($vault)->accessToken(Web::post('renew') === '1');
    $reply = $settings + ['access' => $access];
} catch (Throwable $e) {
    http_response_code(409);
    $reply = ['error' => $langs->transnoentitiesnoconv(Web::message($e))];
}
echo json_encode($reply + ['csrf' => newToken()], JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG);
exit;
