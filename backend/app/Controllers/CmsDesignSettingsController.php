<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\CmsSettingsRepository;
use App\Services\CmsDesignSettingsService;
use App\Services\CmsReleaseService;
use App\Services\CmsRevisionService;
use App\Utils\Request;
use App\Utils\Response;
use InvalidArgumentException;
use Throwable;

final class CmsDesignSettingsController
{
    public function __construct(
        private readonly CmsSettingsRepository $settingsRepository,
        private readonly CmsDesignSettingsService $designSettingsService,
        private readonly ?CmsRevisionService $revisionService = null,
        private readonly ?CmsReleaseService $releaseService = null,
    ) {
    }

    public function getDesignTokens(Request $request): Response
    {
        $format = strtolower(trim((string) ($request->query('format') ?? 'json')));
        if ($format !== '' && !in_array($format, ['json', 'css'], true)) {
            return Response::error('VALIDATION_ERROR', "Unsupported format requested; expected 'json' or 'css'.", 422);
        }

        try {
            $tokens = $this->settingsRepository->getAllDesignTokens();
            if ($format === 'css') {
                $css = CmsDesignSettingsService::renderDesignTokenCss($tokens);
                return Response::css($css !== '' ? $css : "/* No active CMS design token overrides */\n");
            }

            $data = [];
            foreach ($tokens as $token) {
                $data[] = $token->toArray();
            }
            return Response::json(['success' => true, 'data' => ['design_tokens' => $data]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateDesignTokens(Request $request): Response
    {
        $body = $request->jsonBody();
        $tokens = $body['tokens'] ?? [];
        if (!is_array($tokens)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Tokens array is required.']], 422);
        }

        try {
            foreach ($tokens as $key => $value) {
                $this->designSettingsService->updateToken((string) $key, (string) $value);
            }
            $adminId = $request->attribute('admin_id');
            if ($this->revisionService !== null && is_int($adminId)) {
                $this->revisionService->captureGlobalState($adminId, 'draft');
            }
            $releaseSync = $this->releaseService?->syncIfDeployed();
            $updated = $this->settingsRepository->getAllDesignTokens();
            $data = [];
            foreach ($updated as $t) {
                $data[] = $t->toArray();
            }
            $payload = ['design_tokens' => $data];
            if ($releaseSync !== null) {
                $payload['release_sync'] = $releaseSync;
            }
            return Response::json(['success' => true, 'data' => $payload]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function getSettings(Request $request): Response
    {
        try {
            $settings = $this->settingsRepository->getAllSettings();
            $data = [];
            foreach ($settings as $setting) {
                $data[] = $setting->toArray();
            }
            return Response::json(['success' => true, 'data' => ['settings' => $data]]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateSettings(Request $request): Response
    {
        $body = $request->jsonBody();
        $settings = $body['settings'] ?? [];
        if (!is_array($settings)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Settings array is required.']], 422);
        }

        try {
            foreach ($settings as $key => $value) {
                $this->designSettingsService->updateSetting((string) $key, $value !== null ? (string) $value : null);
            }
            $adminId = $request->attribute('admin_id');
            if ($this->revisionService !== null && is_int($adminId)) {
                $this->revisionService->captureGlobalState($adminId, 'draft');
            }
            $releaseSync = $this->releaseService?->syncIfDeployed();
            $updated = $this->settingsRepository->getAllSettings();
            $data = [];
            foreach ($updated as $s) {
                $data[] = $s->toArray();
            }
            $payload = ['settings' => $data];
            if ($releaseSync !== null) {
                $payload['release_sync'] = $releaseSync;
            }
            return Response::json(['success' => true, 'data' => $payload]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }
}
