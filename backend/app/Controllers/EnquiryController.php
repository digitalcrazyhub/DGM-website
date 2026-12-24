<?php declare(strict_types=1);

namespace App\Controllers;

use App\Config\SecurityConfig;
use App\Services\EnquirySubmissionService;
use App\Services\RecaptchaVerifier;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\Response;
use Throwable;

/**
 * Thin HTTP controller for public contact enquiry submissions.
 * Contains zero SQL queries and zero email/SMTP transport logic.
 */
final class EnquiryController
{
    public function __construct(
        private readonly EnquirySubmissionService $submissionService,
        private readonly SecurityConfig $securityConfig,
        private readonly ?Logger $logger = null,
        private readonly ?RecaptchaVerifier $recaptchaVerifier = null,
    ) {
    }

    public function create(Request $request): Response
    {
        if (!$this->securityConfig->isEnquirySubmissionEnabled()) {
            return $this->disabledResponse();
        }

        $payload = $request->jsonBody();

        // Silent honeypot protection: never reveal detection, never insert, never log honeypot content
        $honeypotValue = $payload['website_url'] ?? '';
        if (!is_string($honeypotValue) || trim($honeypotValue) !== '') {
            $this->logger?->security('Public enquiry honeypot triggered', [
                'path' => $request->path(),
                'ip' => $request->clientIp(),
            ]);

            return Response::success(
                data: ['status' => 'received'],
                message: 'Thank you. Your enquiry has been received by DGM Facility Services.',
                statusCode: 201
            );
        }

        if ($this->recaptchaVerifier !== null) {
            $recaptchaResult = $this->recaptchaVerifier->verify(
                $payload['recaptcha_token'] ?? '',
                $request->clientIp()
            );

            if (!$recaptchaResult['ok']) {
                $isServerIssue = in_array($recaptchaResult['code'], [
                    RecaptchaVerifier::CODE_CONFIGURATION_ERROR,
                    RecaptchaVerifier::CODE_UNAVAILABLE,
                ], true);

                return Response::error(
                    code: $isServerIssue ? 'RECAPTCHA_UNAVAILABLE' : 'RECAPTCHA_FAILED',
                    message: $recaptchaResult['message'],
                    statusCode: $isServerIssue ? 503 : 422
                );
            }
        }

        try {
            $result = $this->submissionService->submit($payload, $request->clientIp());
        } catch (Throwable $exception) {
            $this->logger?->error('Public enquiry persistence failed', [
                'exception' => $exception::class,
                'path' => $request->path(),
            ]);

            return Response::error(
                'INTERNAL_ERROR',
                'We could not process your enquiry right now. Please try again later or email dgmfacilityservices@gmail.com.',
                500
            );
        }

        if ($result['outcome'] === 'disabled') {
            return $this->disabledResponse();
        }

        if ($result['outcome'] === 'validation_error') {
            return Response::error(
                code: 'VALIDATION_ERROR',
                message: 'Please review the highlighted fields and try again.',
                statusCode: 422,
                fields: $result['errors'] ?? []
            );
        }

        if ($result['outcome'] === 'duplicate') {
            return Response::error(
                code: 'DUPLICATE_ENQUIRY',
                message: 'A similar enquiry was already received a short time ago. Please wait a few minutes before sending again.',
                statusCode: 409
            );
        }

        $enquiry = $result['enquiry'] ?? null;
        if ($enquiry === null) {
            return Response::error(
                'INTERNAL_ERROR',
                'We could not process your enquiry right now.',
                500
            );
        }

        return Response::success(
            data: $enquiry->toPublicConfirmation(),
            message: 'Thank you. Your enquiry has been received by DGM Facility Services.',
            statusCode: 201
        );
    }

    private function disabledResponse(): Response
    {
        return Response::error(
            code: 'ENQUIRY_SUBMISSIONS_DISABLED',
            message: 'Online enquiry submissions are currently unavailable. Please email dgmfacilityservices@gmail.com directly.',
            statusCode: 503
        );
    }
}
