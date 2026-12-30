<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

final class Diagnostic
{
    // Fixed probes only. Never accept a URL, a proxy or credentials from the form.
    private const PROBES = [
        'oauth2.googleapis.com' => '/token',
        'www.googleapis.com' => '/discovery/v1/apis/drive/v3/rest?fields=name',
    ];

    /** Resolve an existing page first: dol_buildpath cannot find a future callback file. */
    public static function addresses(string $setup): array
    {
        $parts = parse_url($setup);
        $suffix = '/admin/setup.php';
        if (!$parts || !isset($parts['host'], $parts['scheme'], $parts['path'])
            || !in_array($parts['scheme'], ['http', 'https'], true)
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts))
            || !filter_var($setup, FILTER_VALIDATE_URL) || !str_ends_with($parts['path'], $suffix)) {
            return ['', ''];
        }
        $origin = $parts['scheme'].'://'.$parts['host'];
        if (isset($parts['port']) && $parts['port'] !== ($parts['scheme'] === 'https' ? 443 : 80)) {
            $origin .= ':'.$parts['port'];
        }
        return [$origin, $origin.substr($parts['path'], 0, -strlen($suffix)).'/oauth/callback.php'];
    }

    public static function bytes(string $value): int
    {
        if (!preg_match('/^([0-9]+)\s*([KMG]?)$/iD', trim($value), $m)) {
            return 0;
        }
        return (int) min(PHP_INT_MAX, (int) $m[1] * ([''=>1,'K'=>1024,'M'=>1048576,'G'=>1073741824][strtoupper($m[2])]));
    }

    public static function hasCurl(): bool
    {
        foreach (['curl_init','curl_exec','curl_setopt_array','curl_getinfo','curl_errno','curl_version'] as $name) {
            if (!function_exists($name)) {
                return false;
            }
        }
        return in_array('https', curl_version()['protocols'] ?? [], true);
    }

    /** Each row is [label, state, detail key, optional translation value]. */
    public static function local(bool $database, string $origin): array
    {
        $secure = isHTTPS() && str_starts_with($origin, 'https://');
        $storage = is_dir(DOL_DATA_ROOT) && is_writable(DOL_DATA_ROOT);
        $sodium = function_exists('sodium_crypto_secretbox') && function_exists('sodium_crypto_secretbox_open');
        $uploads = filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN)
            && (int) ini_get('max_file_uploads') > 0 && self::bytes((string) ini_get('upload_max_filesize')) > 0;
        $limits = ini_get('upload_max_filesize').' / '.ini_get('post_max_size').' / '.ini_get('max_file_uploads');
        return [
            ['Dolibarr', version_compare(DOL_VERSION, '22.0.0', '>=') ? 'ok' : 'error', 'DdcVersion', DOL_VERSION],
            ['PHP', version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'error', 'DdcVersion', PHP_VERSION],
            ['HTTPS', $secure ? 'ok' : 'error', $secure ? 'DdcSecure' : 'DdcHttp'],
            ['DdcDatabase', $database ? 'ok' : 'error', $database ? 'DdcDbOk' : 'DdcDbFail'],
            ['cURL', self::hasCurl() ? 'ok' : 'error', self::hasCurl() ? 'DdcCurlOk' : 'DdcCurlFail'],
            ['DdcCrypto', $sodium ? 'ok' : 'error', $sodium ? 'DdcCryptoOk' : 'DdcCryptoFail', 'Sodium'],
            ['DdcMime', class_exists('finfo') ? 'ok' : 'error', class_exists('finfo') ? 'DdcMimeOk' : 'DdcMimeFail'],
            ['DdcStorage', $storage ? 'ok' : 'warn', $storage ? 'DdcStorageOk' : 'DdcStorageFail'],
            ['DdcGed', isModEnabled('ecm') ? 'ok' : 'warn', isModEnabled('ecm') ? 'DdcGedOk' : 'DdcGedFail'],
            ['DdcUpload', $uploads ? 'ok' : 'warn', $uploads ? 'DdcLimits' : 'DdcUploadFail', $limits],
        ];
    }

    public static function network(): array
    {
        $rows = [];
        foreach (self::PROBES as $host => $path) {
            $result = ['error', 'DdcCurlFail'];
            if (self::hasCurl()) {
                try {
                    $result = self::probe('https://'.$host.$path);
                } catch (\Throwable $e) {
                    $result = ['error', 'DdcProbeFail'];
                }
            }
            $rows[] = array_merge([$host], $result);
        }
        return $rows;
    }

    private static function probe(string $url): array
    {
        $oauth = $url === 'https://oauth2.googleapis.com/token';
        $handle = curl_init($url);
        if (!$handle || !curl_setopt_array($handle, [
            // The public Drive discovery endpoint accepts GET but may reject HEAD.
            CURLOPT_NOBODY => $oauth,
            CURLOPT_WRITEFUNCTION => static fn($handle, $data) => strlen($data),
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        ])) {
            return ['error', 'DdcProbeFail'];
        }
        if (curl_exec($handle) === false) {
            $errno = curl_errno($handle);
            $key = match ($errno) {
                5, 6 => 'DdcDns', 7 => 'DdcRefused', 28 => 'DdcTimeout',
                35, 51, 60, 77 => 'DdcTls', default => 'DdcTransport',
            };
            return ['error', $key, (string) $errno];
        }
        $code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        // /token expects a POST. A method refusal still confirms the HTTPS exchange.
        if ($oauth && in_array($code, [400, 404, 405], true)) {
            return ['ok', 'DdcHeadOnly', (string) $code];
        }
        $expected = $code >= 200 && $code < 300;
        return [$expected ? 'ok' : 'warn', $expected ? 'DdcReachable' : 'DdcUnexpected', (string) $code];
    }
}
