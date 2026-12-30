<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\Api;

define('DDC_PAGE', 'demo');
require __DIR__.'/../bootstrap.inc.php';
require_once __DIR__.'/../class/Api.php';
$button = Api::button('dolidriveconnect', [
    'label' => $langs->transnoentitiesnoconv('DdcDemoRecipient'),
    'accept' => ['pdf', 'jpg', 'jpeg', 'png'],
    'maxFiles' => 3, 'maxFileBytes' => 10 * 1024 * 1024, 'maxTotalBytes' => 20 * 1024 * 1024,
]);
$asset = static fn(string $path) => $esc(dol_buildpath('/dolidriveconnect/'.$path, 1));
require_once __DIR__.'/../class/Wizard.php';
$trial = \DoliDriveConnect\Wizard::trial();
top_httphead('text/html', 1);
header("Content-Security-Policy: base-uri 'none'; object-src 'none'; frame-ancestors 'self'; script-src 'self'; connect-src 'self'; frame-src 'self'; form-action 'none'", false);
?>
<!doctype html>
<html lang="<?= str_starts_with($langs->defaultlang, 'fr') ? 'fr' : 'en' ?>">
<head>
    <meta charset="utf-8">
    <?php if ($trial) { ?><meta name="anti-csrf-newtoken" content="<?= $esc(newToken()) ?>"><?php } ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $tr('DdcDemo') ?> · DoliDrive Connect</title>
    <link rel="stylesheet" href="<?= $asset('css/picker.css') ?>?v=0.8.0">
    <script type="module" nonce="<?= $esc(getNonce()) ?>" src="<?= $asset('js/demo.js') ?>?v=0.8.0"></script>
</head>
<body>
<header><div class="wrap bar">
    <strong class="brand">DoliDrive Connect <span class="api-tag">API v1</span></strong>
    <a href="<?= $asset('oauth/account.php') ?>">← <?= $tr('DdcAccount') ?></a>
</div></header>
<main class="wrap demo">
    <?php if ($trial) { ?>
        <p class="note" role="status" id="ddc-trial" data-ref="<?= $esc($trial) ?>" data-url="<?= $asset('admin/record.php') ?>"
           data-saved="<?= $tr('DdcTrialSaved') ?>" data-failed="<?= $tr('DdcTrialFailed') ?>"><?= $tr('DdcTrialMode') ?></p>
    <?php } ?>
    <div class="intro">
        <div><h1><?= $tr('DdcDemoRecipient') ?></h1><p><?= $tr('DdcDemoHelp') ?></p></div>
    </div>
    <section class="panel transfer">
        <h2><?= $tr('DdcDemoAdd') ?></h2>
        <p><?= $tr('DdcDemoLimits') ?></p>
        <div class="actions">
            <?= $button ?>
            <button type="button" id="local"><?= $tr('DdcDemoLocal') ?></button>
            <input id="local-input" type="file" multiple accept=".pdf,.jpg,.jpeg,.png" hidden>
        </div>
        <?php if (!$button) { ?><p><?= $tr('DdcApiFailure') ?></p><?php } ?>
    </section>
    <div id="feedback" aria-live="polite" role="status" data-cancel="<?= $tr('DdcDemoCancelled') ?>"
        data-error="<?= $tr('DdcApiRejected') ?>" data-success="<?= $tr('DdcDemoSuccess') ?>"></div>
    <section class="panel report">
        <div class="toolbar">
            <h2><?= $tr('DdcDemoInbox') ?> <span id="count">0</span></h2>
            <button type="button" id="clear" disabled><?= $tr('DdcClearList') ?></button>
        </div>
        <p id="demo-empty"><?= $tr('DdcDemoEmpty') ?></p>
        <ul id="results" data-local="<?= $tr('DdcDemoDevice') ?>" data-units="<?= $tr('DdcUnits') ?>"></ul>
    </section>
    <p class="note"><?= $tr('DdcDemoPrivate') ?></p>
</main>
</body>
</html>
<?php
$db->close();
