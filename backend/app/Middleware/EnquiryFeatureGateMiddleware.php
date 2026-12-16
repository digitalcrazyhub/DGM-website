<?php declare(strict_types=1);

namespace App\Middleware;

use App\Config\SecurityConfig;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Server-side activation gate for public enquiry submissions.
 *
 * Fails closed whenever ENQUIRY_SUBMISSIONS_ENABLED is missing, blank, false, or invalid.
 * Runs ahead of RateLimitMiddleware, CsrfMiddleware, and JsonBodyMiddleware so disabled
 * requests return HTTP 503 without touching MySQL, consuming rate limits, or logging payloads.
 */
final class EnquiryFeatureGateMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly SecurityConfig $securityConfig,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!$this->securityConfig->isEnquirySubmissionEnabled()) {
            return Response::error(
                code: 'ENQUIRY_SUBMISSIONS_DISABLED',
                message: 'Online enquiry submissions are currently unavailable. Please email dgmfacilityservices@gmail.com directly.',
                statusCode: 503
            );
        }

        return $next($request);
    }
}
