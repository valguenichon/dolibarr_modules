<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\{Wizard, Connection, Ged, Web};
if (!defined('DDC_PAGE') || DDC_PAGE !== 'admin') exit;

require_once __DIR__.'/../class/Api.php';
$validated = \DoliDriveConnect\Api::isConfigured();
$advanced = $esc($self).'?view=advanced';
if ($notice || $oauthError) echo '<p class="ddc-error" role="alert">'.$tr($notice ?: $oauthError).'</p>';
if (!$wizard) {
    echo '<p>'.$tr('DdcUpgrade').' <a href="'.$advanced.'">'.$tr('DdcAdvanced').'</a></p>';
    return;
}
$steps = [1=>'DdcLocal', 'DdcProject', 'DdcServices', 'DdcConsentSetup', 'DdcWebClient', 'DdcPickerSetup', 'DdcTrials', 'DdcPublication'];
$essential = array_slice($checks, 0, 6);
$optional = array_slice($checks, 6);
$usable = $available && !in_array('error', array_column($essential, 1), true);
try {
    require_once __DIR__.'/../class/Ged.php';
    $ged = new Ged();
    if (!$ged->folders()) throw new DoliDriveConnect\Failure('DdcNoFolders');
    $optional[] = ['DdcFolderCheck','ok','DdcFolderFound', (string) ($ged->maxBytes / 1024)];
    $gedReady = true;
} catch (Throwable $e) {
    $optional[] = ['DdcFolderCheck','warn',Web::message($e)];
    $gedReady = false;
}
$first = !$usable ? 1 : (!$clientId ? ($project || $number ? 5 : 2) : ($pickerIssue ? 6 : 7));
$position = $wizard->step();
$account = dol_buildpath('/dolidriveconnect/oauth/account.php', 3);
$base = dol_buildpath('/dolidriveconnect', 1);
$start = static function (string $action, int $target, string $extra = '') use ($esc,$wizard,$self,$step) {
    echo '<form method="post" autocomplete="off" action="'.$esc($self).($step ? '?step='.$step : '').'" '.$extra.'>';
    foreach (['guide'=>$action,'token'=>newToken(),'snapshot'=>$wizard->snapshot(),'target'=>$target] as $name=>$value) {
        echo '<input type="hidden" name="'.$name.'" value="'.$esc($value).'">';
    }
};
$button = static function (string $label, bool $primary = true) use ($tr) {
    echo '<button type="submit" class="'.($primary ? 'ddc-primary' : 'ddc-sub').'">'.$tr($label).'</button>';
};
$go = static function (int $target, string $label, bool $primary = false, string $route = '') use ($start,$button,$esc) {
    $start('navigate', $target);
    if ($route) echo '<input type="hidden" name="route" value="'.$esc($route).'">';
    $button($label, $primary);
    echo '</form>';
};
$copy = static function (string $name, string $value) use ($tr,$esc) {
    echo '<div class="ddc-line"><strong>'.$tr($name).'</strong><button type="button" class="ddc-copy" data-success="'.$tr('DdcCopied')
        .'" data-manual="'.$tr('DdcManual').'" aria-live="polite" hidden>'.$tr('DdcCopy').'</button></div><code>'.$esc($value).'</code>';
};
$out = static function (string $url, string $key) use ($esc,$tr) {
    echo '<a href="'.$esc($url).'" target="_blank" rel="noopener noreferrer">'.$tr($key).' <span class="fas fa-external-link-alt" aria-hidden="true"></span></a>';
};
$cloud = static function (string $path, string $key) use ($out,$project) {
    $out('https://console.cloud.google.com/'.$path.($project && !str_starts_with($path,'project') ? '?project='.rawurlencode($project) : ''), $key);
};
$date = static fn(int $at) => dol_print_date($at, 'dayhour', 'tzuser');
$status = static function (string $key, bool $declared = false) use ($wizard,$tr,$date) {
    $result = $wizard->result($key);
    if (!$result) return $tr($declared ? 'DdcUnknown' : 'DdcTodo');
    return $tr(!$result[0] ? 'DdcReview' : ($declared ? 'DdcDeclared' : 'DdcTested'), $date($result[1]));
};
$check = static function (string $name, string $key) use ($tr,$wizard,$status) {
    echo '<label class="ddc-check"><input type="checkbox" name="'.$name.'" value="yes" '.($wizard->valid($name) ? 'checked' : '').'> '.$tr($key)
        .'</label><p class="ddc-small">'.$status($name, true).'</p>';
};
$mode = $wizard->mode();
$publication = $tr(Wizard::MODES[$mode]).($wizard->result('mode') ? ' · '.$status('mode', true) : '');
$renew = static function () use ($start,$button) {
    $start('renew', 7);
    $button('DdcCheck', false);
    echo '</form>';
};
$numberField = static function () use ($tr,$esc,$number) {
    echo '<label for="ddc-number">'.$tr('DdcNumber').'</label><input id="ddc-number" type="text" name="project_number" inputmode="numeric" maxlength="20" value="'.$esc($number).'" placeholder="123456789012">';
};
$badge = static function (string $name, string $detail, bool $ok) use ($tr) {
    echo '<li><strong>'.$tr($name).'</strong><b class="'.($ok ? 'ddc-ok' : 'ddc-idle').'">'.$detail.'</b></li>';
};
$configured = $clientId || $project || $number || $revision;
if (!$step && !$configured && (!$position || ($_GET['welcome'] ?? '') === '1')) { ?>
<section class="ddc-intro">
    <h2><?= $tr('DdcWelcome') ?></h2><p><?= $tr('DdcWelcomeHelp') ?></p>
    <div class="ddc-grid">
        <div class="ddc-panel"><h3><?= $tr('DdcNewProject') ?></h3><p><?= $tr('DdcNewHelp') ?></p>
            <?php $go(1, 'DdcBegin', true, 'new'); ?></div>
        <div class="ddc-panel"><h3><?= $tr('DdcExisting') ?></h3><p><?= $tr('DdcExistingHelp') ?></p>
            <?php $go(1, 'DdcReviewProject', false, 'existing'); ?></div>
    </div>
    <a href="<?= $advanced ?>"><?= $tr('DdcManualSetup') ?> →</a>
</section>
<?php } elseif (!$step) { ?>
<section class="ddc-dash">
    <div class="ddc-line"><h2><?= $tr('DdcDashboard') ?></h2><a href="<?= $advanced ?>"><?= $tr('DdcAdvanced') ?> →</a></div>
    <p><?= $tr('DdcDashHelp') ?></p>
    <div class="ddc-actions">
        <?php if ($position) $go($position,'DdcResume',true);
        if ($first !== $position) $go($first, $first === 7 ? 'DdcTestMine' : 'DdcComplete', !$position);
        $go(1, $position ? 'DdcRestart' : 'DdcShowGuide'); ?>
    </div>
</section>
<div class="ddc-grid">
    <section>
        <h2><?= $tr('DdcEntity') ?></h2>
        <ul class="ddc-list"><?php
        $badge('DdcDiagnostic', $tr($usable ? 'Ddcok' : 'DdcFix'), $usable);
        $badge('DdcId', $esc($project) ?: $tr('DdcOptionalField'), (bool) $project);
        $badge('DdcNumber', $esc($number) ?: $tr('DdcTodo'), (bool) $number);
        $badge('DdcWebClient', $tr($clientId ? 'DdcPresent' : 'DdcTodo'), (bool) $clientId);
        $badge('DdcKeyLabel', $tr($hasPickerKey ? 'DdcPresent' : 'DdcTodo'), $hasPickerKey);
        $badge('DdcLinks', $available ? (string) $linkCount : '—', $available);
        $badge('DdcEntityValidation', $tr($validated ? 'DdcValidated' : 'DdcRetest'), $validated);
        $badge('DdcPublication', $publication, $mode !== 'unknown');
        ?></ul>
        <?php if ($mode === 'test') { ?><p class="ddc-alert"><?= $tr('DdcTesting') ?></p><?php } ?>
        <?php if ($pickerIssue) { ?><p class="ddc-note"><?= $tr($pickerIssue) ?></p><?php } ?>
        <?php foreach (['origin','redirect','restrictions'] as $name) {
            if ($wizard->result($name) && !$wizard->valid($name)) { echo '<p class="ddc-alert">'.$tr('DdcRecheckHost').'</p>'; break; }
        } ?>
    </section>
    <section>
        <h2><?= $tr('DdcMyTests') ?></h2>
        <ul class="ddc-list"><?php
        $badge('DdcLink', $linkedAt ? $tr('DdcLinkedDate',$date($linkedAt)) : $tr('DdcTodo'), (bool) $linkedAt);
        foreach (['renew'=>'DdcRenewal','picker'=>'DdcAccess','demo'=>'DdcReceive'] as $k=>$label) $badge($label, $status($k), $wizard->valid($k));
        $badge('DdcImportTitle', $tr($gedReady ? 'DdcFolderReady' : 'DdcOptionalField'), $gedReady);
        ?></ul>
        <p><?= $tr('DdcLocalOnly') ?></p>
        <div class="ddc-actions"><a href="<?= $esc($account) ?>"><?= $tr('DdcAccount') ?> →</a>
            <?php if ($linkedAt) $renew(); ?></div>
    </section>
</div>
<?php } else { ?>
<div class="ddc-guide">
    <aside>
        <nav aria-label="<?= $tr('DdcGuide') ?>">
            <?php foreach ($steps as $n=>$label) { ?>
                <a href="<?= $esc($self) ?>?step=<?= $n ?>" <?= $step === $n ? 'aria-current="step"' : '' ?> aria-label="<?= $n ?> · <?= $tr($label) ?>"><span><?= $n ?></span><span class="ddc-step-name"><?= $tr($label) ?></span></a>
            <?php } ?>
        </nav>
        <a href="<?= $advanced ?>"><?= $tr('DdcAdvanced') ?> →</a>
    </aside>
    <section>
        <div class="ddc-line"><span class="ddc-kicker"><?= $tr('DdcPosition',$step) ?></span>
            <a href="<?= $esc($self) ?>"><?= $tr('DdcDashboard') ?></a></div>
        <h2><?= $tr($steps[$step]) ?></h2>
        <?php if ($step > 1 && $step !== 7) { ?>
            <p class="ddc-note"><?= $project ? $tr('DdcExpected',$project) : $tr('DdcBanner') ?></p>
        <?php }
        if ($step === 1) {
            $sort = static fn($a,$b) => ($a[1] === 'ok') <=> ($b[1] === 'ok');
            usort($essential, $sort);
            usort($optional, $sort);
            ?>
            <h3><?= $tr('DdcRequired') ?></h3>
            <?php $rows($essential);
            if (!$usable) $copy('DdcSupport',$langs->transnoentitiesnoconv('DdcSupportHelp').' '.implode(', ',array_map(
                fn($c)=>str_starts_with($c[0],'Ddc') ? $langs->transnoentitiesnoconv($c[0]) : $c[0],array_filter($essential,fn($c)=>$c[1] !== 'ok')))); ?>
            <details <?= !$gedReady ? 'open' : '' ?>><summary><?= $tr('DdcOptionalGed') ?></summary>
                <p><?= $tr('DdcIndependent') ?></p><?php $rows($optional); ?></details>
            <div class="ddc-panel" id="ddc-network"><h3><?= $tr('DdcNetwork') ?></h3>
                <p><?= $tr('DdcNetworkInfo') ?> <?= $status('network') ?></p>
                <?php if ($network) $rows($network); ?>
                <form method="post" action="<?= $esc($self) ?>?step=1#ddc-network">
                    <input type="hidden" name="token" value="<?= $esc(newToken()) ?>">
                    <input type="hidden" name="ddc_action" value="network">
                    <button><?= $tr('DdcTest') ?></button>
                </form>
            </div>
        <?php } elseif ($step === 2) { ?>
            <p><?= $tr($wizard->existing() ? 'DdcFindProject' : 'DdcCreateHelp') ?></p>
            <div class="ddc-actions"><?php $cloud('projectselector2/home/dashboard','DdcFind'); $cloud('projectcreate','DdcCreate'); ?></div>
            <?php $start('project', 3); ?>
            <label for="ddc-id"><?= $tr('DdcId') ?></label>
            <input id="ddc-id" type="text" name="project_id" maxlength="30" value="<?= $esc($project) ?>" placeholder="association-exemple-drive">
            <?php $numberField(); ?><p><?= $tr('DdcLaterNumber') ?></p>
        <?php } elseif ($step === 3) {
            $start('services',4); ?>
            <p><?= $tr('DdcEnable') ?></p>
            <?php foreach (['drive','picker'] as $service) { $drive = $service === 'drive'; ?>
                <div class="ddc-panel">
                    <?php $cloud('apis/library/'.$service.'.googleapis.com',$drive ? 'DdcDriveService' : 'DdcPickerService'); ?>
                    <p><?= $tr($drive ? 'DdcDriveUse' : 'DdcPickerUse') ?></p>
                    <?php $check($drive ? 'drive' : 'pickerApi','DdcEnabled'); ?>
                </div>
            <?php } ?>
        <?php } elseif ($step === 4) {
            $start('consent',5); ?>
            <p><?php $cloud('auth/overview','DdcAuth'); ?> · <?= $tr('DdcGetStarted') ?></p>
            <?php foreach (['branding'=>['DdcBrand','DdcBrandHelp'],'audience'=>['DdcAudience','DdcAudienceHelp'],'scope'=>['DdcData','DdcDataHelp']] as $name=>[$key,$help]) { ?>
                <div class="ddc-panel">
                    <?php $cloud('auth/'.($name === 'scope' ? 'scopes' : $name),$key); ?>
                    <p><?= $tr($help) ?></p>
                    <?php if ($name === 'scope') { $copy('DdcPermission',Connection::SCOPE); echo '<p>'.$tr('DdcScopePrivacy').'</p>'; }
                    if ($name === 'audience') echo '<p class="ddc-alert">'.$tr('DdcTesting').'</p>';
                    $check($name,'DdcConfirmed'); ?>
                </div>
            <?php } ?>
        <?php } elseif ($step === 5) { ?>
            <?php if ($clientId) { ?><div class="ddc-panel"><p><?= $tr('DdcClientStatus',$linkCount) ?></p><?php $go(6,'DdcKeep',true); ?></div><?php } ?>
            <p><?php $cloud('auth/clients','DdcClients'); ?> · <?= $tr('DdcWebHelp') ?></p>
            <?php if ($origin) {
                $copy('DdcOrigin',$origin);
                $copy('DdcRedirect',$callback);
                foreach (['origin'=>'DdcOrigin','redirect'=>'DdcRedirect'] as $name=>$label) {
                    $proof = $wizard->result($name);
                    if (!$proof) continue;
                    $state = !$proof[0] ? $tr('DdcReview',$date($proof[1])) : ($proof[2] === 'match'
                        ? $tr('DdcMatches').' · '.$date($proof[1]) : $tr('DdcVerifyUrl'));
                    echo '<p class="ddc-small">'.$tr($label).' · '.$state.'</p>';
                }
            } ?>
            <p><?= $tr('DdcCompare') ?></p>
            <p class="ddc-alert"><?= $tr('DdcDownloadJson') ?></p>
            <?php if ($usable) {
                $labels = [];
                foreach (['invalid'=>'DdcBadJson','size'=>'DdcSizeJson','desktop'=>'DdcDesktop','secret'=>'DdcNoSecret',
                    'mismatch'=>'DdcProjectMismatch','wrong'=>'DdcWrongUrl','present'=>'DdcMasked','absent'=>'DdcAbsent',
                    'match'=>'DdcMatches','verify'=>'DdcVerifyUrl'] as $k=>$msg) $labels[$k] = $langs->transnoentitiesnoconv($msg);
                $start('json',6,'id="ddc-json" data-project="'.$esc($project).'" data-origin="'.$esc($origin)
                    .'" data-redirect="'.$esc($callback).'" data-messages="'.$esc(json_encode($labels)).'"'); ?>
                <label for="ddc-file"><?= $tr('DdcJson') ?></label>
                <p><?= $tr('DdcLocalRead') ?></p>
                <input id="ddc-file" type="file" accept=".json,application/json" hidden>
                <div class="ddc-actions"><button type="button" id="ddc-choose" data-again="<?= $tr('DdcAgain') ?>"><?= $tr('DdcSelectJson') ?></button></div>
                <p id="ddc-error" role="alert" class="ddc-error" hidden></p>
                <div id="ddc-preview" class="ddc-panel" aria-live="polite" hidden>
                    <h3><?= $tr('DdcPreview') ?></h3><dl>
                    <?php foreach (['DdcId','DdcClientId','DdcSecret','DdcOrigin','DdcRedirect'] as $label) echo '<dt>'.$tr($label).'</dt><dd></dd>'; ?>
                    </dl>
                    <p><?= $tr('DdcLocalMatch') ?></p>
                    <label hidden><input type="checkbox" name="manual" value="yes"><?= $tr('DdcManualCheck') ?></label>
                    <div class="ddc-actions"><?php $button('DdcSaveClient'); ?><button type="button" id="ddc-cancel"><?= $tr('DdcAbort') ?></button></div>
                </div></form>
                <script type="module" nonce="<?= $esc(getNonce()) ?>" src="<?= $esc($base) ?>/js/wizard.js?v=0.8.0"></script>
            <?php } else echo '<p class="ddc-error">'.$tr('DdcFix').'</p>'; ?>
            <p><a href="<?= $advanced ?>#ddc-client"><?= $tr('DdcManualSetup') ?> →</a></p>
        <?php } elseif ($step === 6) { ?>
            <p><?php $cloud('apis/credentials','DdcCredentials'); ?> · <?= $tr('DdcKeyCreate') ?></p>
            <p><?= $tr('DdcKeyHelp') ?></p>
            <?php if ($origin) $copy('DdcSite',$origin.'/*'); ?>
            <p><?= $tr('DdcKeyGuide') ?></p>
            <?php $start('key',7); $numberField(); ?>
            <p><?php $cloud('home/dashboard','DdcFindNumber'); ?></p>
            <?php if ($clientId && $usable) { ?>
                <label for="ddc-api-key"><?= $tr('DdcKeyLabel') ?></label>
                <input type="password" id="ddc-api-key" name="ddc_picker_key" autocomplete="new-password" maxlength="128" <?= $hasPickerKey ? '' : 'required' ?>>
                <?php if ($hasPickerKey) echo '<p>'.$tr('DdcKeepKey').'</p>';
                $check('restrictions','DdcRestricted');
            } else echo '<p class="ddc-error">'.$tr($usable ? 'DdcNoClient' : 'DdcFix').'</p>'; ?>
        <?php } elseif ($step === 7) { ?>
            <p class="ddc-note"><strong><?= $tr('DdcEntityValidation') ?> · <?= $tr($validated ? 'DdcValidated' : 'DdcRetest') ?></strong></p>
            <p><?= $tr('DdcTestIntro') ?></p>
            <div class="ddc-panel"><h3><?= $tr('DdcLink') ?></h3>
                <p><?= $linkedAt ? $tr('DdcLinkedDate',$date($linkedAt)) : $tr('DdcLater') ?></p>
                <?php if ($clientId) $out($account,'DdcAccount'); else echo '<p>'.$tr('DdcNoClient').'</p>'; ?>
            </div>
            <div class="ddc-panel"><h3><?= $tr('DdcRenewal') ?></h3><p><?= $status('renew') ?></p>
                <?php if ($linkedAt) $renew(); ?></div>
            <?php foreach (['picker'=>['DdcAccess','DdcPickTest','picker/index.php','DdcChooseFiles'],
                'demo'=>['DdcReceive','DdcDemoTest','api/demo.php','DdcDemoRecipient']] as $k=>[$title,$help,$path,$label]) { ?>
                <div class="ddc-panel"><h3><?= $tr($title) ?></h3><p><?= $status($k) ?></p>
                    <p><?= $tr($help) ?></p>
                    <?php if ($linkedAt && !$pickerIssue) $out($base.'/'.$path.'?ddc_check=1',$label); ?>
                </div>
            <?php }
            if ($pickerIssue) echo '<p class="ddc-alert">'.$tr($pickerIssue).'</p>';
            if ($gedReady && !$pickerIssue && $linkedAt) { ?>
                <details><summary><?= $tr('DdcOptionalGed') ?></summary><p><?= $tr('DdcPermanent') ?></p>
                <?php $out($base.'/picker/index.php','DdcImportTitle'); ?></details>
            <?php }
            if ($account) $copy('DdcShare',$account); ?>
            <p><a href="<?= $esc($self) ?>?step=7"><?= $tr('DdcRefreshTests') ?> ↻</a></p>
        <?php } else {
            $start('finish',0);
            $cloud('auth/audience','DdcAudience'); ?>
            <p><?= $tr('DdcModeHelp') ?></p>
            <?php foreach (Wizard::MODES as $v=>$label) { ?>
                <label><input type="radio" name="publication" value="<?= $v ?>" <?= $mode === $v ? 'checked' : '' ?>> <?= $tr($label) ?></label>
            <?php } ?>
            <p><?= $publication ?></p>
            <p class="ddc-alert"><?= $tr('DdcTesting') ?></p><p><?= $tr('DdcProduction') ?></p>
            <?php if (str_ends_with('.'.strtolower((string) parse_url($origin,PHP_URL_HOST)),'.doliasso.org')) { ?>
                <div class="ddc-panel"><h3>DoliAsso</h3><p><?= $tr('DdcDoliasso') ?></p>
                <?php $out('https://www.doliasso.org/contact.php','DdcDoliSupport'); $copy('DdcSupport',$langs->transnoentitiesnoconv('DdcDoliRequest')); ?></div>
            <?php } ?>
        <?php } ?>
        <details><summary><?= $tr('DdcWhere') ?></summary>
            <p><?= $tr('DdcHint'.$step) ?></p>
            <?php if ($step === 7) echo '<p>'.$tr('DdcPickerError').'</p><p>HTTP 403 · '.$tr('DdcScopeDeniedHelp').'</p>'; ?>
        </details>
        <div class="ddc-footer">
            <?php if (in_array($step,[2,3,4,6,8],true)) {
                if ($step !== 6 || ($usable && $clientId)) $button($step === 8 ? 'DdcFinish' : 'DdcContinue');
                echo '</div></form><div class="ddc-footer">';
            } elseif ($step !== 5) $go($step+1,'DdcNext',true);
            if ($step > 1) $go($step-1,'DdcPrev');
            else echo '<a href="'.$esc($self).'?welcome=1">'.$tr('DdcPrev').'</a>';
            $start('navigate',$step); ?>
            <input type="hidden" name="pause" value="1"><?php $button('DdcPause',false); ?></form>
            <?php if (in_array($step,[5,6],true)) $go($step+1,'DdcReadNext'); ?>
        </div>
    </section>
</div>
<?php } ?>
