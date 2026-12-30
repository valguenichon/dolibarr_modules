<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\Web;
use DoliDriveConnect\Failure;
use DoliDriveConnect\Connection;
use DoliDriveConnect\Picker;

define('DDC_PAGE', 'account');
require __DIR__.'/../bootstrap.inc.php';
require_once __DIR__.'/../class/Picker.php';

$page = 'oauth/account.php';
$self = dol_buildpath('/dolidriveconnect/'.$page, 1);
$problem = '';
$linked = false;
$needsConsent = false;
$revision = '';
$ready = false;
$dates = [];
try {
    $vault = Web::vault();
    $service = Web::connection($vault);
    $revision = $vault->revision((int) $user->id);
    $linked = $revision !== '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $op = Web::post('ddc_action');
        if ($op === 'start' || $op === 'consent') {
            $expected = $op === 'consent' ? Web::post('revision') : '';
            if ($op === 'consent' && $expected === '') {
                throw new Failure('DdcChanged');
            }
            $url = $service->start($_SESSION, $expected);
            header('Location: '.$url, true, 303);
            exit;
        } elseif ($op === 'check') {
            $service->accessToken(true);
            Web::redirect($page, 'DdcChecked');
        } elseif ($op === 'forget' || $op === 'revoke') {
            if (Web::post('confirm_ddc') !== 'yes') {
                throw new Failure('DdcConfirm');
            }
            unset($_SESSION['ddc_oauth']);
            $service->disconnect($op === 'revoke', Web::post('revision'));
            Web::redirect($page, $op === 'revoke' ? 'DdcRevoked' : 'DdcForgotten');
        }
    }
    if (!$vault->read(0)) {
        throw new Failure('DdcNoClient');
    }
    if ($linked) {
        $ddcLink = $vault->read((int) $user->id);
        if (!$ddcLink) {
            throw new Failure('DdcChanged');
        }
        $revision = $ddcLink['revision'];
        $needsConsent = !Connection::compatible($ddcLink);
        if (!$needsConsent) {
            $dates = [$ddcLink['since'], $ddcLink['renewed']];
        }
        unset($ddcLink);
    }
    $ready = true;
} catch (Throwable $e) {
    $problem = Web::message($e);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Web::redirect($page, $problem, true);
    }
}
$active = $linked && $ready && !$needsConsent;
$pickerProblem = '';
if ($active) {
    try {
        Picker::settings($vault, new DoliDriveConnect\Configuration($db, (int) $conf->entity));
    } catch (Throwable $e) {
        $pickerProblem = Web::message($e);
    }
}
llxHeader('', $langs->trans('DdcAccount'), '', '', 0, 0, [], ['/dolidriveconnect/css/admin.css']);
?>
<div class="ddc ddc-personal">
    <div class="ddc-heading">
        <div class="ddc-logo" aria-hidden="true"><span class="fas fa-cloud-download-alt"></span></div>
        <div><h1><?= $tr('DdcAccount') ?></h1><p>DoliDrive Connect · <?= $esc($user->login) ?></p></div>
        <?php if ($user->admin) { ?><a href="<?= $esc(dol_buildpath('/dolidriveconnect/admin/setup.php', 1)) ?>"><?= $tr('DdcAdmin') ?></a><?php } ?>
    </div>
    <?php if ($active) { ?>
        <section>
            <h2><?= $tr('DdcSelection') ?></h2>
            <?php if ($pickerProblem) { ?>
                <p><?= $tr($user->admin ? $pickerProblem : 'DdcAskAdmin') ?></p>
            <?php } else { ?>
                <p><?= $tr('DdcPickerHint') ?></p>
                <div class="ddc-actions"><a class="ddc-open" href="<?= $esc(dol_buildpath('/dolidriveconnect/picker/index.php', 1)) ?>"><?= $tr('DdcChooseFiles') ?></a>
                    <a href="<?= $esc(dol_buildpath('/dolidriveconnect/api/demo.php', 1)) ?>"><?= $tr('DdcDemo') ?></a>
                </div>
            <?php } ?>
        </section>
    <?php } ?>
    <section>
        <h2><?= $tr($needsConsent ? 'DdcConsentTitle' : ($linked ? 'DdcLinked' : 'DdcUnlinked')) ?></h2>
        <?php if ($problem) { ?><p class="ddc-error" role="alert"><?= $tr($problem) ?></p><?php } ?>
        <?php if ($needsConsent) { ?>
            <p class="ddc-note"><?= $tr('DdcConsentInfo') ?></p>
        <?php } ?>
        <?php if ($dates) { ?>
            <p><?= $tr('DdcDates', dol_print_date($dates[0], 'dayhour', 'tzuser'), dol_print_date($dates[1], 'dayhour', 'tzuser')) ?></p>
        <?php } ?>
        <p><?= $tr('DdcPermissionInfo') ?></p>
        <p><strong><?= $tr('DdcReadOnlyUse') ?></strong></p>
        <code><?= $esc(Connection::SCOPE) ?></code>
        <p><?= $tr('DdcPrivacy') ?></p>
        <?php if ($ready) { ?>
            <form method="post" action="<?= $esc($self) ?>">
                <input type="hidden" name="token" value="<?= $esc(newToken()) ?>">
                <?php if ($needsConsent) { ?>
                    <input type="hidden" name="revision" value="<?= $esc($revision) ?>">
                <?php } ?>
                <input type="hidden" name="ddc_action" value="<?= $needsConsent ? 'consent' : ($active ? 'check' : 'start') ?>">
                <div class="ddc-actions"><button type="submit" class="ddc-primary"><?= $tr($needsConsent ? 'DdcConsentButton' : ($active ? 'DdcCheck' : 'DdcStart')) ?></button></div>
            </form>
            <p class="ddc-note"><?= $tr('DdcTesting') ?></p>
        <?php } ?>
    </section>
    <?php if ($linked) { ?>
        <section>
            <h2><?= $tr('DdcDisconnect') ?></h2>
            <p><?= $tr('DdcDisconnectInfo') ?></p>
            <p><a href="https://myaccount.google.com/connections" target="_blank" rel="noopener noreferrer"><?= $tr('DdcManage') ?></a></p>
            <form method="post" action="<?= $esc($self) ?>">
                <input type="hidden" name="token" value="<?= $esc(newToken()) ?>">
                <input type="hidden" name="revision" value="<?= $esc($revision) ?>">
                <label><input type="checkbox" name="confirm_ddc" value="yes" required> <?= $tr('DdcConfirmDisconnect') ?></label>
                <div class="ddc-actions">
                    <?php if ($ready) { ?><button type="submit" name="ddc_action" value="revoke"><?= $tr('DdcRevoke') ?></button><?php } ?>
                    <button type="submit" name="ddc_action" value="forget"><?= $tr('DdcForget') ?></button>
                </div>
            </form>
        </section>
    <?php } ?>
</div>
<?php
llxFooter();
$db->close();
