<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

require_once __DIR__.'/Configuration.php';

final class Picker
{
    /** Keep the browser key in the encrypted client record, distinct from its OAuth secret. */
    public static function changeKey(Vault $vault, ?string $key, string $revision): void
    {
        $client = $vault->read(0) ?? throw new Failure('DdcNoClient');
        $client['authStamp'] ??= $client['revision'];
        if ($key === null) {
            unset($client['picker']);
        } elseif (!preg_match('/^AIza[A-Za-z0-9_-]{35}$/D', $key) || hash_equals($client['secret'], $key)) {
            throw new Failure('DdcPickerInvalid');
        } else {
            $client['picker'] = $key;
        }
        $vault->write(0, $client, $revision);
    }

    /** Format and presence only. API and referrer restrictions are enforced by Google. */
    public static function issue(?array $client, string $number): string
    {
        if (!$client) {
            return 'DdcNoClient';
        }
        if (!empty($client['picker']) && hash_equals($client['secret'], $client['picker'])) {
            return 'DdcPickerInvalid';
        }
        if (empty($client['picker'])) {
            return 'DdcPickerMissing';
        }
        if ($number === '' || !Configuration::valid('', $number)) {
            return 'DdcPickerNumber';
        }
        return '';
    }

    public static function settings(Vault $vault, Configuration $config): array
    {
        $client = $vault->read(0);
        $project = $config->read() ?? throw new Failure('DdcStorageError');
        $issue = self::issue($client, $project[1]);
        if ($issue !== '') {
            throw new Failure($issue);
        }
        return ['appId' => $project[1], 'key' => $client['picker']];
    }
}
