<?php

declare(strict_types=1);

namespace DebugBundle;

/** Mandatory, bounded protection for application-owned telemetry fields. */
final class TelemetryPrivacy
{
    private const MAX_BYTES = 262144;
    private const REDACTED = '[REDACTED]';

    /** @var list<string> */
    private const KEYS = [
        'authorization', 'proxyauthorization', 'cookie', 'setcookie', 'creditcard',
        'password', 'passwd', 'passphrase', 'pwd', 'secret', 'clientsecret', 'ssn', 'token',
        'apikey', 'xapikey', 'accesstoken', 'refreshtoken', 'privatekey', 'referencekey',
        'sessionid', 'bearer', 'credential', 'credentials', 'basicauth', 'jwt', 'csrf', 'xsrf',
        'signingkey', 'encryptionkey', 'masterkey', 'sshkey', 'pem', 'keystore', 'keychain',
        'recoverycode', 'backupcode', 'cardnumber', 'cvv', 'cvc', 'pin', 'expiry', 'phone',
        'telephone', 'otp', 'verificationcode', 'iban', 'routingnumber', 'accountnumber',
        'bankaccount', 'passport', 'driverslicense', 'connectionstring', 'databaseurl', 'dsn',
        'redisurl', 'mongouri',
    ];

    /** @var array<string, bool> */
    private const BENIGN_METADATA_SUFFIXES = [
        'count' => true, 'length' => true, 'limit' => true, 'budget' => true,
        'required' => true, 'verified' => true, 'enabled' => true, 'configured' => true,
        'consent' => true, 'present' => true, 'at' => true, 'ms' => true,
        'seconds' => true, 'ttl' => true,
    ];

    /** @var array<string, bool> */
    private const BENIGN_METADATA_PREFIXES = ['has' => true, 'is' => true];

    /** @var array<string, bool> */
    private const NON_PAYMENT_EXPIRY_PREFIXES = [
        'cache' => true, 'ttl' => true, 'cert' => true, 'certificate' => true,
        'trial' => true, 'subscription' => true, 'session' => true,
        'lease' => true, 'lock' => true, 'dns' => true,
    ];

    /** @var array<string, array<string, bool>> */
    private const SAFE_ENUM_VALUES_BY_SUFFIX = [
        'samesite' => ['lax' => true, 'strict' => true, 'none' => true],
        'type' => [
            'bearer' => true, 'basic' => true, 'jwt' => true, 'opaque' => true,
            'oauth' => true, 'oauth2' => true, 'api_key' => true, 'session' => true, 'cookie' => true,
        ],
        'status' => [
            'allowed' => true, 'denied' => true, 'forbidden' => true, 'unauthorized' => true,
            'authenticated' => true, 'anonymous' => true, 'unknown' => true, 'expired' => true,
            'revoked' => true, 'valid' => true, 'invalid' => true, 'missing' => true,
            'present' => true, 'active' => true, 'inactive' => true,
        ],
    ];

    /** @var list<string> */
    private const HIGH_CONFIDENCE_TOKENS = [
        // JWTs (header.payload.signature)
        '/\beyJ[A-Za-z0-9_-]{10,}\.eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\b/',
        // AWS access key IDs
        '/\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/',
        // Stripe secret/restricted/webhook keys
        '/\b(?:(?:sk|rk)_(?:live|test)_[0-9A-Za-z]{16,}|whsec_[0-9A-Za-z]{16,})\b/',
        // GitHub PATs & OAuth/App tokens
        '/\b(?:gh[pousr]_[A-Za-z0-9]{36,}|github_pat_[A-Za-z0-9_]{22,})\b/',
        // OpenAI & Anthropic API keys
        '/\bsk-(?:proj-|ant-)[A-Za-z0-9_-]{20,}\b/',
        // Google / Gemini API keys
        '/\bAIza[0-9A-Za-z_-]{35}\b/',
        // Slack tokens
        '/\bxox[bpears]-[0-9A-Za-z-]{10,}\b/',
        // SendGrid API keys
        '/\bSG\.[A-Za-z0-9_-]{22}\.[A-Za-z0-9_-]{43}\b/',
        // Supabase service/personal tokens
        '/\bsbp_[a-f0-9]{40}\b/',
        // Resend API keys
        '/\bre_[A-Za-z0-9_]{20,}\b/',
        // npm & PyPI tokens
        '/\b(?:npm_[A-Za-z0-9]{36}|pypi-[A-Za-z0-9_-]{20,})\b/',
    ];

    /** @var array<string, bool> */
    private const ALREADY_REDACTED_TOKENS = [
        self::REDACTED => true,
        '"' . self::REDACTED . '"' => true,
        "'" . self::REDACTED . "'" => true,
        '%5BREDACTED%5D' => true,
    ];

    /** @var array<string, bool> */
    private const HTTP_DEFAULT_PATH_SCHEMES = [
        'http' => true, 'https' => true, 'ws' => true, 'wss' => true, 'ftp' => true,
    ];

    /** @param array<string, bool> $additionalFields
     *  @param array<string, bool> $exactFields
     */
    public static function protect(mixed $value, array $additionalFields = [], array $exactFields = []): mixed
    {
        if (count($additionalFields) + count($exactFields) > 128) {
            throw new \InvalidArgumentException('unsafe_input');
        }
        $keys = array_fill_keys(self::KEYS, true);
        /** @var array<string, bool> $customKeys */
        $customKeys = [];
        /** @var list<string> $extraSpecial */
        $extraSpecial = [];
        foreach (array_keys($additionalFields) as $field) {
            if (trim($field) === '' || strlen($field) > 64) {
                throw new \InvalidArgumentException('unsafe_input');
            }
            $canonical = self::canonical($field);
            if ($canonical !== '') {
                $keys[$canonical] = true;
                $customKeys[$canonical] = true;
            }
            if (preg_match('/^[A-Za-z0-9_.-]+$/', $field) !== 1) {
                $extraSpecial[] = $field;
            }
        }
        /** @var array<string, bool> $exactMap */
        $exactMap = [];
        /** @var list<string> $exactSpecial */
        $exactSpecial = [];
        foreach (array_keys($exactFields) as $field) {
            if (trim($field) === '' || strlen($field) > 64) {
                throw new \InvalidArgumentException('unsafe_input');
            }
            $trimmed = trim($field);
            $exactMap[strtolower($trimmed)] = true;
            if (preg_match('/^[A-Za-z0-9_.-]+$/', $trimmed) !== 1) {
                $exactSpecial[] = $trimmed;
            }
        }

        $nodes = 0;
        $bytes = 0;
        $result = self::visit($value, $keys, $customKeys, $extraSpecial, $exactMap, $exactSpecial, 0, $nodes, $bytes, true);
        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        if (strlen($encoded) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('budget_exceeded');
        }
        return $result;
    }

    /** @param array<string, mixed> $event
     *  @param array<string, bool> $extra
     *  @param array<string, bool> $exact
     */
    public static function hasSafeEventIdentity(array $event, array $extra = [], array $exact = []): bool
    {
        $correlation = $event['correlation'] ?? [];
        if (!is_array($correlation) || count($correlation) > 8) {
            return false;
        }
        $values = array_values($correlation);
        foreach (['schema_version', 'sdk_name', 'sdk_version'] as $field) {
            $values[] = $event[$field] ?? null;
        }
        foreach ($values as $value) {
            if ($value !== null && (!is_string($value) || self::protect($value, $extra, $exact) !== $value)) {
                return false;
            }
        }
        return true;
    }

    private static function canonical(string $key): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]/i', '', $key));
    }

    /** @param array<string, bool> $exactMap */
    private static function exactSensitiveKey(string $key, array $exactMap): bool
    {
        if ($exactMap === []) {
            return false;
        }

        return isset($exactMap[strtolower(trim($key))]);
    }

    /** @param array<string, bool> $keys
     *  @param array<string, bool> $customKeys
     *  @param list<string> $extraSpecial
     *  @param array<string, bool> $exactMap
     *  @param list<string> $exactSpecial
     */
    private static function visit(
        mixed $value,
        array $keys,
        array $customKeys,
        array $extraSpecial,
        array $exactMap,
        array $exactSpecial,
        int $depth,
        int &$nodes,
        int &$bytes,
        bool $structured
    ): mixed {
        if (++$nodes > 4096) {
            throw new \InvalidArgumentException('budget_exceeded');
        }
        if ($depth > 16) {
            return self::REDACTED;
        }
        if (is_string($value)) {
            if (strlen($value) > 16384) {
                return self::REDACTED;
            }
            if (preg_match('//u', $value) !== 1) {
                throw new \InvalidArgumentException('unsafe_input');
            }
            $bytes += strlen($value);
            self::checkBudget($bytes);
            if ($structured && (str_starts_with($value, '{') || str_starts_with($value, '['))) {
                try {
                    $parsed = json_decode($value, true, 17, JSON_THROW_ON_ERROR);
                    if (is_array($parsed)) {
                        $cleaned = self::visit($parsed, $keys, $customKeys, $extraSpecial, $exactMap, $exactSpecial, 0, $nodes, $bytes, false);
                        return json_encode($cleaned, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    }
                } catch (\JsonException) {
                    // Recognizable credentials in malformed structured data are withheld below.
                }
            }
            $cleaned = self::scrubText($value, $keys, $customKeys, $extraSpecial, $exactMap, $exactSpecial);
            if ($cleaned === $value && (str_starts_with($value, '{') || str_starts_with($value, '['))
                && preg_match('/(?:password|token|secret|authorization|cookie|api_key|apikey)["\']?\s*[:=]/i', $value) === 1) {
                return self::REDACTED;
            }
            return $cleaned;
        }
        if (is_array($value) || $value instanceof \stdClass) {
            $items = (array) $value;
            if (count($items) > 256) {
                return self::REDACTED;
            }
            $result = [];
            foreach ($items as $key => $nested) {
                if (is_string($key)) {
                    if (strlen($key) > 128) {
                        continue;
                    }
                    $bytes += strlen($key);
                    self::checkBudget($bytes);
                    if (self::scrubText($key, $keys, $customKeys, $extraSpecial, $exactMap, $exactSpecial) !== $key) {
                        continue;
                    }
                    $explicitCustom = self::sensitiveKey($key, $customKeys) || self::exactSensitiveKey($key, $exactMap);
                    $isDefaultSensitive = !$explicitCustom
                        && self::sensitiveKey($key, $keys)
                        && !self::isBenignSensitiveMetadataKey($key, $nested);
                    if ($explicitCustom || $isDefaultSensitive) {
                        $result[$key] = self::REDACTED;
                        continue;
                    }
                }
                $result[$key] = self::visit($nested, $keys, $customKeys, $extraSpecial, $exactMap, $exactSpecial, $depth + 1, $nodes, $bytes, $structured);
            }
            return $value instanceof \stdClass ? (object) $result : $result;
        }
        if ($value === null || is_bool($value) || is_int($value) || (is_float($value) && is_finite($value))) {
            return $value;
        }
        throw new \InvalidArgumentException('unsafe_input');
    }

    private static function checkBudget(int $bytes): void
    {
        if ($bytes > self::MAX_BYTES) {
            throw new \InvalidArgumentException('budget_exceeded');
        }
    }

    /** @return list<string> */
    private static function splitKeyIntoSegments(string $key): array
    {
        $separated = (string) preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1_$2', trim($key));
        $normalized = strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $separated));
        $segments = preg_split('/[^a-z0-9]+/', $normalized);
        if ($segments === false) {
            return [];
        }
        return array_values(array_filter($segments, static fn (string $segment): bool => $segment !== ''));
    }

    /** @param array<string, bool> $keys */
    private static function sensitiveKey(string $key, array $keys): bool
    {
        if ($keys === []) {
            return false;
        }
        $segments = self::splitKeyIntoSegments($key);
        $count = count($segments);
        for ($index = 0; $index < $count; ++$index) {
            $combined = '';
            for ($next = $index; $next < $count; ++$next) {
                $combined .= $segments[$next];
                if (isset($keys[$combined])) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function isBenignSensitiveMetadataKey(string $key, mixed $value): bool
    {
        $segments = self::splitKeyIntoSegments($key);
        $count = count($segments);
        if ($count < 2) {
            return false;
        }
        $first = $segments[0];
        $last = $segments[$count - 1];
        $isScalarMetadata = is_bool($value)
            || is_int($value)
            || (is_float($value) && is_finite($value))
            || (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|[+-]\d{2}:\d{2})$/', $value) === 1);

        if ($isScalarMetadata) {
            if (isset(self::BENIGN_METADATA_SUFFIXES[$last]) || isset(self::BENIGN_METADATA_PREFIXES[$first])) {
                return true;
            }
            if ($last === 'expiry') {
                for ($index = 0; $index < $count - 1; ++$index) {
                    if (isset(self::NON_PAYMENT_EXPIRY_PREFIXES[$segments[$index]])) {
                        return true;
                    }
                }
            }
        }

        if (is_string($value) && isset(self::SAFE_ENUM_VALUES_BY_SUFFIX[$last])) {
            return isset(self::SAFE_ENUM_VALUES_BY_SUFFIX[$last][strtolower(trim($value))]);
        }

        return false;
    }

    private static function parseSimpleScalar(string $raw): mixed
    {
        $unquoted = strlen($raw) >= 2
            && (($raw[0] === '"' && $raw[-1] === '"') || ($raw[0] === "'" && $raw[-1] === "'"))
            ? substr($raw, 1, -1)
            : $raw;
        if ($unquoted === 'true') {
            return true;
        }
        if ($unquoted === 'false') {
            return false;
        }
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $unquoted) === 1) {
            $num = (float) $unquoted;
            if (is_finite($num)) {
                return $num;
            }
        }
        return $unquoted;
    }

    private static function strictPercentDecode(string $raw, bool $plusAsSpace = false): ?string
    {
        $decoded = $plusAsSpace ? urldecode($raw) : rawurldecode($raw);
        return preg_match('//u', $decoded) === 1 ? $decoded : null;
    }

    private static function scrubWebhookPath(string $host, string $path): string
    {
        $lowerHost = strtolower($host);
        if ($lowerHost === 'hooks.slack.com' && preg_match('/^\/services\/[^\/]+/i', $path) === 1) {
            return '/services/' . self::REDACTED;
        }
        if (($lowerHost === 'discord.com' || $lowerHost === 'discordapp.com' || str_ends_with($lowerHost, '.discord.com'))
            && preg_match('/^\/api(?:\/v\d+)?\/webhooks\/\d+\/[^\/]+/i', $path) === 1) {
            return (string) preg_replace('/^(\/api(?:\/v\d+)?\/webhooks\/\d+\/)[^\/]+/i', '$1' . self::REDACTED, $path, 1);
        }
        return $path;
    }

    /** @param array<string, bool> $keys
     *  @param array<string, bool> $customKeys
     *  @param list<string> $extraSpecial
     *  @param array<string, bool> $exactMap
     *  @param list<string> $exactSpecial
     */
    private static function scrubText(
        string $text,
        array $keys,
        array $customKeys,
        array $extraSpecial,
        array $exactMap,
        array $exactSpecial,
        bool $scanUrls = true
    ): string {
        $pemStart = '/-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED |PGP )?PRIVATE KEY(?: BLOCK)?-----/i';
        $pemComplete = '/-----BEGIN (?:RSA |EC |DSA |OPENSSH |ENCRYPTED |PGP )?PRIVATE KEY(?: BLOCK)?-----[\s\S]*?-----END (?:RSA |EC |DSA |OPENSSH |ENCRYPTED |PGP )?PRIVATE KEY(?: BLOCK)?-----/i';
        if (preg_match($pemStart, $text) === 1 && preg_match($pemComplete, $text) !== 1) {
            return self::REDACTED;
        }

        $text = (string) preg_replace_callback(
            '/(?<![A-Za-z0-9_.-])([A-Za-z0-9_.-]{1,128})%3([adAD])((?:%[0-9A-Fa-f]{2}|[^\s&,;])+)/',
            static function (array $match) use ($keys, $customKeys, $exactMap): string {
                $lhs = $match[1];
                $explicitCustom = self::sensitiveKey($lhs, $customKeys) || self::exactSensitiveKey($lhs, $exactMap);
                if (!$explicitCustom && !self::sensitiveKey($lhs, $keys)) {
                    return $match[0];
                }
                $sep = strtolower($match[2]) === 'a' ? ':' : '=';
                $decoded = self::strictPercentDecode($match[3]);
                if ($decoded !== null && !$explicitCustom && self::isBenignSensitiveMetadataKey($lhs, self::parseSimpleScalar($decoded))) {
                    return $match[0];
                }
                return $lhs . $sep . self::REDACTED;
            },
            $text
        );

        if ($scanUrls) {
            $text = (string) preg_replace_callback(
                '/\b(?:https?|postgres(?:ql)?|mysql|mariadb|mongodb(?:\+srv)?|rediss?|amqps?|s?ftp|wss?):\/\/[^\s<>"\']+/i',
                static function (array $match) use ($keys, $customKeys, $extraSpecial, $exactMap, $exactSpecial): string {
                    $raw = rtrim($match[0], ').,;');
                    $suffix = substr($match[0], strlen($raw));
                    $parts = parse_url($raw);
                    if ($parts === false || !isset($parts['host']) || $parts['host'] === '') {
                        return self::REDACTED;
                    }
                    $scheme = strtolower($parts['scheme'] ?? 'https');
                    $url = $scheme . '://';
                    if (isset($parts['user']) || isset($parts['pass'])) {
                        $url .= 'REDACTED@';
                    }
                    $path = self::scrubWebhookPath($parts['host'], $parts['path'] ?? '');
                    if ($path === '' && isset(self::HTTP_DEFAULT_PATH_SCHEMES[$scheme])) {
                        $path = '/';
                    }
                    $url .= $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
                    if (isset($parts['query']) && $parts['query'] !== '') {
                        $pairs = [];
                        foreach (explode('&', $parts['query']) as $pair) {
                            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
                            $key = self::strictPercentDecode($name, true);
                            if ($key === null || strlen($key) > 128
                                || self::scrubText($key, $keys, $customKeys, $extraSpecial, $exactMap, $exactSpecial, false) !== $key) {
                                continue;
                            }
                            $decoded = self::strictPercentDecode($value, true);
                            $explicitCustom = self::sensitiveKey($key, $customKeys) || self::exactSensitiveKey($key, $exactMap);
                            $sensitive = $decoded === null
                                || $explicitCustom
                                || (self::sensitiveKey($key, $keys) && !self::isBenignSensitiveMetadataKey($key, self::parseSimpleScalar($decoded)))
                                || self::scrubText($decoded, $keys, $customKeys, $extraSpecial, $exactMap, $exactSpecial, false) !== $decoded;
                            $pairs[] = rawurlencode($key) . '=' . rawurlencode($sensitive ? self::REDACTED : $decoded);
                        }
                        if ($pairs !== []) {
                            $url .= '?' . implode('&', $pairs);
                        }
                    }
                    return $url . $suffix;
                },
                $text
            );
        }

        $text = (string) preg_replace($pemComplete, self::REDACTED, $text);
        $text = (string) preg_replace('/\b(Authorization|Proxy-Authorization|Cookie|Set-Cookie)\s*:\s*[^\r\n]*/i', '$1: [REDACTED]', $text);
        $text = (string) preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/-]{4,}={0,2}(?![A-Za-z0-9._~+\/=-])/i', '$1 [REDACTED]', $text);
        $text = (string) preg_replace('/\bdbundle_(?:proj|mem|sec|probe|agent|invite|org_invite|org_transfer|whsec|asec)_[A-Za-z0-9_-]+\b/', self::REDACTED, $text);
        foreach (self::HIGH_CONFIDENCE_TOKENS as $tokenPattern) {
            $text = (string) preg_replace($tokenPattern, self::REDACTED, $text);
        }
        $text = (string) preg_replace('/(?<![A-Za-z0-9_-])(?!000|666|9\d{2})\d{3}-(?!00)\d{2}-(?!0000)\d{4}(?![A-Za-z0-9_-])/', self::REDACTED, $text);

        $text = (string) preg_replace_callback(
            '/(?<![A-Za-z0-9_.-])([A-Za-z0-9_.-]{1,128})(["\']?\s*(?:=|:(?!\/\/))\s*)("(?:\\\\.|[^"])*"|\'(?:\\\\.|[^\'])*\'|[^\s&,;]+)/',
            static function (array $match) use ($keys, $customKeys, $exactMap): string {
                $lhs = $match[1];
                $sep = $match[2];
                $rawVal = $match[3];
                if (isset(self::ALREADY_REDACTED_TOKENS[$rawVal])) {
                    return $match[0];
                }
                $explicitCustom = self::sensitiveKey($lhs, $customKeys) || self::exactSensitiveKey($lhs, $exactMap);
                if ($explicitCustom) {
                    return $lhs . $sep . self::REDACTED;
                }
                if (self::sensitiveKey($lhs, $keys) && !self::isBenignSensitiveMetadataKey($lhs, self::parseSimpleScalar($rawVal))) {
                    return $lhs . $sep . self::REDACTED;
                }
                return $match[0];
            },
            $text
        );

        foreach ($extraSpecial as $field) {
            $text = (string) preg_replace_callback(
                '/\b(' . preg_quote($field, '/') . ')\b(["\']?\s*[:=]\s*)("[^"]*"|\'[^\']*\'|[^\s&,;]+)/i',
                static fn (array $match): string => isset(self::ALREADY_REDACTED_TOKENS[$match[3]])
                    ? $match[0]
                    : $match[1] . $match[2] . self::REDACTED,
                $text
            );
        }
        foreach ($exactSpecial as $field) {
            $text = (string) preg_replace_callback(
                '/(?<![A-Za-z0-9_-])(' . preg_quote($field, '/') . ')(?![A-Za-z0-9_-])(["\']?\s*[:=]\s*)("[^"]*"|\'[^\']*\'|[^\s&,;]+)/i',
                static fn (array $match): string => isset(self::ALREADY_REDACTED_TOKENS[$match[3]])
                    ? $match[0]
                    : $match[1] . $match[2] . self::REDACTED,
                $text
            );
        }

        return (string) preg_replace_callback('/(?<![A-Za-z0-9_-])(?:[0-9][ -]?){12,18}[0-9](?![A-Za-z0-9_-])/', static function (array $match): string {
            $digits = preg_replace('/[^0-9]/', '', $match[0]);
            if ($digits === null || strlen($digits) < 13 || strlen($digits) > 19 || preg_match('/^(\d)\1+$/', $digits) === 1) {
                return $match[0];
            }
            $sum = 0;
            for ($index = strlen($digits) - 1; $index >= 0; --$index) {
                $digit = (int) $digits[$index];
                if ((strlen($digits) - $index) % 2 === 0) {
                    $digit *= 2;
                    if ($digit > 9) {
                        $digit -= 9;
                    }
                }
                $sum += $digit;
            }
            return $sum % 10 === 0 ? self::REDACTED : $match[0];
        }, $text);
    }
}
