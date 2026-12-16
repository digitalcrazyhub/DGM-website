<?php declare(strict_types=1);

namespace App\Controllers;

use App\Utils\CsrfToken;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Thin HTTP controller for issuing session-bound CSRF tokens.
 * Never returns session IDs and never logs the generated token.
 */
final class CsrfController
{
    public function __construct(
        private readonly CsrfToken $csrfToken,
    ) {
    }

    public function issue(Request $request): Response
    {
        $token = $this->csrfToken->getOrCreate($request->isHttps());

        return Response::success([
            'csrf_token' => $token,
        ]);
    }
}
