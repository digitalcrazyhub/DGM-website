<?php declare(strict_types=1);

namespace App\Utils;

use JsonException;

/**
 * Immutable JSON API response builder and emitter.
 *
 * Guarantees strict JSON output without accidental HTML, stack traces,
 * internal filesystem paths, SQL fragments, or credential disclosure.
 */
final class Response
{
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
        | JSON_THROW_ON_ERROR;

    /** @var array<string, array{name: string, value: string}> */
    private array $headers = [];

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    private function __construct(
        private readonly array $payload,
        private readonly int $statusCode = 200,
        array $headers = [],
        private readonly bool $hasBody = true,
        private readonly ?string $filePath = null,
        private readonly bool $isJsonResponse = true,
        private readonly ?string $rawBody = null,
    ) {
        if ($this->isJsonResponse) {
            $this->setNormalizedHeader('Content-Type', 'application/json; charset=utf-8');
            $this->setNormalizedHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $this->setNormalizedHeader('Pragma', 'no-cache');
        }

        foreach ($headers as $name => $value) {
            if (is_string($name) && $name !== '') {
                $this->setNormalizedHeader($name, $value);
            }
        }
    }

    /**
     * @param array<string, mixed>|null $data
     * @param array<string, string> $headers
     */
    public static function success(
        ?array $data = null,
        ?string $message = null,
        int $statusCode = 200,
        array $headers = [],
    ): self {
        $payload = ['success' => true];

        if ($message !== null && trim($message) !== '') {
            $payload['message'] = $message;
        }

        if ($data !== null) {
            $payload['data'] = $data;
        }

        return new self($payload, $statusCode, $headers, true);
    }

    /**
     * @param array<string, string>|null $fields
     * @param array<string, string> $headers
     */
    public static function error(
        string $code,
        string $message,
        int $statusCode = 400,
        ?array $fields = null,
        array $headers = [],
    ): self {
        $error = [
            'code' => $code !== '' ? $code : 'ERROR',
            'message' => $message !== '' ? $message : 'Request could not be processed.',
        ];

        if ($fields !== null && $fields !== []) {
            $error['fields'] = $fields;
        }

        return new self(['success' => false, 'error' => $error], $statusCode, $headers, true);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public static function json(array $payload, int $statusCode = 200, array $headers = []): self
    {
        if (
            ($payload['success'] ?? null) === false
            && isset($payload['error'])
            && is_array($payload['error'])
            && in_array($payload['error']['code'] ?? null, ['SERVER_ERROR', 'INTERNAL_ERROR'], true)
        ) {
            $payload['error']['message'] = 'An internal server error occurred.';
            unset($payload['error']['reference'], $payload['error']['details']);
        }

        return new self($payload, $statusCode, $headers, true);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function empty(int $statusCode = 204, array $headers = []): self
    {
        return new self([], $statusCode, $headers, false, null, false);
    }

    /**
     * Build a safe binary file response emitted through the standard Response pipeline.
     *
     * @param array<string, string> $headers
     */
    public static function file(
        string $filePath,
        string $contentType,
        int $statusCode = 200,
        array $headers = [],
        bool $inline = true,
        ?string $downloadFilename = null,
    ): self {
        $defaultHeaders = [
            'Content-Type' => $contentType,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (is_file($filePath)) {
            $size = @filesize($filePath);
            if (is_int($size) && $size >= 0) {
                $defaultHeaders['Content-Length'] = (string) $size;
            }
        }

        $dispositionMode = $inline ? 'inline' : 'attachment';
        if ($downloadFilename !== null && trim($downloadFilename) !== '') {
            $base = basename(str_replace('\\', '/', $downloadFilename));
            $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $base);
            if (!is_string($safeFilename) || $safeFilename === '' || $safeFilename === '.' || $safeFilename === '..') {
                $safeFilename = 'media';
            }
            $defaultHeaders['Content-Disposition'] = $dispositionMode . '; filename="' . $safeFilename . '"';
        } else {
            $defaultHeaders['Content-Disposition'] = $dispositionMode;
        }

        return new self([], $statusCode, array_merge($defaultHeaders, $headers), true, $filePath, false);
    }

    /**
     * Build a UTF-8 CSS stylesheet response emitted through the standard Response pipeline.
     *
     * @param array<string, string> $headers
     */
    public static function css(
        string $cssContent,
        int $statusCode = 200,
        array $headers = [],
    ): self {
        $defaultHeaders = [
            'Content-Type' => 'text/css; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ];

        return new self([], $statusCode, array_merge($defaultHeaders, $headers), true, null, false, $cssContent);
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->setNormalizedHeader($name, $value);
        return $clone;
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        $clone = clone $this;
        foreach ($headers as $name => $value) {
            if (is_string($name) && $name !== '') {
                $clone->setNormalizedHeader($name, $value);
            }
        }
        return $clone;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        $result = [];
        foreach ($this->headers as $entry) {
            $result[$entry['name']] = $entry['value'];
        }
        return $result;
    }

    public function header(string $name): ?string
    {
        $key = strtolower(trim($name));
        return $this->headers[$key]['value'] ?? null;
    }

    public function filePath(): ?string
    {
        return $this->filePath;
    }

    public function isJsonResponse(): bool
    {
        return $this->isJsonResponse;
    }

    public function rawBody(): ?string
    {
        return $this->rawBody;
    }

    public function toJson(): string
    {
        if (!$this->hasBody || $this->filePath !== null || $this->rawBody !== null) {
            return '';
        }

        try {
            return json_encode($this->payload, self::JSON_FLAGS);
        } catch (JsonException) {
            return '{"success":false,"error":{"code":"INTERNAL_ERROR","message":"An internal error occurred."}}';
        }
    }

    /**
     * Discard any accidental buffered output and emit headers + body (JSON or binary file).
     */
    public function send(): void
    {
        while (ob_get_level() > 0) {
            if (@ob_end_clean() === false) {
                break;
            }
        }

        if (!headers_sent()) {
            http_response_code($this->statusCode);
            foreach ($this->headers as $entry) {
                header($entry['name'] . ': ' . $entry['value'], true);
            }
        }

        if (!$this->hasBody) {
            return;
        }

        if ($this->filePath !== null) {
            if (is_file($this->filePath)) {
                readfile($this->filePath);
            }
            return;
        }

        if ($this->rawBody !== null) {
            echo $this->rawBody;
            return;
        }

        echo $this->toJson();
    }

    private function setNormalizedHeader(string $name, string $value): void
    {
        $cleanName = str_replace(["\r", "\n", "\0"], '', trim($name));
        $cleanValue = str_replace(["\r", "\n", "\0"], '', trim($value));
        if ($cleanName === '') {
            return;
        }

        $this->headers[strtolower($cleanName)] = [
            'name' => $cleanName,
            'value' => $cleanValue,
        ];
    }
}
