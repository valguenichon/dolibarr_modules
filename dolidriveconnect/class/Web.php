<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

require_once __DIR__.'/Diagnostic.php';
require_once __DIR__.'/Vault.php';
require_once __DIR__.'/Google.php';
require_once __DIR__.'/Connection.php';

final class Web
{
    public static function allowed(bool $admin = false): bool
    {
        global $user;
        return !empty($user->id) && empty($user->socid) && isModEnabled('dolidriveconnect')
            && (!empty($user->admin) || (!$admin && $user->hasRight('dolidriveconnect', 'connect')));
    }

    public static function guard(bool $admin = false): void
    {
        global $langs;
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        if (!self::allowed($admin)
            || ($_SERVER['REQUEST_METHOD'] === 'POST' && (!is_string($_POST['token'] ?? null)
                || currentToken() === '' || !hash_equals(currentToken(), $_POST['token'])))) {
            http_response_code(403);
            accessforbidden();
            exit;
        }
        $langs->loadLangs(['admin', 'dolidriveconnect@dolidriveconnect']);
    }

    public static function addresses(): array
    {
        return Diagnostic::addresses(dol_buildpath('/dolidriveconnect/admin/setup.php', 3));
    }

    public static function vault(): Vault
    {
        global $db, $conf, $dolibarr_main_dolcrypt_key;
        if (!isHTTPS() || !str_starts_with(self::addresses()[1], 'https://')) {
            throw new Failure('DdcHttpsRequired');
        }
        $key = getenv('DOLIDRIVECONNECT_KEY');
        if ($key === false) {
            $key = !empty($dolibarr_main_dolcrypt_key) ? $dolibarr_main_dolcrypt_key : ($conf->file->instance_unique_id ?? '');
        }
        return new Vault($db, (int) $conf->entity, (string) $key);
    }

    public static function connection(Vault $vault): Connection
    {
        global $conf, $user;
        return new Connection($vault, new Google(), (int) $conf->entity, (int) $user->id, self::addresses()[1]);
    }

    public static function post(string $key): string
    {
        return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }

    public static function message(\Throwable $e): string
    {
        return $e instanceof Failure ? $e->getMessage() : 'DdcInternal';
    }

    public static function redirect(string $page, string $key, bool $error = false): never
    {
        global $langs;
        setEventMessages($langs->trans($key), null, $error ? 'errors' : 'mesgs');
        header('Location: '.dol_buildpath('/dolidriveconnect/'.$page, 1), true, 303);
        exit;
    }
}
