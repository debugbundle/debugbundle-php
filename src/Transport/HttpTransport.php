<?php

declare(strict_types=1);

namespace DebugBundle\Transport;

use DebugBundle\EvidenceWire;
use DebugBundle\IngestionWire;

final class HttpTransport implements TransportInterface
{
    private const MAX_RESPONSE_BYTES = 262144;

    private readonly bool $useCurl;
    private ?\CurlHandle $curlHandle = null;

    public function __construct(private readonly string $endpoint, ?bool $useCurl = null)
    {
        $this->useCurl = $useCurl ?? (extension_loaded('curl') && function_exists('curl_init'));
    }

    public function send(array $request): TransportResponse
    {
        return $this->sendUntil($request, hrtime(true) + 250_000_000);
    }

    /** @param array<string, mixed> $request */
    public function sendUntil(array $request, int $deadline): TransportResponse
    {
        $remaining = min(250_000_000, $deadline - hrtime(true));
        if ($remaining <= 0) {
            return new TransportResponse(500, null);
        }
        $effectiveDeadline = hrtime(true) + $remaining;
        $body = IngestionWire::body($request['events'] ?? []);
        if (strlen($body) > IngestionWire::MAX_BODY_BYTES) {
            return new TransportResponse(413, null);
        }
        $headers = [
            'Authorization: Bearer ' . (string) ($request['project_token'] ?? ''),
            'Content-Type: application/json',
        ];
        $endpoint = ($request['evidence_discovery'] ?? false) === true
            ? EvidenceWire::discoveryUrl($this->endpoint)
            : $this->endpoint;

        if ($this->useCurl) {
            $curlResponse = $this->sendViaCurl($endpoint, $headers, $body, $effectiveDeadline);
            if ($curlResponse !== null) {
                return $curlResponse;
            }
        }

        return $this->sendViaStream($endpoint, $headers, $body, $effectiveDeadline);
    }

    /** @param list<string> $headers */
    private function sendViaCurl(string $endpoint, array $headers, string $body, int $deadline): ?TransportResponse
    {
        if ($endpoint === '') {
            return null;
        }

        if ($this->curlHandle === null) {
            $initialized = curl_init();
            if ($initialized === false) {
                return null;
            }
            $this->curlHandle = $initialized;
        } else {
            curl_reset($this->curlHandle);
        }

        $remaining = $deadline - hrtime(true);
        if ($remaining <= 0) {
            return new TransportResponse(500, null);
        }
        $remainingMs = max(1, (int) ceil($remaining / 1_000_000));

        $statusCode = 500;
        $headersReceived = false;
        $retryAfterMs = null;
        $responseBody = '';
        $bodyAborted = false;

        curl_setopt_array($this->curlHandle, [
            CURLOPT_URL => $endpoint,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [...$headers, 'Expect:'],
            CURLOPT_CONNECTTIMEOUT_MS => $remainingMs,
            CURLOPT_TIMEOUT_MS => $remainingMs,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HEADERFUNCTION => static function (mixed $ch, string $headerLine) use (&$statusCode, &$headersReceived, &$retryAfterMs): int {
                if (preg_match('/HTTP\/\d(?:\.\d)?\s+(\d+)/', $headerLine, $matches) === 1) {
                    $statusCode = (int) $matches[1];
                    $headersReceived = true;
                    $retryAfterMs = null;
                } elseif (stripos($headerLine, 'Retry-After:') === 0) {
                    $retryAfter = trim(substr($headerLine, strlen('Retry-After:')));
                    $retryAfterMs = RetryAfter::parse($retryAfter);
                }

                return strlen($headerLine);
            },
            CURLOPT_WRITEFUNCTION => static function (mixed $ch, string $chunk) use ($deadline, &$responseBody, &$bodyAborted): int {
                if (hrtime(true) >= $deadline || strlen($responseBody) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                    $bodyAborted = true;
                    return 0;
                }
                $responseBody .= $chunk;

                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($this->curlHandle);
        if ($ok === false && !$headersReceived) {
            return new TransportResponse(500, null);
        }
        if ($ok === false || $bodyAborted) {
            return new TransportResponse($statusCode, $retryAfterMs, null);
        }
        if (!$headersReceived) {
            $infoStatus = (int) curl_getinfo($this->curlHandle, CURLINFO_RESPONSE_CODE);
            if ($infoStatus > 0) {
                $statusCode = $infoStatus;
            }
        }

        return new TransportResponse($statusCode, $retryAfterMs, self::decodeResponseBody($responseBody));
    }

    /** @param list<string> $headers */
    private function sendViaStream(string $endpoint, array $headers, string $body, int $deadline): TransportResponse
    {
        $remaining = $deadline - hrtime(true);
        if ($remaining <= 0) {
            return new TransportResponse(500, null);
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => $remaining / 1_000_000_000,
            ],
        ]);

        $stream = @fopen($endpoint, 'rb', false, $context);
        if ($stream === false) {
            return new TransportResponse(500, null);
        }

        $statusCode = 500;
        $retryAfterMs = null;
        $metadata = stream_get_meta_data($stream);
        try {
            $responseBody = self::readBody($stream, $deadline);
        } finally {
            fclose($stream);
        }
        $responseHeaders = self::normalizeResponseHeaders($metadata['wrapper_data'] ?? []);

        foreach ($responseHeaders as $headerLine) {
            if (preg_match('/HTTP\/\d(?:\.\d)?\s+(\d+)/', $headerLine, $matches) === 1) {
                $statusCode = (int) $matches[1];
                continue;
            }

            if (stripos($headerLine, 'Retry-After:') === 0) {
                $retryAfter = trim(substr($headerLine, strlen('Retry-After:')));
                $retryAfterMs = RetryAfter::parse($retryAfter);
            }
        }

        return new TransportResponse($statusCode, $retryAfterMs, self::decodeResponseBody($responseBody));
    }

    /** @return array<string, mixed>|null */
    private static function decodeResponseBody(?string $responseBody): ?array
    {
        if (!is_string($responseBody) || $responseBody === '') {
            return null;
        }

        try {
            $decodedBody = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
            $wireBody = json_decode($responseBody, false, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decodedBody)) {
                return null;
            }
            if (array_key_exists('errors', $decodedBody)) {
                // Associative decoding loses the distinction between [] and {} (or numeric-key objects).
                if ($wireBody instanceof \stdClass && !is_array($wireBody->errors)) {
                    return null;
                }
            }
            if (array_key_exists('evidence_capabilities', $decodedBody)
                && (!$wireBody instanceof \stdClass || !($wireBody->evidence_capabilities ?? null) instanceof \stdClass
                    || !is_array($wireBody->evidence_capabilities->features ?? null))) {
                $decodedBody['evidence_capabilities'] = null;
            }

            /** @var array<string, mixed> $decodedBody */
            return $decodedBody;
        } catch (\JsonException) {
            return null;
        }
    }

    /** @param resource $stream */
    private static function readBody($stream, int $deadline): ?string
    {
        if (!stream_set_blocking($stream, false)) {
            return null;
        }
        $body = '';
        $selectable = true;
        while (!feof($stream)) {
            $remaining = $deadline - hrtime(true);
            if ($remaining <= 0) {
                return null;
            }
            $maxBytes = max(1, min(8192, self::MAX_RESPONSE_BYTES + 1 - strlen($body)));
            if ($selectable) {
                $chunk = @fread($stream, $maxBytes);
                if ($chunk === false) {
                    return null;
                }
                $body .= $chunk;
                if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                    return null;
                }
                if ($chunk === '' && !feof($stream)) {
                    $waitRemaining = $deadline - hrtime(true);
                    if ($waitRemaining <= 0) {
                        return null;
                    }
                    $sec = intdiv($waitRemaining, 1_000_000_000);
                    $usec = intdiv($waitRemaining % 1_000_000_000, 1_000);
                    if ($sec === 0 && $usec === 0) {
                        $usec = 1;
                    }
                    $read = [$stream];
                    $write = null;
                    $except = null;
                    try {
                        $ready = @stream_select($read, $write, $except, $sec, $usec);
                    } catch (\ValueError) {
                        $ready = false;
                    }
                    if ($ready === 0) {
                        return null;
                    }
                    if ($ready === false) {
                        // PHP's dechunk filter stream cannot always be cast for stream_select;
                        // fall back to blocking reads bounded by per-read socket timeouts.
                        $selectable = false;
                        if (!stream_set_blocking($stream, true)) {
                            return null;
                        }
                    }
                }
                continue;
            }

            $sec = intdiv($remaining, 1_000_000_000);
            $usec = intdiv($remaining % 1_000_000_000, 1_000);
            if ($sec === 0 && $usec === 0) {
                $usec = 1;
            }
            stream_set_timeout($stream, $sec, $usec);
            $unread = stream_get_meta_data($stream)['unread_bytes'];
            $readSize = $unread > 0 ? min($unread, $maxBytes) : 1;
            $chunk = @fread($stream, $readSize);
            if ($chunk === false) {
                return null;
            }
            if ($chunk === '' && stream_get_meta_data($stream)['timed_out']) {
                return null;
            }
            $body .= $chunk;
            if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                return null;
            }
        }
        return $body;
    }

    /** @return list<string> */
    private static function normalizeResponseHeaders(mixed $headers): array
    {
        if (is_string($headers)) {
            return [$headers];
        }

        if (is_array($headers)) {
            return array_values(array_filter($headers, static fn (mixed $header): bool => is_string($header)));
        }

        return [];
    }
}
