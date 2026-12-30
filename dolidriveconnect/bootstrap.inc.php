<?php
// SPDX-License-Identifier: GPL-3.0-or-later
if (!defined('DDC_PAGE')) {
    http_response_code(403);
    exit;
}
define('CSRFCHECK_WITH_TOKEN', 1);
foreach ([dirname(__DIR__, 2), dirname(__DIR__), $_SERVER['DOCUMENT_ROOT'] ?? ''] as $ddcRoot) {
    if ($ddcRoot !== '' && is_file($ddcRoot.'/main.inc.php')) {
        require_once $ddcRoot.'/main.inc.php';
        break;
    }
}
if (!defined('DOL_DOCUMENT_ROOT')) {
    http_response_code(500);
    exit('Dolibarr unavailable');
}
require_once __DIR__.'/class/Web.php';
\DoliDriveConnect\Web::guard(DDC_PAGE === 'admin');
$esc = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tr = static fn($key, ...$args) => $esc($langs->transnoentitiesnoconv($key, ...$args));
