<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\Web;

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit;
}
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
// Keep the authorization response out of Dolibarr's login redirects and application logs.
$ddcResponse = array_intersect_key($_GET, array_flip(['state', 'code', 'error']));
$_GET = $_REQUEST = [];
$_SERVER['QUERY_STRING'] = '';
$_SERVER['REQUEST_URI'] = explode('?', $_SERVER['REQUEST_URI'])[0];
define('DDC_PAGE', 'callback');
require __DIR__.'/../bootstrap.inc.php';

try {
    Web::connection(Web::vault())->finish($_SESSION, $ddcResponse);
    Web::redirect('oauth/account.php', 'DdcConnected');
} catch (Throwable $e) {
    Web::redirect('oauth/account.php', Web::message($e), true);
}
