<?php declare(strict_types=1);

namespace App\Middleware;

use App\Config\AppConfig;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Enforces API security headers, strict same-origin constraints, and cache prevention.
 *
 * Guarantees:
 * - Zero wildcard (*) or permissive cross-origin CORS headers.
 * - Strictly enforces trusted configured origin equality in non-local environments (production/staging),
 *   blocking HTTP origins when HTTPS is configured.
 * - Allows explicit local loopback origins (dgm.local, localhost, 127.0.0.1, [::1]) and configured
 *   local development ports only when APP_ENV === 'local'.
 * - Rejects malformed Origin headers, paths, credentials, query strings, fragments, and lookalike hosts.
 * - Attaches nosniff, DENY framing, CSP default-src 'none', Referrer-Policy, Permissions-Policy,
 *   X-Robots-Tag noindex, and strict no-store cache headers to every API response.
 */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private const STATE_CHANGING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Approved local loopback / dev hostnames strictly restricted to APP_ENV === 'local'.
     * Never match suffixes or substrings (prevents localhost.attacker.example spoofing).
     *
     * @var list<string>
     */
    private const LOCAL_LOOPBACK_HOSTS = [
        'dgm.local',
        'localhost',
        '127.0.0.1',
        '[::1]',
    ];

    public function __construct(
        private readonly AppConfig $appConfig,
        private readonly ?Logger $logger = null,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (in_array($request->method(), self::STATE_CHANGING_METHODS, true)) {
            $originHeader = $request->header('origin');
            if ($originHeader !== null) {
                $normalizedOrigin = self::normalizeOrigin($originHeader);

                if ($normalizedOrigin === null || !$this->isOriginAllowed($normalizedOrigin)) {
                    $this->logger?->security('Blocked cross-origin or malformed Origin API write attempt', [
                        'path' => $request->path(),
                        'method' => $request->method(),
                        'ip' => $request->clientIp(),
                    ]);

                    return $this->applySecurityHeaders(
                        Response::error('ORIGIN_NOT_ALLOWED', 'Cross-origin requests are not permitted.', 403)
                    );
                }
            }
        }

        /** @var Response $response */
        $response = $next($request);

        return $this->applySecurityHeaders($response);
    }

    public function applySecurityHeaders(Response $response): Response
    {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'geolocation=(), microphone=(), camera=()',
            'X-Permitted-Cross-Domain-Policies' => 'none',
            'X-Robots-Tag' => 'noindex, nofollow',
        ];

        $isCacheableMedia = ($response->filePath() !== null || $response->statusCode() === 304)
            && $response->header('Cache-Control') !== null;

        if ($isCacheableMedia) {
            return $response->withHeaders($headers);
        }

        return $response->withHeaders($headers + [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function isOriginAllowed(string $normalizedOrigin): bool
    {
        $configuredOrigin = self::normalizeOrigin(rtrim($this->appConfig->url, '/'));
        if ($configuredOrigin === null) {
            return false;
        }

        $configuredParts = @parse_url($configuredOrigin);
        $requestParts = @parse_url($normalizedOrigin);
        if (!is_array($configuredParts) || !is_array($requestParts)) {
            return false;
        }

        $configuredScheme = strtolower((string) ($configuredParts['scheme'] ?? ''));
        $requestScheme = strtolower((string) ($requestParts['scheme'] ?? ''));

        // Production & staging strictly enforce exact configured APP_URL origin only.
        if (!$this->appConfig->isLocal()) {
            if ($configuredScheme === 'https' && $requestScheme !== 'https') {
                return false;
            }

            return hash_equals($configuredOrigin, $normalizedOrigin);
        }

        if (hash_equals($configuredOrigin, $normalizedOrigin)) {
            return true;
        }

        foreach (self::LOCAL_LOOPBACK_HOSTS as $localHost) {
            foreach (['http', 'https'] as $scheme) {
                if (hash_equals($scheme . '://' . $localHost, $normalizedOrigin)) {
                    return true;
                }
            }
        }

        foreach ($this->appConfig->localAllowedOrigins as $candidateLocalOrigin) {
            $normalizedLocal = self::normalizeOrigin(rtrim((string) $candidateLocalOrigin, '/'));
            if ($normalizedLocal === null) {
                continue;
            }
            $localParts = @parse_url($normalizedLocal);
            $localHost = strtolower((string) ($localParts['host'] ?? ''));
            if (!in_array($localHost, self::LOCAL_LOOPBACK_HOSTS, true)) {
                continue;
            }
            if (hash_equals($normalizedLocal, $normalizedOrigin)) {
                return true;
            }
        }

        return false;
    }

    public static function normalizeOrigin(string $rawUrl): ?string
    {
        $trimmed = trim($rawUrl);
        if ($trimmed === '' || preg_match('/[\s\x00-\x1F\x7F\\\\@?#]/', $trimmed) === 1) {
            return null;
        }

        if (preg_match('/^(https?):\/\/([^\/]+)$/i', $trimmed, $matches) !== 1) {
            return null;
        }

        $scheme = strtolower($matches[1]);
        $authority = $matches[2];
        $host = '';
        $port = null;

        if (str_starts_with($authority, '[')) {
            if (preg_match('/^\[([^\]]+)\](?::([1-9]\d{0,4}))?$/', $authority, $v6Matches) !== 1) {
                return null;
            }
            $packed = @inet_pton($v6Matches[1]);
            if ($packed === false || strlen($packed) !== 16) {
                return null;
            }
            $canonV6 = @inet_ntop($packed);
            if ($canonV6 === false) {
                return null;
            }
            $host = '[' . strtolower($canonV6) . ']';
            if (isset($v6Matches[2])) {
                $port = (int) $v6Matches[2];
            }
        } else {
            if (preg_match('/^([^:]+)(?::([1-9]\d{0,4}))?$/', $authority, $hostMatches) !== 1) {
                return null;
            }
            $candidateHost = strtolower($hostMatches[1]);
            if (filter_var($candidateHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $host = $candidateHost;
            } else {
                if (
                    strlen($candidateHost) > 253
                    || str_starts_with($candidateHost, '.')
                    || str_ends_with($candidateHost, '.')
                ) {
                    return null;
                }
                $labels = explode('.', $candidateHost);
                foreach ($labels as $label) {
                    if (
                        $label === ''
                        || strlen($label) > 63
                        || preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $label) !== 1
                    ) {
                        return null;
                    }
                }
                if (ctype_digit($labels[count($labels) - 1])) {
                    return null;
                }
                $host = $candidateHost;
            }
            if (isset($hostMatches[2])) {
                $port = (int) $hostMatches[2];
            }
        }

        if ($port !== null && ($port < 1 || $port > 65535)) {
            return null;
        }

        $defaultPort = $scheme === 'https' ? 443 : 80;
        if ($port !== null && $port !== $defaultPort) {
            return sprintf('%s://%s:%d', $scheme, $host, $port);
        }

        return sprintf('%s://%s', $scheme, $host);
    }
}
