<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

interface Transport
{
    public function token(array $fields): array;
    public function revoke(string $token): void;
}

final class Google implements Transport
{
    public function token(array $fields): array
    {
        return $this->post('token', $fields);
    }

    public function revoke(string $token): void
    {
        $this->post('revoke', ['token' => $token]);
    }

    private function post(string $endpoint, array $fields): array
    {
        if (!Diagnostic::hasCurl()) {
            throw new Failure('DdcCurlFail');
        }
        $curl = curl_init('https://oauth2.googleapis.com/'.$endpoint);
        $body = '';
        if (!$curl || !curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields, '', '&', PHP_QUERY_RFC3986),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $part) use (&$body): int {
                if (strlen($body) + strlen($part) > 65536) {
                    return 0;
                }
                $body .= $part;
                return strlen($part);
            },
        ]) || curl_exec($curl) === false) {
            throw new Failure('DdcUnavailable');
        }
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $data = json_decode($body, true);
        if ($status === 200 && $endpoint === 'revoke') {
            return [];
        }
        if ($status === 200 && is_array($data) && !isset($data['error'])) {
            return $data;
        }
        if ($status >= 500 || $status === 429) {
            throw new Failure('DdcUnavailable');
        }
        throw new Failure(match ($data['error'] ?? '') {
            'invalid_grant' => 'DdcGrant',
            'invalid_client', 'unauthorized_client' => 'DdcBadClient',
            'invalid_scope' => 'DdcScope',
            'redirect_uri_mismatch' => 'DdcBadRedirect',
            default => 'DdcRejected',
        });
    }
}
