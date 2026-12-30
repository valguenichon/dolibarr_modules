<?php
// SPDX-License-Identifier: GPL-3.0-or-later
if (!defined('DDC_PAGE') || DDC_PAGE !== 'admin') exit;
use DoliDriveConnect\Connection;
$self .= '?view=advanced';
?>
    <div class="ddc-grid">
        <section>
            <h2><?= $tr('DdcDiagnostic') ?></h2>
            <div class="ddc-summary"><?= $tr('DdcSummary', $counts['ok'] ?? 0, count($checks)) ?></div>
            <?php $rows($checks); ?>
            <div class="ddc-test" id="ddc-network">
                <h3><?= $tr('DdcNetwork') ?></h3>
                <p><?= $tr('DdcNetworkInfo') ?></p>
                <?php if ($network) { $rows($network); } ?>
                <form method="post" action="<?= $esc($self) ?>#ddc-network">
                    <input type="hidden" name="token" value="<?= $esc(newToken()) ?>">
                    <input type="hidden" name="ddc_action" value="network">
                    <button type="submit"><?= $tr($network ? 'DdcRetry' : 'DdcTest') ?></button>
                </form>
            </div>
        </section>
        <div class="ddc-stack">
            <?php if ($available && $clientId) { ?>
                <section id="ddc-picker">
                    <h2>Google Picker</h2>
                    <p class="ddc-note"><?= $tr($pickerIssue ?: 'DdcPickerConfigured') ?></p>
                    <p><?= $tr('DdcKeyHelp') ?></p>
                    <code><?= $esc($origin) ?>/*</code>
                    <details <?= $hasPickerKey ? '' : 'open' ?>>
                        <summary><?= $tr($hasPickerKey ? 'DdcUpdateKey' : 'DdcAddKey') ?></summary>
                        <form method="post" action="<?= $esc($self) ?>" autocomplete="off">
                            <input type="hidden" name="token" value="<?= $esc(newToken()) ?>">
                            <input type="hidden" name="revision" value="<?= $esc($revision) ?>">
                            <input type="hidden" name="ddc_action" value="picker">
                            <label for="ddc-picker-key"><?= $tr('DdcKeyLabel') ?></label>
                            <input id="ddc-picker-key" type="password" name="ddc_picker_key" autocomplete="new-password" maxlength="128" required spellcheck="false">
                            <div class="ddc-actions"><button type="submit" class="ddc-primary"><?= $tr('DdcSaveKey') ?></button></div>
                        </form>
                        <?php if ($hasPickerKey) { ?>
                            <form method="post" action="<?= $esc($self) ?>">
                                <input type="hidden" name="token" value="<?= $esc(newToken()) ?>">
                                <input type="hidden" name="revision" value="<?= $esc($revision) ?>">
                                <div class="ddc-actions"><button type="submit" name="ddc_action" value="unkey"><?= $tr('DdcRemoveKey') ?></button></div>
                            </form>
                        <?php } ?>
                    </details>
                </section>
            <?php } ?>
            <section id="ddc-client">
                <h2><?= $tr('DdcWebClient') ?></h2>
                <?php if ($oauthError) { ?><p class="ddc-error" role="alert"><?= $tr($oauthError) ?></p><?php } ?>
                <?php if ($available) { ?>
                    <p><?= $tr('DdcClientHelp') ?></p>
                    <p><?= $tr('DdcAdminScope') ?></p>
                    <code><?= $esc(Connection::SCOPE) ?></code>
                    <?php if ($clientId) { ?>
                        <p class="ddc-note"><?= $tr('DdcClientStatus', $linkCount) ?></p>
                        <div class="ddc-actions"><a class="ddc-open" href="<?= $esc(dol_buildpath('/dolidriveconnect/oauth/account.php', 1)) ?>"><?= $tr('DdcAccount') ?></a></div>
                    <?php } ?>
                    <details <?= $clientId ? '' : 'open' ?>>
                        <summary><?= $tr($clientId ? 'DdcEditClient' : 'DdcNewClient') ?></summary>
                        <form method="post" action="<?= $esc($self) ?>" autocomplete="off">
                            <input type="hidden" name="token" value="<?= $esc(newToken()) ?>">
                            <input type="hidden" name="ddc_action" value="client">
                            <input type="hidden" name="revision" value="<?= $esc($revision) ?>">
                            <label for="ddc-client-id"><?= $tr('DdcClientId') ?></label>
                            <input id="ddc-client-id" type="text" name="ddc_client" maxlength="255" required spellcheck="false" value="<?= $esc($clientId) ?>" placeholder="…apps.googleusercontent.com">
                            <label for="ddc-secret"><?= $tr('DdcSecret') ?></label>
                            <input id="ddc-secret" type="password" name="ddc_secret" autocomplete="new-password" maxlength="256" required>
                            <div class="ddc-actions"><button type="submit" class="ddc-primary"><?= $tr('DdcSaveClient') ?></button></div>
                        </form>
                    </details>
                <?php } ?>
                <?php if ($revision !== '') { ?>
                    <details>
                        <summary><?= $tr('DdcClear') ?></summary>
                        <p><?= $tr('DdcClearInfo', $linkCount) ?></p>
                        <form method="post" action="<?= $esc($self) ?>">
                            <input type="hidden" name="token" value="<?= $esc(newToken()) ?>">
                            <input type="hidden" name="ddc_action" value="clear">
                            <input type="hidden" name="revision" value="<?= $esc($revision) ?>">
                            <label><input type="checkbox" name="confirm_ddc" value="yes" required> <?= $tr('DdcConfirmClear') ?></label>
                            <div class="ddc-actions"><button type="submit"><?= $tr('DdcClear') ?></button></div>
                        </form>
                    </details>
                <?php } ?>
            </section>
            <section>
                <h2><?= $tr('DdcAddresses') ?></h2>
                <p><?= $tr('DdcAddressInfo') ?></p>
                <?php if ($origin === '') { ?>
                    <p class="ddc-error"><?= $tr('DdcNoUrl') ?></p>
                <?php } else { ?>
                    <?php foreach (['DdcOrigin' => $origin, 'DdcRedirect' => $callback] as $key => $url) { ?>
                        <div class="ddc-line">
                            <strong><?= $tr($key) ?></strong>
                            <button type="button" class="ddc-copy" data-success="<?= $tr('DdcCopied') ?>" data-manual="<?= $tr('DdcManual') ?>" aria-live="polite" hidden><?= $tr('DdcCopy') ?></button>
                        </div>
                        <code><?= $esc($url) ?></code>
                    <?php } ?>
                    <p class="ddc-note"><?= $tr('DdcCompare') ?></p>
                <?php } ?>
            </section>
            <section>
                <h2><?= $tr('DdcProject') ?></h2>
                <p><?= $tr('DdcOptional') ?></p>
                <?php if ($notice) { ?><p class="ddc-error" role="alert"><?= $tr($notice) ?></p><?php } ?>
                <form method="post" action="<?= $esc($self) ?>" autocomplete="off">
                    <input type="hidden" name="token" value="<?= $esc(newToken()) ?>">
                    <input type="hidden" name="ddc_action" value="save">
                    <label for="ddc-id"><?= $tr('DdcId') ?></label>
                    <input id="ddc-id" type="text" name="project_id" maxlength="30" value="<?= $esc($project) ?>" placeholder="exemple-drive">
                    <label for="ddc-number"><?= $tr('DdcNumber') ?></label>
                    <input id="ddc-number" type="text" name="project_number" inputmode="numeric" maxlength="20" value="<?= $esc($number) ?>" placeholder="123456789012">
                    <div class="ddc-actions">
                        <button class="ddc-primary" type="submit"><?= $tr('DdcSave') ?></button>
                        <a href="<?= $esc($console) ?>" target="_blank" rel="noopener noreferrer"><?= $tr('DdcClients') ?> <span class="fas fa-external-link-alt" aria-hidden="true"></span></a>
                    </div>
                </form>
            </section>
        </div>
    </div>
