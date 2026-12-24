<?php declare(strict_types=1);

namespace App\Controllers;

use App\Config\RecaptchaConfig;
use App\Utils\CsrfToken;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Thin HTTP controller for issuing session-bound CSRF tokens and public reCAPTCHA settings.
 * Never returns session IDs, secret keys, and never logs the generated token.
 */
final class CsrfController
{
    public function __construct(
        private readonly CsrfToken $csrfToken,
        private readonly ?RecaptchaConfig $recaptchaConfig = null,
    ) {
    }

    public function issue(Request $request): Response
    {
        $token = $this->csrfToken->getOrCreate($request->isHttps());
        $recaptchaReady = $this->recaptchaConfig?->isConfiguredAndEnabled() === true;

        return Response::success([
            'csrf_token' => $token,
            'recaptcha_enabled' => $recaptchaReady,
            'recaptcha_site_key' => $recaptchaReady ? $this->recaptchaConfig->siteKey : '',
            'recaptcha_action' => $recaptchaReady ? $this->recaptchaConfig->expectedAction : '',
        ]);
    }
}
