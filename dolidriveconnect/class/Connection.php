<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

final class Connection
{
    public const SCOPE = 'https://www.googleapis.com/auth/drive.file';

    public function __construct(private Vault $vault, private Transport $google,
        private int $entity, private int $userId, private string $redirect)
    {
        if ($userId < 1 || $entity < 1 || !str_starts_with($redirect, 'https://')) {
            throw new Failure('DdcHttpsRequired');
        }
    }

    private function client(): array
    {
        return $this->vault->read(0) ?? throw new Failure('DdcNoClient');
    }

    public static function saveClient(Vault $vault, string $id, string $secret, string $revision): void
    {
        if (!preg_match('/^[0-9]+-[a-zA-Z0-9_-]+\.apps\.googleusercontent\.com$/D', $id)
            || strlen($id) > 255 || !preg_match('/^[a-zA-Z0-9_-]{12,256}$/D', $secret)) {
            throw new Failure('DdcClientFormat');
        }
        $old = $vault->read(0);
        $client = ['id' => $id, 'secret' => $secret, 'authStamp' => bin2hex(random_bytes(16))];
        if (($old['id'] ?? '') === $id && isset($old['picker'])) {
            if (hash_equals($old['picker'], $secret)) {
                throw new Failure('DdcClientFormat');
            }
            $client['picker'] = $old['picker'];
        }
        $vault->write(0, $client, $revision);
    }

    private static function url64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function compatible(array $link): bool
    {
        return ($link['scope'] ?? null) === self::SCOPE;
    }

    public function start(array &$session, string $replaceRevision = ''): string
    {
        $client = $this->client();
        $link = $this->vault->read($this->userId);
        if ($link && self::compatible($link)) {
            throw new Failure('DdcAlready');
        }
        // Only a consent form for this exact legacy connection may replace it.
        if (($link['revision'] ?? '') !== $replaceRevision) {
            throw new Failure('DdcChanged');
        }
        $state = bin2hex(random_bytes(32));
        $verifier = self::url64(random_bytes(48));
        $session['ddc_oauth'] = [
            'state' => $state, 'verifier' => $verifier, 'until' => time() + 600,
            'user' => $this->userId, 'entity' => $this->entity, 'revision' => $client['revision'],
            'redirect' => $this->redirect, 'scope' => self::SCOPE, 'replace' => $replaceRevision,
        ];
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $client['id'], 'response_type' => 'code', 'redirect_uri' => $this->redirect,
            'scope' => self::SCOPE, 'access_type' => 'offline', 'prompt' => 'select_account consent',
            'include_granted_scopes' => 'false', 'state' => $state,
            'code_challenge' => self::url64(hash('sha256', $verifier, true)), 'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function finish(array &$session, array $query): void
    {
        $pending = $session['ddc_oauth'] ?? null;
        if (!$pending || !is_string($query['state'] ?? null) || !hash_equals($pending['state'], $query['state'])) {
            throw new Failure('DdcState');
        }
        unset($session['ddc_oauth']);
        if (($pending['scope'] ?? null) !== self::SCOPE || !is_string($pending['replace'] ?? null)
            || $pending['until'] <= time() || $pending['user'] !== $this->userId || $pending['entity'] !== $this->entity
            || $pending['redirect'] !== $this->redirect) {
            throw new Failure('DdcState');
        }
        if (isset($query['error'])) {
            throw new Failure(match ($query['error']) {
                'access_denied' => 'DdcDenied', 'invalid_scope' => 'DdcScope',
                'redirect_uri_mismatch' => 'DdcBadRedirect', default => 'DdcRejected',
            });
        }
        $code = $query['code'] ?? null;
        if (!is_string($code) || $code === '' || strlen($code) > 4096) {
            throw new Failure('DdcState');
        }
        $client = $this->client();
        if ($pending['revision'] !== $client['revision'] || $this->vault->revision($this->userId) !== $pending['replace']) {
            throw new Failure('DdcChanged');
        }
        $response = $this->google->token([
            'client_id' => $client['id'], 'client_secret' => $client['secret'],
            'grant_type' => 'authorization_code', 'redirect_uri' => $this->redirect,
            'code' => $code, 'code_verifier' => $pending['verifier'],
        ]);
        // Require an entirely new grant. No old token may be inherited across accounts or scopes.
        $this->store($client, $response, $pending['replace'], null);
    }

    private function store(array $client, array $data, string $expected, ?array $old): array
    {
        // A refresh may omit the unchanged scope or refresh token. Never merge two grants.
        $scope = array_key_exists('scope', $data) ? $data['scope'] : ($old['scope'] ?? '');
        if (!is_string($scope) || trim($scope) !== self::SCOPE) {
            throw new Failure('DdcScope');
        }
        $refresh = $data['refresh_token'] ?? ($old['refresh'] ?? '');
        if (!is_string($refresh) || $refresh === '' || strlen($refresh) > 8192) {
            throw new Failure('DdcNoRefresh');
        }
        $access = $data['access_token'] ?? null;
        $ttl = filter_var($data['expires_in'] ?? null, FILTER_VALIDATE_INT);
        if (!is_string($access) || $access === '' || strlen($access) > 8192 || !is_string($data['token_type'] ?? null)
            || strcasecmp($data['token_type'], 'Bearer') !== 0 || !$ttl || $ttl < 1 || $ttl > 86400) {
            throw new Failure('DdcRejected');
        }
        $link = [
            'scope' => self::SCOPE, 'access' => $access, 'refresh' => $refresh,
            'expires' => time() + $ttl, 'since' => $old['since'] ?? time(), 'renewed' => time(),
        ];
        $this->vault->write($this->userId, $link, $expected, $client['revision']);
        return $link;
    }

    /** Server-side only. Refresh on demand one minute before expiry. */
    public function accessToken(bool $force = false): string
    {
        $client = $this->client();
        $link = $this->vault->read($this->userId) ?? throw new Failure('DdcNotLinked');
        if (!self::compatible($link)) {
            throw new Failure('DdcConsentRequired');
        }
        if (!$force && $link['expires'] > time() + 60) {
            return $link['access'];
        }
        try {
            $data = $this->google->token([
                'client_id' => $client['id'], 'client_secret' => $client['secret'],
                'grant_type' => 'refresh_token', 'refresh_token' => $link['refresh'],
            ]);
            return $this->store($client, $data, $link['revision'], $link)['access'];
        } catch (Failure $e) {
            if ($e->getMessage() === 'DdcGrant') {
                $this->vault->write($this->userId, null, $link['revision']);
                throw new Failure('DdcExpired');
            }
            throw $e;
        }
    }

    public function disconnect(bool $revoke, string $revision): void
    {
        if ($revision === '' || $revision !== $this->vault->revision($this->userId)) {
            throw new Failure('DdcChanged');
        }
        if ($revoke) {
            $link = $this->vault->read($this->userId);
            if (!$link || $link['revision'] !== $revision) {
                throw new Failure('DdcChanged');
            }
            try {
                $this->google->revoke($link['refresh']);
            } catch (Failure $e) {
                throw new Failure('DdcRevokeFailed');
            }
        }
        $this->vault->write($this->userId, null, $revision);
    }
}
