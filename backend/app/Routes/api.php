<?php declare(strict_types=1);

use App\Config\AppConfig;
use App\Config\DatabaseConfig;
use App\Config\MailConfig;
use App\Config\SecurityConfig;
use App\Controllers\ActivityController;
use App\Controllers\AdminEnquiryController;
use App\Controllers\AuthController;
use App\Controllers\CmsPageController;
use App\Controllers\CmsSectionController;
use App\Controllers\CmsHeroCarouselController;
use App\Controllers\CmsInnerBannerController;
use App\Controllers\CmsDesignSettingsController;
use App\Controllers\CmsMediaController;
use App\Controllers\CmsMediaDeliveryController;
use App\Controllers\CmsNavigationController;
use App\Controllers\CmsFooterController;
use App\Controllers\CmsSeoController;
use App\Repositories\CmsNavigationRepository;
use App\Services\CmsNavigationFooterService;
use App\Controllers\CsrfController;
use App\Controllers\DashboardController;
use App\Controllers\EnquiryController;
use App\Controllers\NotificationController;
use App\Controllers\ServiceCatalogueController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\EnquiryFeatureGateMiddleware;
use App\Middleware\JsonBodyMiddleware;
use App\Middleware\MethodMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\RoleMiddleware;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AdminEnquiryRepository;
use App\Repositories\AdminUserRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsRevisionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Repositories\CmsMediaRepository;
use App\Repositories\EnquiryRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\ServiceRepository;
use App\Repositories\RateLimitRepository;
use App\Routes\Router;
use App\Services\AuthorizationService;
use App\Services\AuthService;
use App\Services\CmsPageService;
use App\Services\CmsRevisionService;
use App\Services\CmsReleaseService;
use App\Services\CmsPublishingPreviewService;
use App\Services\CmsDesignSettingsService;
use App\Services\CmsInnerBannerService;
use App\Services\CmsUploadService;
use App\Services\CmsMediaReferenceService;
use App\Services\DeduplicationService;
use App\Services\EnquiryEmailTemplate;
use App\Services\EnquirySubmissionService;
use App\Services\SmtpMailerService;
use App\Utils\CsrfToken;
use App\Utils\Logger;
use App\Utils\PasswordHasher;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\SessionManager;

/**
 * Declarative API route registration.
 *
 * Active endpoints:
 * - GET  /api/v1/csrf-token.php
 * - POST /api/v1/enquiries/create.php
 * - POST /api/v1/admin/login.php
 * - POST /api/v1/admin/logout.php
 * - GET  /api/v1/admin/me.php
 * - GET  /api/v1/admin/dashboard.php
 * - GET  /api/v1/admin/enquiries.php
 * - GET  /api/v1/admin/enquiry.php
 * - PATCH /api/v1/admin/enquiry-status.php
 * - POST /api/v1/admin/enquiry-note.php
 * - PATCH /api/v1/admin/enquiry-assignment.php
 * - GET  /api/v1/admin/notifications.php
 * - PATCH /api/v1/admin/notification-read.php
 * - GET  /api/v1/admin/activity.php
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
    /** @var SecurityConfig $securityConfig */
    $securityConfig = $container['security'];

    // 1. CSRF Token Issuance (Public GET)
    $csrfController = new CsrfController($csrfToken);
    $getOnly = [new MethodMiddleware(['GET'])];

    $router->get(
        '/api/v1/csrf-token.php',
        static fn (Request $request): Response => $csrfController->issue($request),
        $getOnly
    );
    $router->get(
        '/api/v1/csrf-token',
        static fn (Request $request): Response => $csrfController->issue($request),
        $getOnly
    );

    // 2. Public Contact Enquiry Submission (POST -> Server Gate -> RateLimit -> CSRF -> Strict JSON Body)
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
    $enquiryController = new EnquiryController($submissionService, $securityConfig, $logger);

    $enquiryCreateMiddleware = [
        new MethodMiddleware(['POST']),
        new EnquiryFeatureGateMiddleware($securityConfig),
        new RateLimitMiddleware($rateLimitRepository, $securityConfig, $logger, 'enquiry_create'),
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
        new JsonBodyMiddleware(['POST']),
    ];

    $router->post(
        '/api/v1/enquiries/create.php',
        static fn (Request $request): Response => $enquiryController->create($request),
        $enquiryCreateMiddleware
    );
    $router->post(
        '/api/v1/enquiries/create',
        static fn (Request $request): Response => $enquiryController->create($request),
        $enquiryCreateMiddleware
    );

    // 3. Administrator Authentication Endpoints
    $adminUserRepository = new AdminUserRepository($databaseConfig);
    $passwordHasher = new PasswordHasher();
    $authorizationService = new AuthorizationService();
    $authService = new AuthService(
        $adminUserRepository,
        $passwordHasher,
        $sessionManager,
        $csrfToken,
        $authorizationService,
        $securityConfig,
        $logger
    );
    $authController = new AuthController($authService, $authorizationService, $rateLimitRepository);
    $authMiddleware = new AuthMiddleware($authService, $logger);

    $loginMiddleware = [
        new MethodMiddleware(['POST']),
        new RateLimitMiddleware(
            $rateLimitRepository,
            $securityConfig,
            $logger,
            'admin_login_ip',
            max(15, $securityConfig->loginRateLimitMax * 3),
            $securityConfig->loginRateLimitWindow,
            false
        ),
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
        new JsonBodyMiddleware(['POST']),
        new RateLimitMiddleware(
            $rateLimitRepository,
            $securityConfig,
            $logger,
            'admin_login',
            $securityConfig->loginRateLimitMax,
            $securityConfig->loginRateLimitWindow,
            true
        ),
    ];

    $router->post(
        '/api/v1/admin/login.php',
        static fn (Request $request): Response => $authController->login($request),
        $loginMiddleware
    );
    $router->post(
        '/api/v1/admin/login',
        static fn (Request $request): Response => $authController->login($request),
        $loginMiddleware
    );

    $logoutMiddleware = [
        new MethodMiddleware(['POST']),
        $authMiddleware,
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
    ];

    $router->post(
        '/api/v1/admin/logout.php',
        static fn (Request $request): Response => $authController->logout($request),
        $logoutMiddleware
    );
    $router->post(
        '/api/v1/admin/logout',
        static fn (Request $request): Response => $authController->logout($request),
        $logoutMiddleware
    );

    $meMiddleware = [
        new MethodMiddleware(['GET']),
        $authMiddleware,
    ];

    $router->get(
        '/api/v1/admin/me.php',
        static fn (Request $request): Response => $authController->me($request),
        $meMiddleware
    );
    $router->get(
        '/api/v1/admin/me',
        static fn (Request $request): Response => $authController->me($request),
        $meMiddleware
    );

    // 4. Admin Dashboard & Enquiry Management Endpoints (Prompt 32)
    $activityLogRepository = new ActivityLogRepository($databaseConfig);
    $notificationRepository = new NotificationRepository($databaseConfig);
    $adminEnquiryRepository = new AdminEnquiryRepository($databaseConfig);

    $dashboardController = new DashboardController($adminEnquiryRepository, $activityLogRepository);
    $adminEnquiryController = new AdminEnquiryController(
        $adminEnquiryRepository,
        $adminUserRepository,
        $activityLogRepository,
        $notificationRepository,
        $enquiryRepository,
        $mailerService
    );
    $notificationController = new NotificationController($notificationRepository, $activityLogRepository);
    $activityController = new ActivityController($activityLogRepository);

    $viewEnquiriesMiddleware = [
        new MethodMiddleware(['GET']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['enquiries.view'], [], $logger),
    ];

    foreach (['/api/v1/admin/dashboard.php', '/api/v1/admin/dashboard'] as $path) {
        $router->get($path, static fn (Request $request): Response => $dashboardController->summary($request), $viewEnquiriesMiddleware);
    }

    foreach (['/api/v1/admin/enquiries.php', '/api/v1/admin/enquiries'] as $path) {
        $router->get($path, static fn (Request $request): Response => $adminEnquiryController->index($request), $viewEnquiriesMiddleware);
    }

    foreach (['/api/v1/admin/enquiry.php', '/api/v1/admin/enquiry'] as $path) {
        $router->get($path, static fn (Request $request): Response => $adminEnquiryController->show($request), $viewEnquiriesMiddleware);
    }

    $updateStatusMiddleware = [
        new MethodMiddleware(['PATCH']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['enquiries.update_status'], [], $logger),
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
        new JsonBodyMiddleware(['PATCH']),
    ];

    foreach (['/api/v1/admin/enquiry-status.php', '/api/v1/admin/enquiry-status'] as $path) {
        $router->patch($path, static fn (Request $request): Response => $adminEnquiryController->updateStatus($request), $updateStatusMiddleware);
    }

    $addNoteMiddleware = [
        new MethodMiddleware(['POST']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['enquiries.add_note'], [], $logger),
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
        new JsonBodyMiddleware(['POST']),
    ];

    foreach (['/api/v1/admin/enquiry-note.php', '/api/v1/admin/enquiry-note'] as $path) {
        $router->post($path, static fn (Request $request): Response => $adminEnquiryController->addNote($request), $addNoteMiddleware);
    }

    $assignMiddleware = [
        new MethodMiddleware(['PATCH']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['enquiries.assign'], [], $logger),
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
        new JsonBodyMiddleware(['PATCH']),
    ];

    foreach (['/api/v1/admin/enquiry-assignment.php', '/api/v1/admin/enquiry-assignment'] as $path) {
        $router->patch($path, static fn (Request $request): Response => $adminEnquiryController->updateAssignment($request), $assignMiddleware);
    }

    $retryMailMiddleware = [
        new MethodMiddleware(['POST']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['enquiries.retry_mail'], [], $logger),
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
        new JsonBodyMiddleware(['POST']),
    ];
    foreach (['/api/v1/admin/enquiry-mail-retry.php', '/api/v1/admin/enquiry-mail-retry'] as $path) {
        $router->post($path, static fn (Request $request): Response => $adminEnquiryController->retryMail($request), $retryMailMiddleware);
    }

    $assignGetMiddleware = [
        new MethodMiddleware(['GET']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['enquiries.assign'], [], $logger),
    ];

    foreach (['/api/v1/admin/assignees.php', '/api/v1/admin/assignees'] as $path) {
        $router->get($path, static fn (Request $request): Response => $adminEnquiryController->listAssignees($request), $assignGetMiddleware);
    }

    $notificationsMiddleware = [
        new MethodMiddleware(['GET']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['notifications.manage_own'], [], $logger),
    ];

    foreach (['/api/v1/admin/notifications.php', '/api/v1/admin/notifications'] as $path) {
        $router->get($path, static fn (Request $request): Response => $notificationController->index($request), $notificationsMiddleware);
    }

    $notificationReadMiddleware = [
        new MethodMiddleware(['PATCH']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['notifications.manage_own'], [], $logger),
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
        new JsonBodyMiddleware(['PATCH']),
    ];

    foreach (['/api/v1/admin/notification-read.php', '/api/v1/admin/notification-read'] as $path) {
        $router->patch($path, static fn (Request $request): Response => $notificationController->markRead($request), $notificationReadMiddleware);
    }

    $activityMiddleware = [
        new MethodMiddleware(['GET']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['activity.view'], [], $logger),
    ];

    foreach (['/api/v1/admin/activity.php', '/api/v1/admin/activity'] as $path) {
        $router->get($path, static fn (Request $request): Response => $activityController->index($request), $activityMiddleware);
    }

    $serviceRepository = new ServiceRepository($databaseConfig);
    $cmsPageRepo = new CmsPageRepository($databaseConfig);
    $cmsSectionRepo = new CmsSectionRepository($databaseConfig);
    $cmsRevisionRepo = new CmsRevisionRepository($databaseConfig);
    $cmsSettingsRepo = new CmsSettingsRepository($databaseConfig);
    $cmsMediaRepo = new CmsMediaRepository($databaseConfig);
    $cmsNavRepo = new CmsNavigationRepository($databaseConfig);

    $cmsRevisionService = new CmsRevisionService(
        $cmsPageRepo,
        $cmsSectionRepo,
        $cmsRevisionRepo,
        $databaseConfig,
        $cmsSettingsRepo,
        null,
        $cmsNavRepo,
        $cmsMediaRepo
    );
    $cmsPageService = new CmsPageService(
        $cmsPageRepo,
        $cmsSectionRepo,
        $cmsRevisionService,
        $activityLogRepository,
        $databaseConfig,
        null,
        $cmsSettingsRepo
    );
    $cmsDesignSettingsService = new CmsDesignSettingsService($cmsSettingsRepo);
    $cmsInnerBannerService = new CmsInnerBannerService();

    $cmsPreviewDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cms-preview';
    $cmsPreviewService = new CmsPublishingPreviewService(
        $cmsPageRepo,
        $cmsSectionRepo,
        $cmsNavRepo,
        $cmsMediaRepo,
        $cmsSettingsRepo,
        $cmsPreviewDir,
        null,
        $serviceRepository
    );
    $cmsReleaseService = new CmsReleaseService(
        $cmsPageRepo,
        $cmsSectionRepo,
        $cmsNavRepo,
        $cmsMediaRepo,
        $cmsSettingsRepo,
        $cmsPageService,
        $cmsPreviewService,
        null,
        null,
        null,
        $serviceRepository
    );

    $serviceCatalogueController = new ServiceCatalogueController($serviceRepository, $activityLogRepository, $cmsReleaseService);
    $serviceListMiddleware = [
        new MethodMiddleware(['GET']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['cms.pages.manage'], [], $logger),
    ];
    foreach (['/api/v1/admin/services.php', '/api/v1/admin/services'] as $path) {
        $router->get($path, static fn (Request $request): Response => $serviceCatalogueController->index($request), $serviceListMiddleware);
    }
    $serviceUpdateMiddleware = [
        new MethodMiddleware(['PATCH']),
        $authMiddleware,
        new RoleMiddleware($authorizationService, ['cms.pages.manage'], [], $logger),
        new CsrfMiddleware($csrfToken, $securityConfig, $logger),
        new JsonBodyMiddleware(['PATCH']),
    ];
    foreach (['/api/v1/admin/services.php', '/api/v1/admin/services'] as $path) {
        $router->patch($path, static fn (Request $request): Response => $serviceCatalogueController->update($request), $serviceUpdateMiddleware);
    }
    $publicServicesMiddleware = [new MethodMiddleware(['GET'])];
    foreach (['/api/v1/services.php', '/api/v1/services'] as $path) {
        $router->get($path, static fn (Request $request): Response => $serviceCatalogueController->index($request), $publicServicesMiddleware);
    }

    // 4. CMS API Routes (Prompt 36)
    $cmsPageController = new CmsPageController(
        $cmsPageRepo,
        $cmsSectionRepo,
        $cmsPageService,
        $cmsRevisionService,
        $activityLogRepository,
        $cmsNavRepo,
        $cmsMediaRepo,
        $cmsSettingsRepo,
        $cmsReleaseService
    );
    $cmsSectionController = new CmsSectionController($cmsSectionRepo, $cmsPageRepo, $activityLogRepository, $databaseConfig, $cmsRevisionService, $cmsReleaseService);
    $cmsHeroCarouselController = new CmsHeroCarouselController($cmsSectionRepo, $cmsPageRepo, $activityLogRepository, $cmsMediaRepo, $cmsRevisionService, $cmsReleaseService);
    $cmsInnerBannerController = new CmsInnerBannerController(
        $cmsPageRepo,
        $cmsSectionRepo,
        $cmsSettingsRepo,
        $cmsMediaRepo,
        $cmsInnerBannerService,
        $cmsRevisionService,
        $activityLogRepository,
        $cmsReleaseService
    );
    $cmsDesignSettingsController = new CmsDesignSettingsController($cmsSettingsRepo, $cmsDesignSettingsService, $cmsRevisionService, $cmsReleaseService);

    // Pages
    $cmsPagesGet = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.pages.manage'], [], $logger)];
    foreach (['/api/v1/admin/cms/pages.php', '/api/v1/admin/cms/pages'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsPageController->listPages($r), $cmsPagesGet);
    }
    foreach (['/api/v1/admin/cms/page.php', '/api/v1/admin/cms/page'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsPageController->getPage($r), $cmsPagesGet);
    }
    foreach (['/api/v1/admin/cms/templates.php', '/api/v1/admin/cms/templates'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsPageController->listTemplates($r), $cmsPagesGet);
    }

    $cmsPageMutate = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.pages.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/page-create.php', '/api/v1/admin/cms/page-create'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsPageController->createPage($r), $cmsPageMutate);
    }

    $cmsPageUpdate = [new MethodMiddleware(['PATCH']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.pages.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PATCH'])];
    foreach (['/api/v1/admin/cms/page-update.php', '/api/v1/admin/cms/page-update'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsPageController->updatePage($r), $cmsPageUpdate);
    }
    $cmsPageDelete = [new MethodMiddleware(['DELETE']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.pages.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['DELETE'])];
    foreach (['/api/v1/admin/cms/page-delete.php', '/api/v1/admin/cms/page-delete'] as $p) {
        $router->delete($p, static fn (Request $r): Response => $cmsPageController->deletePage($r), $cmsPageDelete);
    }
    $cmsPagePublish = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.pages.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/page-publish.php', '/api/v1/admin/cms/page-publish'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsPageController->publishPage($r), $cmsPagePublish);
    }
    foreach (['/api/v1/admin/cms/page-duplicate.php', '/api/v1/admin/cms/page-duplicate'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsPageController->duplicatePage($r), $cmsPageMutate);
    }
    foreach (['/api/v1/admin/cms/page-revisions.php', '/api/v1/admin/cms/page-revisions'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsPageController->listRevisions($r), $cmsPagesGet);
    }
    foreach (['/api/v1/admin/cms/page-restore.php', '/api/v1/admin/cms/page-restore'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsPageController->restoreRevision($r), $cmsPageMutate);
    }
    foreach (['/api/v1/admin/cms/page-preview.php', '/api/v1/admin/cms/page-preview'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsPageController->previewPage($r), $cmsPagesGet);
        $router->post($p, static fn (Request $r): Response => $cmsPageController->previewPage($r), $cmsPageMutate);
    }

    // Sections
    $cmsSectionsGet = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger)];
    foreach (['/api/v1/admin/cms/sections.php', '/api/v1/admin/cms/sections'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsSectionController->listSections($r), $cmsSectionsGet);
    }
    foreach (['/api/v1/admin/cms/component-registry.php', '/api/v1/admin/cms/component-registry'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsSectionController->listComponentRegistry($r), $cmsSectionsGet);
    }

    $cmsSectionCreate = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/section-create.php', '/api/v1/admin/cms/section-create'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsSectionController->createSection($r), $cmsSectionCreate);
    }
    foreach (['/api/v1/admin/cms/section-reorder.php', '/api/v1/admin/cms/section-reorder'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsSectionController->reorderSections($r), $cmsSectionCreate);
    }

    $cmsSectionUpdate = [new MethodMiddleware(['PATCH']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PATCH'])];
    foreach (['/api/v1/admin/cms/section-update.php', '/api/v1/admin/cms/section-update'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsSectionController->updateSection($r), $cmsSectionUpdate);
    }

    $cmsSectionDelete = [new MethodMiddleware(['DELETE']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['DELETE'])];
    foreach (['/api/v1/admin/cms/section-delete.php', '/api/v1/admin/cms/section-delete'] as $p) {
        $router->delete($p, static fn (Request $r): Response => $cmsSectionController->deleteSection($r), $cmsSectionDelete);
    }

    // Hero Carousel (Website Management -> Homepage Hero Carousel)
    $cmsCarouselGet = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger)];
    foreach (['/api/v1/admin/cms/hero-carousel.php', '/api/v1/admin/cms/hero-carousel'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsHeroCarouselController->getCarousel($r), $cmsCarouselGet);
    }

    $cmsCarouselPut = [new MethodMiddleware(['PUT', 'POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PUT', 'POST'])];
    foreach (['/api/v1/admin/cms/hero-carousel.php', '/api/v1/admin/cms/hero-carousel'] as $p) {
        $router->put($p, static fn (Request $r): Response => $cmsHeroCarouselController->updateCarousel($r), $cmsCarouselPut);
        $router->post($p, static fn (Request $r): Response => $cmsHeroCarouselController->updateCarousel($r), $cmsCarouselPut);
    }

    $cmsCarouselSlideAdd = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/hero-carousel-slide.php', '/api/v1/admin/cms/hero-carousel-slide'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsHeroCarouselController->addSlide($r), $cmsCarouselSlideAdd);
    }

    $cmsCarouselSlideUpdate = [new MethodMiddleware(['PATCH', 'PUT']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PATCH', 'PUT'])];
    foreach (['/api/v1/admin/cms/hero-carousel-slide.php', '/api/v1/admin/cms/hero-carousel-slide'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsHeroCarouselController->updateSlide($r), $cmsCarouselSlideUpdate);
        $router->put($p, static fn (Request $r): Response => $cmsHeroCarouselController->updateSlide($r), $cmsCarouselSlideUpdate);
    }

    $cmsCarouselSlideDelete = [new MethodMiddleware(['DELETE']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['DELETE'])];
    foreach (['/api/v1/admin/cms/hero-carousel-slide.php', '/api/v1/admin/cms/hero-carousel-slide'] as $p) {
        $router->delete($p, static fn (Request $r): Response => $cmsHeroCarouselController->deleteSlide($r), $cmsCarouselSlideDelete);
    }

    $cmsCarouselReorder = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/hero-carousel-reorder.php', '/api/v1/admin/cms/hero-carousel-reorder'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsHeroCarouselController->reorderSlides($r), $cmsCarouselReorder);
    }

    $cmsCarouselPreviewGet = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger)];
    $cmsCarouselPreviewPost = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/hero-carousel-preview.php', '/api/v1/admin/cms/hero-carousel-preview'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsHeroCarouselController->previewCarousel($r), $cmsCarouselPreviewGet);
        $router->post($p, static fn (Request $r): Response => $cmsHeroCarouselController->previewCarousel($r), $cmsCarouselPreviewPost);
    }

    // Design Tokens & Settings
    $cmsDesignGet = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.design.manage'], [], $logger)];
    foreach (['/api/v1/admin/cms/design-tokens.php', '/api/v1/admin/cms/design-tokens'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsDesignSettingsController->getDesignTokens($r), $cmsDesignGet);
    }

    $cmsDesignUpdate = [new MethodMiddleware(['PATCH']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.design.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PATCH'])];
    foreach (['/api/v1/admin/cms/design-tokens.php', '/api/v1/admin/cms/design-tokens'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsDesignSettingsController->updateDesignTokens($r), $cmsDesignUpdate);
    }

    $cmsSettingsGet = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.settings.manage'], [], $logger)];
    foreach (['/api/v1/admin/cms/settings.php', '/api/v1/admin/cms/settings'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsDesignSettingsController->getSettings($r), $cmsSettingsGet);
    }

    $cmsSettingsUpdate = [new MethodMiddleware(['PATCH']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.settings.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PATCH'])];
    foreach (['/api/v1/admin/cms/settings.php', '/api/v1/admin/cms/settings'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsDesignSettingsController->updateSettings($r), $cmsSettingsUpdate);
    }

    // Common Inner Page Banner (Website Management -> Inner Pages Banner)
    $cmsBannerSettingsGet = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.settings.manage'], [], $logger)];
    foreach (['/api/v1/admin/cms/inner-banner-settings.php', '/api/v1/admin/cms/inner-banner-settings'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsInnerBannerController->getGlobalSettings($r), $cmsBannerSettingsGet);
    }

    $cmsBannerSettingsPut = [new MethodMiddleware(['PUT', 'PATCH']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.settings.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PUT', 'PATCH'])];
    foreach (['/api/v1/admin/cms/inner-banner-settings.php', '/api/v1/admin/cms/inner-banner-settings'] as $p) {
        $router->put($p, static fn (Request $r): Response => $cmsInnerBannerController->updateGlobalSettings($r), $cmsBannerSettingsPut);
        $router->patch($p, static fn (Request $r): Response => $cmsInnerBannerController->updateGlobalSettings($r), $cmsBannerSettingsPut);
    }

    $cmsBannerPageGet = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger)];
    foreach (['/api/v1/admin/cms/inner-banner-page.php', '/api/v1/admin/cms/inner-banner-page'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsInnerBannerController->getPageBanner($r), $cmsBannerPageGet);
    }
    foreach (['/api/v1/admin/cms/inner-banner-revisions.php', '/api/v1/admin/cms/inner-banner-revisions'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsInnerBannerController->listRevisions($r), $cmsBannerPageGet);
    }
    foreach (['/api/v1/admin/cms/inner-banner-preview.php', '/api/v1/admin/cms/inner-banner-preview'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsInnerBannerController->previewPageBanner($r), $cmsBannerPageGet);
    }

    $cmsBannerPageMutate = [new MethodMiddleware(['PUT', 'PATCH', 'POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PUT', 'PATCH', 'POST'])];
    foreach (['/api/v1/admin/cms/inner-banner-page.php', '/api/v1/admin/cms/inner-banner-page'] as $p) {
        $router->put($p, static fn (Request $r): Response => $cmsInnerBannerController->updatePageBanner($r), $cmsBannerPageMutate);
        $router->patch($p, static fn (Request $r): Response => $cmsInnerBannerController->updatePageBanner($r), $cmsBannerPageMutate);
        $router->post($p, static fn (Request $r): Response => $cmsInnerBannerController->updatePageBanner($r), $cmsBannerPageMutate);
    }

    $cmsBannerRestore = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.content.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/inner-banner-revisions.php', '/api/v1/admin/cms/inner-banner-revisions'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsInnerBannerController->restoreRevision($r), $cmsBannerRestore);
    }

    // 5. Media Library API Routes (Prompt 37)
    $backendRoot = dirname(__DIR__, 2);
    $storageDir = rtrim($backendRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads';
    $cmsUploadService = new CmsUploadService($storageDir);
    $cmsMediaRefService = new CmsMediaReferenceService(
        $cmsSectionRepo,
        $cmsPageRepo,
        $cmsSettingsRepo,
        $cmsRevisionRepo,
    );
    $cmsMediaController = new CmsMediaController($cmsMediaRepo, $cmsUploadService, $cmsMediaRefService, $storageDir, $activityLogRepository, $logger, $cmsRevisionService);

    $cmsMediaView = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.media.view'], [], $logger)];
    foreach (['/api/v1/admin/cms/media.php', '/api/v1/admin/cms/media'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsMediaController->listMedia($r), $cmsMediaView);
    }
    foreach (['/api/v1/admin/cms/media-detail.php', '/api/v1/admin/cms/media-detail'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsMediaController->getMediaDetail($r), $cmsMediaView);
    }

    $cmsMediaUpload = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.media.upload'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger)];
    foreach (['/api/v1/admin/cms/media-upload.php', '/api/v1/admin/cms/media-upload'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsMediaController->uploadMedia($r), $cmsMediaUpload);
    }

    $cmsMediaUpdate = [new MethodMiddleware(['PATCH']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.media.update'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PATCH'])];
    foreach (['/api/v1/admin/cms/media-update.php', '/api/v1/admin/cms/media-update'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsMediaController->updateMedia($r), $cmsMediaUpdate);
    }

    $cmsMediaDelete = [new MethodMiddleware(['DELETE']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.media.delete'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['DELETE'])];
    foreach (['/api/v1/admin/cms/media-delete.php', '/api/v1/admin/cms/media-delete'] as $p) {
        $router->delete($p, static fn (Request $r): Response => $cmsMediaController->deleteMedia($r), $cmsMediaDelete);
    }

    $cmsMediaDelivery = new CmsMediaDeliveryController($cmsMediaRepo, $storageDir);
    $mediaServeMiddleware = [new MethodMiddleware(['GET'])];
    foreach (['/api/v1/media/serve.php', '/api/v1/media/serve'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsMediaDelivery->serve($r), $mediaServeMiddleware);
    }

    $cmsMediaReplace = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.media.update'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger)];
    foreach (['/api/v1/admin/cms/media-replace.php', '/api/v1/admin/cms/media-replace'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsMediaController->replaceMedia($r), $cmsMediaReplace);
    }

    // 6. Navigation & Footer API Routes (Prompt 38 & 38A)
    $activityLogRepo = new ActivityLogRepository($databaseConfig);
    $cmsNavFooterService = new CmsNavigationFooterService($cmsNavRepo);
    $cmsNavController = new CmsNavigationController($cmsNavRepo, $cmsNavFooterService, $activityLogRepo, $cmsRevisionService, $cmsReleaseService);
    $cmsFooterController = new CmsFooterController($cmsNavRepo, $activityLogRepo, $cmsRevisionService, $cmsReleaseService);

    $cmsNavView = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.navigation.view'], [], $logger)];
    foreach (['/api/v1/admin/cms/navigation.php', '/api/v1/admin/cms/navigation'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsNavController->listNavigation($r), $cmsNavView);
    }
    foreach (['/api/v1/admin/cms/navigation-detail.php', '/api/v1/admin/cms/navigation-detail'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsNavController->getNavigationDetail($r), $cmsNavView);
    }

    $cmsNavManage = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.navigation.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/navigation-item-create.php', '/api/v1/admin/cms/navigation-item-create'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsNavController->createNavigationItem($r), $cmsNavManage);
    }
    foreach (['/api/v1/admin/cms/menu-create.php', '/api/v1/admin/cms/menu-create'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsNavController->createMenu($r), $cmsNavManage);
    }
    foreach (['/api/v1/admin/cms/navigation-reorder.php', '/api/v1/admin/cms/navigation-reorder'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsNavController->reorderNavigation($r), $cmsNavManage);
    }

    $cmsNavUpdate = [new MethodMiddleware(['PATCH']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.navigation.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PATCH'])];
    foreach (['/api/v1/admin/cms/navigation-item-update.php', '/api/v1/admin/cms/navigation-item-update'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsNavController->updateNavigationItem($r), $cmsNavUpdate);
    }
    foreach (['/api/v1/admin/cms/menu-update.php', '/api/v1/admin/cms/menu-update'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsNavController->updateMenu($r), $cmsNavUpdate);
    }

    $cmsNavDelete = [new MethodMiddleware(['DELETE']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.navigation.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['DELETE'])];
    foreach (['/api/v1/admin/cms/navigation-item-delete.php', '/api/v1/admin/cms/navigation-item-delete'] as $p) {
        $router->delete($p, static fn (Request $r): Response => $cmsNavController->deleteNavigationItem($r), $cmsNavDelete);
    }

    $cmsFooterView = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.footer.view'], [], $logger)];
    foreach (['/api/v1/admin/cms/footer.php', '/api/v1/admin/cms/footer'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsFooterController->listFooter($r), $cmsFooterView);
    }

    $cmsFooterManage = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.footer.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/footer-column-create.php', '/api/v1/admin/cms/footer-column-create'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsFooterController->createFooterColumn($r), $cmsFooterManage);
    }
    foreach (['/api/v1/admin/cms/footer-link-create.php', '/api/v1/admin/cms/footer-link-create'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsFooterController->createFooterLink($r), $cmsFooterManage);
    }
    foreach (['/api/v1/admin/cms/footer-reorder.php', '/api/v1/admin/cms/footer-reorder'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsFooterController->reorderFooter($r), $cmsFooterManage);
    }

    $cmsFooterUpdate = [new MethodMiddleware(['PATCH']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.footer.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PATCH'])];
    foreach (['/api/v1/admin/cms/footer-column-update.php', '/api/v1/admin/cms/footer-column-update'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsFooterController->updateFooterColumn($r), $cmsFooterUpdate);
    }
    foreach (['/api/v1/admin/cms/footer-link-update.php', '/api/v1/admin/cms/footer-link-update'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsFooterController->updateFooterLink($r), $cmsFooterUpdate);
    }

    $cmsFooterDelete = [new MethodMiddleware(['DELETE']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.footer.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['DELETE'])];
    foreach (['/api/v1/admin/cms/footer-column-delete.php', '/api/v1/admin/cms/footer-column-delete'] as $p) {
        $router->delete($p, static fn (Request $r): Response => $cmsFooterController->deleteFooterColumn($r), $cmsFooterDelete);
    }
    foreach (['/api/v1/admin/cms/footer-link-delete.php', '/api/v1/admin/cms/footer-link-delete'] as $p) {
        $router->delete($p, static fn (Request $r): Response => $cmsFooterController->deleteFooterLink($r), $cmsFooterDelete);
    }

    // 7. SEO & Metadata Management API Routes (Prompt 39)
    $cmsSeoController = new CmsSeoController($cmsPageRepo, $activityLogRepo, $cmsSettingsRepo, $cmsMediaRepo, $databaseConfig, $cmsRevisionService, $cmsReleaseService);

    $cmsSeoView = [new MethodMiddleware(['GET']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.seo.view'], [], $logger)];
    foreach (['/api/v1/admin/cms/seo.php', '/api/v1/admin/cms/seo'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsSeoController->listSeo($r), $cmsSeoView);
    }
    foreach (['/api/v1/admin/cms/seo-detail.php', '/api/v1/admin/cms/seo-detail'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsSeoController->getSeoDetail($r), $cmsSeoView);
    }
    foreach (['/api/v1/admin/cms/seo-overview.php', '/api/v1/admin/cms/seo-overview'] as $p) {
        $router->get($p, static fn (Request $r): Response => $cmsSeoController->getSeoOverview($r), $cmsSeoView);
    }

    $cmsSeoManage = [new MethodMiddleware(['PATCH']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.seo.manage'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['PATCH'])];
    foreach (['/api/v1/admin/cms/seo-update.php', '/api/v1/admin/cms/seo-update'] as $p) {
        $router->patch($p, static fn (Request $r): Response => $cmsSeoController->updateSeo($r), $cmsSeoManage);
    }

    $cmsSeoValidate = [new MethodMiddleware(['POST']), $authMiddleware, new RoleMiddleware($authorizationService, ['cms.seo.validate'], [], $logger), new CsrfMiddleware($csrfToken, $securityConfig, $logger), new JsonBodyMiddleware(['POST'])];
    foreach (['/api/v1/admin/cms/seo-validate.php', '/api/v1/admin/cms/seo-validate'] as $p) {
        $router->post($p, static fn (Request $r): Response => $cmsSeoController->validateSeo($r), $cmsSeoValidate);
    }
};
