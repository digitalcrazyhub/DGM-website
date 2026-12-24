<?php declare(strict_types=1);

use App\Config\AppConfig;
use App\Config\DatabaseConfig;
use App\Config\MailConfig;
use App\Config\RecaptchaConfig;
use App\Config\SecurityConfig;
use App\Controllers\CsrfController;
use App\Controllers\EnquiryController;
use App\Controllers\ServiceCatalogueController;
use App\Middleware\CsrfMiddleware;
use App\Middleware\EnquiryFeatureGateMiddleware;
use App\Middleware\JsonBodyMiddleware;
use App\Middleware\MethodMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Repositories\EnquiryRepository;
use App\Repositories\RateLimitRepository;
use App\Repositories\ServiceRepository;
use App\Routes\Router;
use App\Services\DeduplicationService;
use App\Services\EnquiryEmailTemplate;
use App\Services\EnquirySubmissionService;
use App\Services\RecaptchaVerifier;
use App\Services\SmtpMailerService;
use App\Utils\CsrfToken;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\SessionManager;

/**
 * Declarative API route registration (public website backend only).
 *
 * Active endpoints:
 * - GET  /api/v1/csrf-token.php  (/api/v1/csrf-token)
 * - POST /api/v1/enquiries/create.php  (/api/v1/enquiries/create)
 * - GET  /api/v1/services.php  (/api/v1/services)
 *
 * @return callable(Router, array<string, mixed>, Logger, SessionManager, CsrfToken): void
 */
return static function (
    Router $router,
    array $container,
    Logger $logger,
    SessionManager $sessionManager,
    CsrfToken $csrfToken,
): void {
    /** @var AppConfig $appConfig */
    $appConfig = $container['app'];
    /** @var DatabaseConfig $databaseConfig */
    $databaseConfig = $container['database'];
    /** @var MailConfig $mailConfig */
    $mailConfig = $container['mail'];
    /** @var RecaptchaConfig $recaptchaConfig */
    $recaptchaConfig = $container['recaptcha'] ?? new RecaptchaConfig();
    /** @var SecurityConfig $securityConfig */
    $securityConfig = $container['security'];

    // 1. CSRF Token Issuance + public reCAPTCHA v3 config (Public GET)
    $csrfController = new CsrfController($csrfToken, $recaptchaConfig);
    $getOnly = [new MethodMiddleware(['GET'])];

    foreach (['/api/v1/csrf-token.php', '/api/v1/csrf-token'] as $path) {
        $router->get(
            $path,
            static fn (Request $request): Response => $csrfController->issue($request),
            $getOnly
        );
    }

    // 2. Public Contact Enquiry Submission (POST -> Feature Gate -> RateLimit -> CSRF -> Strict JSON Body)
    $enquiryRepository = new EnquiryRepository($databaseConfig);
    $rateLimitRepository = new RateLimitRepository($databaseConfig, $securityConfig);
    $deduplicationService = new DeduplicationService($enquiryRepository, $securityConfig);
    $emailTemplate = new EnquiryEmailTemplate();
    $mailerService = new SmtpMailerService($mailConfig, $appConfig, $emailTemplate, $logger);
    $submissionService = new EnquirySubmissionService(
        $enquiryRepository,
        $deduplicationService,
        $securityConfig,
        $mailerService,
        $logger
    );
    $recaptchaVerifier = new RecaptchaVerifier($recaptchaConfig, $logger);
    $enquiryController = new EnquiryController($submissionService, $securityConfig, $logger, $recaptchaVerifier);

    $enquiryCreateMiddleware = [
        new MethodMiddleware(['POST']),
        new EnquiryFeatureGateMiddleware($securityConfig),
        new RateLimitMiddleware($rateLimitRepository, $securityConfig, $logger, 'enquiry_create'),
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
        new JsonBodyMiddleware(['POST']),
    ];

    foreach (['/api/v1/enquiries/create.php', '/api/v1/enquiries/create'] as $path) {
        $router->post(
            $path,
            static fn (Request $request): Response => $enquiryController->create($request),
            $enquiryCreateMiddleware
        );
    }

    // 3. Public Approved Service Catalogue (GET)
    $serviceRepository = new ServiceRepository($databaseConfig);
    $serviceCatalogueController = new ServiceCatalogueController($serviceRepository);

    foreach (['/api/v1/services.php', '/api/v1/services'] as $path) {
        $router->get(
            $path,
            static fn (Request $request): Response => $serviceCatalogueController->index($request),
            $getOnly
        );
    }
};
