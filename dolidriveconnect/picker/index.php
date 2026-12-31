<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\{Api, Configuration, Connection, Ged, Picker, Web};

define('DDC_PAGE', 'picker');
require __DIR__.'/../bootstrap.inc.php';
require_once __DIR__.'/../class/Picker.php';

$embedded = isset($_GET['ddc_request']);
if ($embedded) {
    require_once __DIR__.'/../class/Api.php';
    try {
        $request = is_string($_GET['ddc_request']) ? $_GET['ddc_request'] : '';
        $rules = Api::request($request);
        if (Api::status() !== 'ready') throw new RuntimeException();
    } catch (Throwable $e) {
        http_response_code(403);
        exit($tr('DdcApiFailure'));
    }
} else {
    try {
        $vault = Web::vault();
        $link = $vault->read((int) $user->id);
        if (!$link || !Connection::compatible($link)) {
            Web::redirect('oauth/account.php', $link ? 'DdcConsentRequired' : 'DdcNotLinked', true);
        }
        unset($link);
        Picker::settings($vault, new Configuration($db, (int) $conf->entity));
    } catch (Throwable $e) {
        Web::redirect('oauth/account.php', Web::message($e), true);
    }

    require_once __DIR__.'/../class/Ged.php';
    $folders = [];
    $issue = '';
    try {
        $ged = new Ged();
        $folders = $ged->folders();
        if (!$folders) $issue = 'DdcNoFolders';
    } catch (Throwable $e) {
        $issue = Web::message($e);
    }
}

// Deliberately omit the general dashboard and its third-party scripts on this page.
require_once __DIR__.'/../class/Wizard.php';
$trial = $embedded ? '' : \DoliDriveConnect\Wizard::trial();
top_httphead('text/html', 1);
// The restricted browser key requires the site origin. Never send the page path.
header('Referrer-Policy: strict-origin');
header("Content-Security-Policy: base-uri 'none'; object-src 'none'; frame-ancestors 'self'; script-src 'self' https://apis.google.com https://*.gstatic.com; connect-src 'self' https://*.googleapis.com https://apis.google.com https://*.google.com; frame-src https://*.google.com https://*.googleusercontent.com; form-action 'self'", false);
$locale = str_starts_with($langs->defaultlang, 'fr') ? 'fr' : 'en';
$messages = [];
foreach (['Opening', 'Loading', 'Verifying', 'Cancelled', 'PickerError', 'PickerLoad', 'SessionError',
    'CheckedFile', 'AccessHint', 'MissingFile', 'ScopeDenied', 'PermissionDenied', 'ApiDisabled',
    'PolicyDenied', 'AppDenied', 'PickerGrantFailed', 'MissingFileHelp', 'ScopeDeniedHelp',
    'PermissionDeniedHelp', 'ApiDisabledHelp', 'PolicyDeniedHelp', 'AppDeniedHelp', 'QuotaHelp',
    'NoAccessHelp', 'RefreshNeededHelp', 'NoAccess', 'Blocked', 'Trashed', 'Shortcut', 'Native', 'UnavailableFile', 'Quota',
    'Waiting', 'RefreshNeeded', 'FileUnknown', 'Remove', 'Empty', 'Readable',
    'AddFiles', 'Browse', 'Units', 'Removed', 'Limited', 'InvalidSelection', 'ClearedList',
    'Sending', 'FileSaved', 'Skipped', 'FileFailed', 'UnknownResult', 'SameName', 'SameContent',
    'NotSent', 'Queued', 'StopAfter', 'ImportDone', 'ImportStopped', 'ImportStart',
    'ApiType', 'ApiTotal', 'ApiCount', 'ApiRejected', 'ApiSend', 'ApiFailure', 'BadName', 'EmptySource',
    'TooLarge', 'TransferFailed', 'SourceChanged', 'Mismatch'] as $name) {
    $messages[$name] = $langs->transnoentitiesnoconv('Ddc'.$name);
}
$asset = static fn(string $path) => $esc(dol_buildpath('/dolidriveconnect/'.$path, 1));
?>
<!doctype html>
<html lang="<?= $locale ?>"<?= $embedded && !empty($rules['directPicker']) ? ' class="ddc-direct"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $tr('DdcSelection') ?> · DoliDrive Connect</title>
    <link rel="stylesheet" href="<?= $asset('css/picker.css') ?>?v=0.8.2">
    <script type="module" nonce="<?= $esc(getNonce()) ?>" src="<?= $asset('js/picker.js') ?>?v=0.9.0"></script>
</head>
<body>
<?php if ($embedded && !empty($rules['directPicker'])) { ?>
<div id="direct-progress">
    <span role="status"><?= $tr('DdcLoading') ?></span>
    <button id="direct-cancel" type="button" disabled><?= $tr('DdcAbort') ?></button>
</div>
<?php } ?>
<header><div class="wrap bar">
    <a class="brand" <?php if (!$embedded) { ?>href="<?= $asset('oauth/account.php') ?>"<?php } ?>>
        <svg width="38" height="38" viewBox="0 0 38 38" aria-hidden="true">
            <rect width="38" height="38" rx="11" fill="#115f9e"/>
            <path d="M12 26a6 6 0 0 1-1-12 8.5 8.5 0 0 1 16 2 5 5 0 0 1-1 10Z" fill="white"/>
            <path d="M19 15v9m-4-4 4 4 4-4" stroke="#115f9e" stroke-width="2.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>DoliDrive Connect
    </a>
    <?php if ($embedded) { ?>
        <strong class="recipient"><?= $esc($rules['label']) ?></strong>
    <?php } else { ?>
    <a href="<?= $asset('oauth/account.php') ?>"><span aria-hidden="true">←</span> <?= $tr('DdcAccount') ?></a>
    <?php } ?>
</div></header>
<main class="wrap" id="selection" data-text="<?= $esc(json_encode($messages, JSON_THROW_ON_ERROR)) ?>"
    <?php if ($embedded) { ?>
        data-rolling="<?= (int) getDolGlobalInt('MAIN_SECURITY_CSRF_TOKEN_RENEWAL_ON_EACH_CALL') ?>"
        data-request="<?= $esc($request) ?>" data-rules="<?= $esc(json_encode($rules, JSON_THROW_ON_ERROR)) ?>"
    <?php } else { ?>
        data-import="<?= $asset('picker/import.php') ?>"
    <?php } ?>
    data-session="<?= $asset('picker/session.php') ?>" data-csrf="<?= $esc(newToken()) ?>">
    <?php if ($trial) { ?>
        <p class="note" role="status" id="ddc-trial" data-ref="<?= $esc($trial) ?>" data-url="<?= $asset('admin/record.php') ?>"
           data-saved="<?= $tr('DdcTrialSaved') ?>" data-failed="<?= $tr('DdcTrialFailed') ?>"><?= $tr('DdcTrialMode') ?></p>
    <?php } ?>
    <div class="intro">
        <div><h1><?= $tr('DdcSelection') ?></h1><p><?= $tr($embedded ? 'DdcApiIntro' : 'DdcIntroSelect') ?></p></div>
        <button id="browse" class="primary" type="button" disabled>
            <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M3 19V5h6l2 3h10v4M3 19h17l2-8H6z"/></svg>
            <span><?= $tr('DdcBrowse') ?></span>
        </button>
    </div>
    <div id="feedback" aria-live="polite" role="status"></div>
    <div id="diagnostics" aria-live="polite" hidden></div>
    <section class="panel" aria-labelledby="heading">
        <div class="toolbar">
            <h2 id="heading"><?= $tr('DdcList') ?> <span id="count">0</span></h2>
            <div class="actions">
                <button type="button" id="verify" disabled><?= $tr('DdcVerify') ?></button>
                <button type="button" id="clear" disabled><?= $tr('DdcClearList') ?></button>
            </div>
        </div>
        <div class="empty" id="empty">
            <svg width="92" height="75" viewBox="0 0 92 75" aria-hidden="true">
                <path d="M9 58V17q0-5 5-5h22l7 8h33q5 0 5 5v33Z" fill="#bad9f4"/>
                <rect x="28" y="6" width="39" height="48" rx="4" fill="white" stroke="#72aadd" stroke-width="2" transform="rotate(8 47 30)"/>
                <path d="m38 18 21 3m-22 4 16 2" stroke="#97bee1" stroke-width="3" stroke-linecap="round"/>
                <path d="M5 36q-1-5 5-5h71q5 0 4 5l-5 25q-1 4-6 4H17q-5 0-6-4Z" fill="#4085c2"/>
                <circle cx="71" cy="55" r="15" fill="#11558f" stroke="#fff" stroke-width="3"/>
                <path d="M71 48v14m-7-7h14" stroke="#fff" stroke-width="2.5" stroke-linecap="round"/>
            </svg>
            <h3><?= $tr('DdcEmpty') ?></h3>
            <p><?= $tr('DdcEmptyHelp') ?></p>
        </div>
        <table id="files" hidden>
            <thead><tr>
                <?php foreach (['DdcFile','DdcType','DdcSize','DdcAccess','DdcAction'] as $label) { ?>
                    <th scope="col"><?= $tr($label) ?></th>
                <?php } ?>
            </tr></thead>
            <tbody></tbody>
        </table>
        <div class="summary" id="summary" hidden></div>
    </section>
    <?php if ($embedded) { ?>
    <section class="panel transfer handoff" aria-labelledby="receive-title">
        <div>
            <h2 id="receive-title"><?= $tr('DdcRecipient') ?> · <?= $esc($rules['label']) ?></h2>
            <p id="restrictions"></p>
            <p id="review" role="status"></p>
        </div>
        <button type="button" class="primary" id="deliver" disabled><?= $tr('DdcApiSend') ?></button>
    </section>
    <p class="note"><?= $tr('DdcHandoffHelp') ?></p>
    <?php } elseif (!$trial) { ?>
    <section class="panel transfer" aria-labelledby="import-title">
        <h2 id="import-title"><?= $tr('DdcImportTitle') ?></h2>
        <?php if ($issue) { ?>
            <p><?= $tr($issue) ?></p>
        <?php } else { ?>
            <div class="settings">
                <label><?= $tr('DdcDestination') ?>
                    <select id="folder">
                        <option value=""><?= $tr('DdcPickFolder') ?></option>
                        <?php foreach ($folders as $id => $path) { ?>
                            <option value="<?= $esc($ged->ref($id, $path)) ?>"><?= $esc($path) ?></option>
                        <?php } ?>
                    </select>
                </label>
                <label><?= $tr('DdcDuplicates') ?>
                    <select id="duplicates">
                        <option value="skip"><?= $tr('DdcSkip') ?></option>
                        <option value="rename"><?= $tr('DdcRename') ?></option>
                    </select>
                </label>
                <button type="button" class="primary" id="import" disabled><?= $tr('DdcImportStart') ?></button>
            </div>
            <p><?= $tr('DdcImportHelp', number_format($ged->maxBytes / 1024, 0, '.', ' ')) ?></p>
            <p><?= $tr('DdcCopyPrivacy') ?></p>
        <?php } ?>
    </section>
    <section class="panel report" id="report" hidden aria-labelledby="report-title">
        <div class="toolbar">
            <h2 id="report-title"><?= $tr('DdcReport') ?></h2>
            <button type="button" id="stop"><?= $tr('DdcStop') ?></button>
            <a id="open-folder" hidden href="<?= $esc(DOL_URL_ROOT.'/ecm/index.php?mainmenu=ecm&section=') ?>"><?= $tr('DdcOpenGed') ?> →</a>
        </div>
        <div class="meter">
            <p id="destination"></p>
            <progress id="progress" value="0" max="1" aria-labelledby="report-title"></progress>
            <strong id="totals" aria-live="polite"></strong>
        </div>
        <ul id="results"></ul>
    </section>
    <p class="note"><?= $tr('DdcAccessHelp') ?></p>
    <?php } ?>
    <noscript><?= $tr('DdcNoScript') ?></noscript>
</main>
</body>
</html>
<?php
$db->close();
