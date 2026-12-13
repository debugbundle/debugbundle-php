<?php

declare(strict_types=1);

namespace DebugBundle;

/** Single-event request bodies for a trusted application queue. */
final class SecurityEvents
{
    private readonly ?string $key;
    private readonly int $version;
    private readonly string $tenant;
    private readonly bool $ready;

    public function __construct(
        #[\SensitiveParameter] ?string $key = null,
        ?int $version = null,
        ?string $tenant = null
    ) {
        if ($key === null && $version === null && $tenant === null) {
            $this->key = null;
            $this->version = 0;
            $this->tenant = '';
            $this->ready = true;
            return;
        }
        $validKey = $key !== null && preg_match('/\A[a-f0-9]{64}\z/', $key) === 1;
        $validVersion = $version !== null && $version >= 1 && $version <= 65535;
        $validTenant = $tenant !== null && self::valid($tenant);
        if ($validKey && $validVersion && $validTenant) {
            $this->key = pack('H*', $key);
            $this->version = $version;
            $this->tenant = $tenant;
            $this->ready = true;
            return;
        }
        $this->key = null;
        $this->version = 0;
        $this->tenant = '';
        $this->ready = false;
    }

    public function isReady(): bool
    {
        return $this->ready;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['version' => $this->version];
    }

    public function signInFailed(?string $accountRef = null): ?string
    {
        return $this->body('auth.sign_in_failed', 'account', $accountRef);
    }

    public function accessDenied(string $actorRef, string $action): ?string
    {
        if (!in_array($action, ['data_export', 'role_change', 'api_key_create'], true)) {
            return null;
        }
        return $this->body('admin.action_denied', 'actor', $actorRef, $action);
    }

    public function frameworkDecision(string $action): ?string
    {
        if (!in_array($action, ['sign_in_failed', 'access_denied', 'account_locked', 'csrf_rejected'], true)) {
            return null;
        }
        return $this->body('framework.decision', 'framework', null, $action);
    }

    public function credentialRevokedUse(string $credentialRef): ?string
    {
        return $this->body('auth.revoked_credential_presented', 'credential', $credentialRef);
    }

    private static function valid(string $id): bool
    {
        return preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/', $id) === 1;
    }

    private function body(string $name, string $purpose, ?string $id, ?string $action = null): ?string
    {
        if (!$this->ready) {
            return null;
        }
        try {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
            $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
            $event = [
                'name' => $name, 'schema_version' => 1,
                'event_id' => vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4)),
                'occurred_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ];
            if ($action !== null) {
                $event['action'] = $action;
            }
            if ($id !== null) {
                if ($this->key === null || !self::valid($id)) {
                    return null;
                }
                $input = implode("\0", ['debugbundle.security.v1', (string) $this->version, $purpose, $this->tenant, $id]);
                $event[$purpose . '_ref'] = ['key_version' => $this->version, 'digest' => hash_hmac('sha256', $input, $this->key)];
            }
            return json_encode(['events' => [$event]], JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
    }
}
