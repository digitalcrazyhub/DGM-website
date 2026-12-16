<?php declare(strict_types=1);

namespace App\Utils;

use InvalidArgumentException;
use JsonException;

/**
 * Immutable HTTP request abstraction with strict payload size limits,
 * safe header/path normalization, and untrusted proxy header isolation.
 */
final class Request
{
    public const DEFAULT_MAX_BODY_BYTES = 65536;

    private ?array $parsedJson = null;
    private bool $jsonParsed = false;

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $query
     * @param list<string> $trustedProxies
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $headers = [],
        private readonly array $query = [],
        private readonly string $rawBody = '',
        private readonly ?string $remoteAddr = null,
        private readonly bool $isHttps = false,
        private readonly int $maxBodyBytes = self::DEFAULT_MAX_BODY_BYTES,
        private readonly ?int $declaredContentLength = null,
        private readonly array $trustedProxies = [],
        /** @var array<string, mixed> */
        private readonly array $attributes = [],
    ) {
    }

    /**
     * Build a Request cleanly from PHP superglobals.
     *
     * @param list<string> $trustedProxies Explicitly trusted reverse proxy IPs; empty by default.
     */
    public static function fromGlobals(
        array $trustedProxies = [],
        int $maxBodyBytes = self::DEFAULT_MAX_BODY_BYTES,
    ): self {
        $method = strtoupper(trim((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')));
        $rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');

        $headers = self::extractHeadersFromServer($_SERVER);
        $rawBody = self::readRawBody($maxBodyBytes);

        $declaredLength = null;
        if (isset($headers['content-length']) && preg_match('/^\d+$/', $headers['content-length']) === 1) {
            $declaredLength = (int) $headers['content-length'];
        } elseif (isset($_SERVER['CONTENT_LENGTH']) && preg_match('/^\d+$/', (string) $_SERVER['CONTENT_LENGTH']) === 1) {
            $declaredLength = (int) $_SERVER['CONTENT_LENGTH'];
        }

        $remoteAddr = self::validateIp($_SERVER['REMOTE_ADDR'] ?? null);
        $httpsServer = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        $httpsPort = ((int) ($_SERVER['SERVER_PORT'] ?? 0)) === 443;
        $isHttps = $httpsServer || $httpsPort;

        if (!$isHttps && $remoteAddr !== null && in_array($remoteAddr, $trustedProxies, true)) {
            $forwardedProto = strtolower($headers['x-forwarded-proto'] ?? '');
            $isHttps = $forwardedProto === 'https';
        }

        return new self(
            method: $method !== '' ? $method : 'GET',
            path: self::normalizePath($rawUri, $scriptName),
            headers: $headers,
            query: is_array($_GET) ? $_GET : [],
            rawBody: $rawBody,
            remoteAddr: $remoteAddr,
            isHttps: $isHttps,
            maxBodyBytes: max(1, $maxBodyBytes),
            declaredContentLength: $declaredLength,
            trustedProxies: $trustedProxies,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isHttps(): bool
    {
        return $this->isHttps;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $normalized = strtolower(trim($name));
        return $this->headers[$normalized] ?? $default;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function contentType(): string
    {
        return strtolower(trim($this->header('content-type', '') ?? ''));
    }

    public function isJsonContentType(): bool
    {
        $ct = $this->contentType();
        if ($ct === '') {
            return false;
        }

        $mime = trim(explode(';', $ct, 2)[0]);
        return $mime === 'application/json' || $mime === 'application/problem+json';
    }

    public function maxBodyBytes(): int
    {
        return $this->maxBodyBytes;
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    public function bodyExceedsLimit(): bool
    {
        if ($this->declaredContentLength !== null && $this->declaredContentLength > $this->maxBodyBytes) {
            return true;
        }

        return strlen($this->rawBody) > $this->maxBodyBytes;
    }

    /**
     * Parse and cache the JSON object body safely.
     *
     * @return array<string, mixed>
     * @throws InvalidArgumentException with machine-readable code ('PAYLOAD_TOO_LARGE'|'EMPTY_BODY'|'INVALID_JSON')
     */
    public function jsonBody(): array
    {
        if ($this->jsonParsed && $this->parsedJson !== null) {
            return $this->parsedJson;
        }

        if ($this->bodyExceedsLimit()) {
            throw new InvalidArgumentException('PAYLOAD_TOO_LARGE');
        }

        $trimmed = ltrim($this->rawBody);
        if ($trimmed === '') {
            throw new InvalidArgumentException('EMPTY_BODY');
        }

        if (!str_starts_with($trimmed, '{')) {
            throw new InvalidArgumentException('INVALID_JSON');
        }

        try {
            $decoded = json_decode($this->rawBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('INVALID_JSON');
        }

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('INVALID_JSON');
        }

        $this->parsedJson = $decoded;
        $this->jsonParsed = true;

        return $decoded;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $body = $this->jsonBody();
        return array_key_exists($key, $body) ? $body[$key] : $default;
    }

    public function query(string $key, ?string $default = null): ?string
    {
        if (!array_key_exists($key, $this->query)) {
            return $default;
        }

        $val = $this->query[$key];
        return is_scalar($val) ? (string) $val : $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function queryParameters(): array
    {
        return $this->query;
    }

    public function withAttribute(string $key, mixed $value): self
    {
        $attributes = $this->attributes;
        $attributes[$key] = $value;

        return new self(
            method: $this->method,
            path: $this->path,
            headers: $this->headers,
            query: $this->query,
            rawBody: $this->rawBody,
            remoteAddr: $this->remoteAddr,
            isHttps: $this->isHttps,
            maxBodyBytes: $this->maxBodyBytes,
            declaredContentLength: $this->declaredContentLength,
            trustedProxies: $this->trustedProxies,
            attributes: $attributes,
        );
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->attributes) ? $this->attributes[$key] : $default;
    }

    /**
     * Resolve client IP strictly from REMOTE_ADDR unless trustedProxies is explicitly configured.
     */
    public function clientIp(): ?string
    {
        if ($this->remoteAddr === null) {
            return null;
        }

        if ($this->trustedProxies === [] || !in_array($this->remoteAddr, $this->trustedProxies, true)) {
            return $this->remoteAddr;
        }

        $forwarded = $this->header('x-forwarded-for');
        if ($forwarded === null || trim($forwarded) === '') {
            return $this->remoteAddr;
        }

        $parts = array_reverse(array_map('trim', explode(',', $forwarded)));
        foreach ($parts as $candidate) {
            $valid = self::validateIp($candidate);
            if ($valid !== null && !in_array($valid, $this->trustedProxies, true)) {
                return $valid;
            }
        }

        return $this->remoteAddr;
    }

    public function userAgent(int $maxLength = 255): string
    {
        $ua = str_replace(["\r", "\n", "\0"], '', (string) ($this->header('user-agent', '') ?? ''));
        return substr(trim($ua), 0, max(1, $maxLength));
    }

    public static function normalizePath(string $rawUri, string $scriptName = ''): string
    {
        if (str_contains($rawUri, "\0")) {
            return '/__invalid_path__';
        }

        $parsedPath = parse_url($rawUri, PHP_URL_PATH);
        $path = is_string($parsedPath) ? $parsedPath : explode('?', $rawUri, 2)[0];
        $path = str_replace('\\', '/', $path);
        $path = preg_replace('#/+#', '/', $path) ?: '/';

        if (str_contains($path, '..')) {
            return '/__invalid_path__';
        }

        // If Apache hosts the project under a subdirectory (e.g., /dgm-website/api/...),
        // align cleanly to /api/... using SCRIPT_NAME prefix rather than untrusted Host headers.
        if ($scriptName !== '' && !str_starts_with($path, '/api/')) {
            $scriptNorm = str_replace('\\', '/', $scriptName);
            $apiPos = strpos($scriptNorm, '/api/');
            if ($apiPos !== false && $apiPos > 0) {
                $mountPrefix = substr($scriptNorm, 0, $apiPos);
                if (str_starts_with($path, $mountPrefix . '/api/')) {
                    $path = substr($path, strlen($mountPrefix));
                }
            }
        }

        if ($path !== '/') {
            $path = '/' . ltrim($path, '/');
        }

        return $path;
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function extractHeadersFromServer(array $server): array
    {
        $headers = [];

        if (function_exists('getallheaders')) {
            $all = @getallheaders();
            if (is_array($all)) {
                foreach ($all as $name => $value) {
                    if (is_string($name) && is_scalar($value)) {
                        $headers[strtolower(trim($name))] = trim((string) $value);
                    }
                }
            }
        }

        foreach ($server as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $headerName = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$headerName] = trim((string) $value);
            } elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                $headerName = strtolower(str_replace('_', '-', $key));
                $headers[$headerName] = trim((string) $value);
            }
        }

        return $headers;
    }

    private static function readRawBody(int $maxBodyBytes): string
    {
        $readLimit = max(1, $maxBodyBytes) + 1;
        $raw = @file_get_contents('php://input', false, null, 0, $readLimit);
        return is_string($raw) ? $raw : '';
    }

    private static function validateIp(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $validated = filter_var($trimmed, FILTER_VALIDATE_IP);
        return is_string($validated) ? $validated : null;
    }
}
