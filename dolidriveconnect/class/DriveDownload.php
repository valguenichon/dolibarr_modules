<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

/** A single explicitly selected binary file. Never follow a URL returned by Drive or Picker. */
final class DriveDownload
{
    private string $url;
    private array $headers;

    public function __construct(private string $id, string $key, string $access)
    {
        foreach ($key === '' ? [$id] : [$id, $key] as $value) {
            if (!preg_match('/^[a-zA-Z0-9_-]{1,256}$/D', $value)) {
                throw new Failure('DdcInvalidSelection');
            }
        }
        $this->url = 'https://www.googleapis.com/drive/v3/files/'.$id.'?supportsAllDrives=true&';
        $this->headers = ['Authorization: Bearer '.$access];
        if ($key !== '') {
            $this->headers[] = 'X-Goog-Drive-Resource-Keys: '.$id.'/'.$key;
        }
    }

    private function get(string $query, callable $write): void
    {
        $curl = curl_init($this->url.$query);
        if (!$curl || !curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => $this->headers, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 35, CURLOPT_FAILONERROR => true,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => $write,
        ])) {
            throw new Failure('DdcCurlFail');
        }
        $success = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status !== 200 || !$success) {
            throw new Failure(match ($status) {
                401 => 'DdcRefreshNeeded', 403 => 'DdcPermissionDenied', 404 => 'DdcMissingFile',
                429 => 'DdcQuota', default => 'DdcTransferFailed',
            });
        }
    }

    public function metadata(int $maxBytes, string $version): array
    {
        $json = '';
        $this->get('fields=id,name,mimeType,size,version,trashed,capabilities(canDownload),sha256Checksum,md5Checksum',
            static function ($ch, string $part) use (&$json): int {
                if (strlen($json) + strlen($part) > 65536) return 0;
                $json .= $part;
                return strlen($part);
            });
        $file = json_decode($json, true);
        if (($file['id'] ?? '') !== $this->id || !is_string($file['name'] ?? null)
            || !is_string($file['mimeType'] ?? null) || ($file['trashed'] ?? true) !== false
            || ($file['capabilities']['canDownload'] ?? false) !== true) {
            throw new Failure('DdcBlocked');
        }
        if (str_starts_with($file['mimeType'], 'application/vnd.google-apps.')) {
            throw new Failure('DdcNative');
        }
        if ($version === '' || $version !== (string) ($file['version'] ?? '')) {
            throw new Failure('DdcSourceChanged');
        }
        $size = (string) ($file['size'] ?? '');
        if (!preg_match('/^[0-9]+$/D', $size) || (int) $size < 1) {
            throw new Failure('DdcEmptySource');
        }
        if ((int) $size > $maxBytes) {
            throw new Failure('DdcTooLarge');
        }
        return $file;
    }

    /** @param resource $stream Private temporary file, automatically removed on close. */
    public function download(array $file, $stream): void
    {
        $remaining = (int) $file['size'];
        $this->get('alt=media', static function ($ch, string $part) use ($stream, &$remaining): int {
            if (strlen($part) > $remaining) return 0;
            $written = fwrite($stream, $part);
            $remaining -= (int) $written;
            return (int) $written;
        });
        if ($remaining !== 0 || !fflush($stream) || !rewind($stream)) {
            throw new Failure('DdcTransferFailed');
        }
        $path = stream_get_meta_data($stream)['uri'];
        foreach (['sha256', 'md5'] as $algo) {
            $checksum = $file[$algo.'Checksum'] ?? '';
            if ($checksum !== '' && !hash_equals($checksum, hash_file($algo, $path))) {
                throw new Failure('DdcSourceChanged');
            }
        }
    }
}
