<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\Configuration;
use DoliDriveConnect\Diagnostic;
use DoliDriveConnect\Connection;
use DoliDriveConnect\Web;
use DoliDriveConnect\Failure;
use DoliDriveConnect\Picker;

define('DDC_PAGE', 'admin');
// Exclude the secret from Dolibarr form logging and error redisplay.
$ddcSecret = $_POST['ddc_secret'] ?? null;
$ddcPickerKey = $_POST['ddc_picker_key'] ?? null;
unset($_POST['ddc_secret'], $_REQUEST['ddc_secret'], $_POST['ddc_picker_key'], $_REQUEST['ddc_picker_key']);
require __DIR__.'/../bootstrap.inc.php';
require_once __DIR__.'/../class/Wizard.php';
use DoliDriveConnect\Wizard;
require_once __DIR__.'/../core/modules/modDoliDriveConnect.class.php';

$config = new Configuration($db, (int) $conf->entity);
$self = dol_buildpath('/dolidriveconnect/admin/setup.php', 1);
[$origin, $callback] = Diagnostic::addresses(dol_buildpath('/dolidriveconnect/admin/setup.php', 3));
$view = ($_GET['view'] ?? '') === 'advanced' ? 'advanced' : 'home';
$step = is_string($_GET['step'] ?? null) && preg_match('/^[1-8]$/D', $_GET['step']) ? (int) $_GET['step'] : 0;
$network = [];
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ddc_action'])) {
    if ($_POST['ddc_action'] === 'network') {
        $network = Diagnostic::network();
    } elseif ($_POST['ddc_action'] === 'save') {
        $id = $_POST['project_id'] ?? null;
        $number = $_POST['project_number'] ?? null;
        if (!is_string($id) || !is_string($number) || !Configuration::valid(trim($id), trim($number))) {
            $notice = 'DdcInvalid';
        } else {
            try {
                $editor = new Wizard($db, (int) $conf->entity, (int) $user->id, [$origin, $callback]);
                $editor->updateProject(trim($id), trim($number));
            } catch (Throwable $e) {
                Web::redirect('admin/setup.php?view=advanced', 'DdcFailed', true);
            }
            setEventMessages($langs->trans('DdcSaved'), null, 'mesgs');
            header('Location: '.$self.'?view=advanced', true, 303);
            exit;
        }
    }
}
$settings = $config->read();
[$project, $number] = $settings ?? ['', ''];
$checks = Diagnostic::local($settings !== null, $origin);
$console = 'https://console.cloud.google.com/auth/clients'.($project !== '' ? '?project='.rawurlencode($project) : '');

$oauthError = '';
$clientId = '';
$revision = '';
$linkCount = 0;
$available = false;
try {
    $vault = Web::vault();
    $revision = $vault->revision(0);
    $linkCount = $vault->countLinks();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (Web::post('ddc_action') === 'picker') {
            Picker::changeKey($vault, is_string($ddcPickerKey) ? trim($ddcPickerKey) : '', Web::post('revision'));
            Web::redirect('admin/setup.php?view=advanced', 'DdcPickerSaved');
        } elseif (Web::post('ddc_action') === 'unkey') {
            Picker::changeKey($vault, null, Web::post('revision'));
            Web::redirect('admin/setup.php?view=advanced', 'DdcKeyRemoved');
        } elseif (Web::post('ddc_action') === 'client') {
            Connection::saveClient($vault, Web::post('ddc_client'), is_string($ddcSecret) ? trim($ddcSecret) : '', Web::post('revision'));
            Web::redirect('admin/setup.php?view=advanced', 'DdcClientSaved');
        } elseif (Web::post('ddc_action') === 'clear') {
            if (Web::post('confirm_ddc') !== 'yes') {
                throw new Failure('DdcConfirm');
            }
            $vault->write(0, null, Web::post('revision'), '', true);
            unset($_SESSION['ddc_oauth']);
            Web::redirect('admin/setup.php?view=advanced', 'DdcCleared');
        }
    }
    $clientRecord = $vault->read(0);
    $clientId = $clientRecord['id'] ?? '';
    $hasPickerKey = !empty($clientRecord['picker']);
    $pickerIssue = Picker::issue($clientRecord, $number);
    unset($clientRecord);
    $available = true;
} catch (Throwable $e) {
    $oauthError = Web::message($e);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(Web::post('ddc_action'), ['client','clear','picker','unkey'], true)) {
        Web::redirect('admin/setup.php?view=advanced', $oauthError, true);
    }
}
$wizard = null;
$linkedAt = 0;
$hasPickerKey ??= false;
$pickerIssue ??= 'DdcNoClient';
try {
    $wizard = new Wizard($db, (int) $conf->entity, (int) $user->id, [$origin, $callback]);
    $wizard->bind($available ? $vault : null);
    if ($available) {
        $personal = $vault->read((int) $user->id);
        if ($personal && Connection::compatible($personal)) $linkedAt = $personal['since'];
        unset($personal);
    }
    if ($network) $wizard->record('network', count(array_filter($network, fn($row) => $row[1] === 'ok')) === 2, '', null);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guide']) && !isset($_POST['ddc_action'])) {
        $action = Web::post('guide');
        if ($action === 'renew') {
            if (!$linkedAt || !hash_equals($wizard->snapshot(), Web::post('snapshot'))) throw new Failure('DdcChanged');
            $testId = $wizard->testId();
            try {
                Web::connection($vault)->accessToken(true);
            } catch (Throwable $e) {
                // A definitive grant refusal already removed the link. Preserve its explanation.
                if (Web::message($e) !== 'DdcExpired') $wizard->record('renew', false, $testId, $vault);
                throw $e;
            }
            $wizard->record('renew', true, $testId, $vault);
            setEventMessages($langs->trans('DdcChecked'), null, 'mesgs');
            $target = 7;
        } else {
            if (in_array($action, ['key','json'], true) && (!$available || in_array('error', array_column(array_slice($checks, 0, 6), 1), true))) {
                throw new Failure($oauthError ?: 'DdcFix');
            }
            $target = $wizard->submit($action, $available ? $vault : null,
                is_string($ddcSecret) ? $ddcSecret : '', is_string($ddcPickerKey) ? trim($ddcPickerKey) : '');
        }
        header('Location: '.$self.(($target && !isset($_POST['pause'])) ? '?step='.$target : ''), true, 303);
        exit;
    }
} catch (Throwable $e) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guide'])) {
        setEventMessages($langs->trans(Web::message($e)), null, 'errors');
        header('Location: '.$self.($step ? '?step='.$step : ''), true, 303);
        exit;
    }
    $notice = Web::message($e);
}
unset($ddcSecret, $ddcPickerKey);
if ($oauthError === 'DdcStorageError' || $oauthError === 'DdcKey') {
    foreach ($checks as $index => $check) {
        if ($check[0] === ($oauthError === 'DdcKey' ? 'DdcCrypto' : 'DdcDatabase')) {
            $checks[$index] = [$check[0], 'error', $oauthError];
        }
    }
}
$counts = array_count_values(array_column($checks, 1));
$rows = static function (array $items) use ($esc, $tr) {
    echo '<ul class="ddc-list">';
    foreach ($items as $item) {
        [$name, $status, $key] = $item;
        $label = str_starts_with($name, 'Ddc') ? $tr($name) : $esc($name);
        echo '<li><div><strong>'.$label.'</strong><span>'. $tr($key, $item[3] ?? '').'</span></div>';
        echo '<b class="ddc-'.$esc($status).'">'.$tr('Ddc'.$status).'</b></li>';
    }
    echo '</ul>';
};
llxHeader('', 'DoliDrive Connect', '', '', 0, 0, ['/dolidriveconnect/js/admin.js'], ['/dolidriveconnect/css/admin.css', '/dolidriveconnect/css/wizard.css']);
?>
<div class="ddc">
    <div class="ddc-heading">
        <div class="ddc-logo" aria-hidden="true"><span class="fas fa-cloud-download-alt"></span></div>
        <div><h1>DoliDrive Connect <small>v<?= $esc(modDoliDriveConnect::VERSION) ?></small></h1>
            <p><?= $tr('DdcIntroduction') ?></p></div>
        <a href="<?= $esc(DOL_URL_ROOT) ?>/admin/modules.php"><?= $tr('DdcBack') ?></a>
    </div>
    <?php if ($view === 'advanced') {
        echo '<p class="ddc-summary"><a href="'.$esc($self).'">← '.$tr('DdcDashboard').'</a></p>';
        require __DIR__.'/advanced.inc.php';
    } else {
        require __DIR__.'/wizard.inc.php';
    } ?>
</div>
<?php
llxFooter();
$db->close();
