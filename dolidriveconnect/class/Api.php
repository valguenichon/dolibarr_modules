<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

require_once __DIR__.'/Web.php';
require_once __DIR__.'/Wizard.php';
require_once __DIR__.'/Picker.php';
require_once __DIR__.'/ImportFile.php';

/** Optional local API. Call after main.inc.php, while the user's session is open. */
final class Api
{
    public const VERSION = 1;
    private const LIMITS = ['maxFiles' => 100, 'maxFileBytes' => 26214400, 'maxTotalBytes' => 104857600];

    /** Entity validation only. Never read a personal grant or contact Google. */
    public static function isConfigured(): bool
    {
        global $db, $conf;
        try {
            return isModEnabled('dolidriveconnect')
                && Wizard::validated($db, (int) $conf->entity, Web::addresses(), Web::vault());
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function status(): string
    {
        global $db, $user, $conf;
        if (!isModEnabled('dolidriveconnect')) return 'disabled';
        if (!Web::allowed()) return 'denied';
        try {
            $vault = Web::vault();
            Picker::settings($vault, new Configuration($db, (int) $conf->entity));
            $link = $vault->read((int) $user->id);
            if (!$link) return 'unlinked';
            return Connection::compatible($link) ? 'ready' : 'consent';
        } catch (\Throwable $e) {
            return 'unavailable';
        }
    }

    public static function supports(string $feature): bool
    {
        return in_array($feature, ['directPicker', 'dolidriveconnect:open', 'progressive', 'dolidriveconnect:file'], true);
    }

    /** Throws on invalid configuration. Never broaden a consumer's stated restrictions. */
    public static function options(array $options): array
    {
        if (array_diff(array_keys($options), ['label', 'accept', 'directPicker', 'progressive', ...array_keys(self::LIMITS)])
            || (array_key_exists('progressive', $options) && !is_bool($options['progressive']))
            || (array_key_exists('directPicker', $options) && !is_bool($options['directPicker']))
            || !is_string($options['label'] ?? null) || trim($options['label']) === ''
            || strlen($options['label']) > 120 || preg_match('/[<>\p{Cc}\p{Cf}]/u', $options['label']) !== 0
            || !is_array($options['accept'] ?? null) || !$options['accept'] || !array_is_list($options['accept'])) {
            throw new \InvalidArgumentException('DoliDrive Connect: invalid options');
        }
        foreach ($options['accept'] as $ext) {
            if (!in_array($ext, ImportFile::extensions(), true)) {
                throw new \InvalidArgumentException('DoliDrive Connect: unsupported extension');
            }
        }
        $options['accept'] = array_values(array_unique($options['accept']));
        $options += ['directPicker' => false, 'progressive' => false] + self::LIMITS;
        foreach (self::LIMITS as $field => $max) {
            if (!is_int($options[$field]) || $options[$field] < 1 || $options[$field] > $max) {
                throw new \InvalidArgumentException('DoliDrive Connect: '.$field);
            }
        }
        $options['maxFileBytes'] = min($options['maxFileBytes'], $options['maxTotalBytes']);
        return $options;
    }

    /** Render an optional button. The caller must enforce its own business permissions. */
    public static function button(string $module, array $options): string
    {
        global $user, $conf, $langs;
        if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $module) || !isModEnabled($module)
            || session_status() !== PHP_SESSION_ACTIVE || self::status() !== 'ready') return '';
        $options = self::options($options);
        $langs->load('dolidriveconnect@dolidriveconnect');
        $requests = $_SESSION['ddc_requests'] ?? [];
        $requests = array_filter($requests, static fn($r) => $r['until'] > time());
        $id = bin2hex(random_bytes(16));
        $requests[$id] = ['module' => $module, 'user' => (int) $user->id, 'entity' => (int) $conf->entity,
            'until' => time() + 3600, 'options' => $options];
        $_SESSION['ddc_requests'] = array_slice($requests, -32, null, true);
        $esc = static fn($value) => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $asset = static fn($path) => $esc(dol_buildpath('/dolidriveconnect/'.$path, 1));
        $tr = static fn($key) => $esc($langs->transnoentitiesnoconv($key));
        return '<button type="button" class="butAction ddc-source" disabled data-ddc-v1="'.$id.'"'
            .' data-ddc-page="'.$asset('picker/index.php').'" data-ddc-close="'.$tr('DdcClosePicker').'"'
            .' data-ddc-error="'.$tr('DdcApiFailure').'" data-ddc-policy="'.$esc(json_encode($options, JSON_THROW_ON_ERROR)).'">'
            .$tr('DdcFromDrive').'</button>'
            .'<script type="module" nonce="'.$esc(getNonce()).'" src="'.$asset('js/api.js').'?v=0.9.0"></script>';
    }

    /** A reference is reusable from the parent form. Each picker has its own one-shot message port. */
    public static function request(string $id): array
    {
        global $user, $conf;
        $r = $_SESSION['ddc_requests'][$id] ?? null;
        if (!$r || $r['until'] <= time() || $r['user'] !== (int) $user->id || $r['entity'] !== (int) $conf->entity
            || !isModEnabled($r['module']) || !Web::allowed()) {
            throw new Failure('DdcApiFailure');
        }
        return $r['options'];
    }
}
