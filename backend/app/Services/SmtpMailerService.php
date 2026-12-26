<?php declare(strict_types=1);

namespace App\Services;

use App\Config\AppConfig;
use App\Config\MailConfig;
use App\Models\Enquiry;
use App\Repositories\EnquiryRepository;
use App\Utils\Logger;
use App\Utils\Sanitizer;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * Authenticated SMTP delivery service built on PHPMailer.
 *
 * Security & reliability design:
 * - Exclusively uses authenticated encrypted SMTP ($mail->isSMTP()), never PHP mail().
 * - Enforces TLS/SSL peer verification and blocks CRLF header injection.
 * - Executes strictly after database persistence commit so delivery issues never lose enquiries.
 * - Classifies disabled, temporary_failure, configuration_error, and sent outcomes cleanly.
 * - Exposes concurrency-safe persisted enquiry notification helper ready for future manual retry.
 */
final class SmtpMailerService
{
    public const STATUS_SENT = 'sent';
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_TEMPORARY_FAILURE = 'temporary_failure';
    public const STATUS_CONFIGURATION_ERROR = 'configuration_error';
    public const STATUS_INVALID_RECIPIENT = 'invalid_recipient';
    public const STATUS_ALREADY_NOTIFIED = 'already_notified';

    private const MAX_STORED_ERROR_LENGTH = 500;

    /**
     * @param null|callable(MailConfig): object $mailerFactory Optional factory used solely in isolated tests
     */
    public function __construct(
        private readonly MailConfig $mailConfig,
        private readonly AppConfig $appConfig,
        private readonly EnquiryEmailTemplate $template,
        private readonly ?Logger $logger = null,
        private readonly mixed $mailerFactory = null,
    ) {
    }

    /**
     * Send the internal company notification email for a persisted enquiry.
     *
     * @return array{
     *   status: 'sent'|'disabled'|'temporary_failure'|'configuration_error',
     *   notified_at_utc: ?string,
     *   error_summary: ?string
     * }
     */
    public function sendEnquiryNotification(Enquiry $enquiry): array
    {
        if (!$this->mailConfig->isEnabled()) {
            $summary = 'SMTP delivery disabled.';
            $this->logger?->info('Company enquiry email skipped: SMTP disabled', [
                'reference_code' => $enquiry->referenceCode,
                'status' => self::STATUS_DISABLED,
            ], 'mail');

            return [
                'status' => self::STATUS_DISABLED,
                'notified_at_utc' => null,
                'error_summary' => $summary,
            ];
        }

        $configError = $this->mailConfig->configurationError();
        if ($configError !== null) {
            $summary = $this->truncateSummary($configError);
            $this->logMailFailure($enquiry->referenceCode, self::STATUS_CONFIGURATION_ERROR, $summary);

            return [
                'status' => self::STATUS_CONFIGURATION_ERROR,
                'notified_at_utc' => null,
                'error_summary' => $summary,
            ];
        }

        if ($this->mailerFactory === null && !class_exists(PHPMailer::class)) {
            $summary = 'SMTP transport dependency (PHPMailer) is not installed.';
            $this->logMailFailure($enquiry->referenceCode, self::STATUS_CONFIGURATION_ERROR, $summary);

            return [
                'status' => self::STATUS_CONFIGURATION_ERROR,
                'notified_at_utc' => null,
                'error_summary' => $summary,
            ];
        }

        $cleanReplyEmail = Sanitizer::normalizeEmail($enquiry->email);
        $cleanReplyName = $this->stripHeaderControls($enquiry->fullName);

        if (
            Sanitizer::hasHeaderInjectionChars($enquiry->email)
            || Sanitizer::hasHeaderInjectionChars($enquiry->fullName)
            || Sanitizer::hasHeaderInjectionChars($enquiry->referenceCode)
            || filter_var($cleanReplyEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            $summary = 'Email header safety check rejected malformed customer email or header value.';
            $this->logMailFailure($enquiry->referenceCode, self::STATUS_CONFIGURATION_ERROR, $summary);

            return [
                'status' => self::STATUS_CONFIGURATION_ERROR,
                'notified_at_utc' => null,
                'error_summary' => $summary,
            ];
        }

        $rendered = $this->template->buildCompanyNotification($enquiry, $this->appConfig);
        $cleanSubject = $this->stripHeaderControls($rendered['subject']);

        if (Sanitizer::hasHeaderInjectionChars($cleanSubject) || $cleanSubject === '') {
            $summary = 'Email header safety check failed for notification subject.';
            $this->logMailFailure($enquiry->referenceCode, self::STATUS_CONFIGURATION_ERROR, $summary);

            return [
                'status' => self::STATUS_CONFIGURATION_ERROR,
                'notified_at_utc' => null,
                'error_summary' => $summary,
            ];
        }

        try {
            $mailer = $this->createMailerInstance();

            $mailer->isSMTP();
            $mailer->SMTPDebug = 0;
            $mailer->Debugoutput = static function (): void {
            };
            $mailer->Host = $this->mailConfig->host;
            $mailer->Port = $this->mailConfig->port;
            $mailer->SMTPAuth = true;
            $mailer->Username = $this->mailConfig->username;
            $mailer->Password = $this->mailConfig->password;
            $mailer->SMTPSecure = $this->mailConfig->encryption === 'ssl'
                ? 'ssl'
                : 'tls';
            $mailer->SMTPAutoTLS = true;
            $mailer->Timeout = $this->mailConfig->timeoutSeconds;
            $mailer->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false,
                ],
            ];
            $mailer->CharSet = 'UTF-8';
            $mailer->Encoding = 'quoted-printable';
            $mailer->XMailer = ' ';
            $mailer->Sender = $this->mailConfig->fromAddress;
            $fromDomain = substr(strrchr($this->mailConfig->fromAddress, '@') ?: '', 1);
            if ($fromDomain !== '') {
                $mailer->Hostname = $fromDomain;
            }

            $mailer->setFrom(
                $this->mailConfig->fromAddress,
                'DGM Website Enquiry'
            );
            $mailer->addAddress(
                $this->mailConfig->toAddress,
                $this->stripHeaderControls($this->mailConfig->toName)
            );
            $mailer->addReplyTo($cleanReplyEmail, $cleanReplyName);

            $mailer->Subject = $cleanSubject;
            $mailer->isHTML(true);
            $mailer->Body = $rendered['html'];
            $mailer->AltBody = $rendered['text'];

            $sent = $mailer->send();
            if ($sent !== true) {
                $errorInfo = is_string($mailer->ErrorInfo ?? null) ? $mailer->ErrorInfo : '';
                $classification = $this->classifyFailure($errorInfo);
                $summary = $this->sanitizeMailException($errorInfo, $classification);
                $this->logMailFailure($enquiry->referenceCode, $classification, $summary);

                return [
                    'status' => $classification,
                    'notified_at_utc' => null,
                    'error_summary' => $summary,
                ];
            }

            $notifiedAtUtc = gmdate('Y-m-d H:i:s');
            $this->logger?->info('Company enquiry notification email accepted by SMTP', [
                'reference_code' => $enquiry->referenceCode,
                'status' => self::STATUS_SENT,
                'channel' => 'admin_notification',
                'recipient' => $this->maskEmail($this->mailConfig->toAddress),
                'reply_to' => $this->maskEmail($cleanReplyEmail),
                'accepted_at_utc' => $notifiedAtUtc,
            ], 'mail');

            return [
                'status' => self::STATUS_SENT,
                'notified_at_utc' => $notifiedAtUtc,
                'error_summary' => null,
            ];
        } catch (Throwable $exception) {
            $classification = $this->classifyFailure($exception->getMessage());
            $summary = $this->sanitizeMailException($exception->getMessage(), $classification);
            $this->logMailFailure($enquiry->referenceCode, $classification, $summary);

            return [
                'status' => $classification,
                'notified_at_utc' => null,
                'error_summary' => $summary,
            ];
        }
    }

    /**
     * Coordinate post-commit or future admin manual retry delivery using an advisory lock
     * and an atomic `email_notified_at IS NULL` DB update guard to prevent duplicate sends.
     *
     * @return array{
     *   status: 'sent'|'disabled'|'temporary_failure'|'configuration_error'|'already_notified',
     *   notified_at_utc: ?string,
     *   error_summary: ?string
     * }
     */
    public function deliverAndTrackPersistedEnquiry(Enquiry $enquiry, EnquiryRepository $repository): array
    {
        if ($enquiry->id === null || $enquiry->id <= 0) {
            return [
                'status' => self::STATUS_CONFIGURATION_ERROR,
                'notified_at_utc' => null,
                'error_summary' => 'Enquiry must be persisted before SMTP notification.',
            ];
        }

        $lockAcquired = false;
        try {
            $lockAcquired = $repository->acquireMailDeliveryLock($enquiry->id, 2);
            if (!$lockAcquired) {
                $summary = 'Could not acquire mail delivery lock; concurrent notification may be in progress.';
                $this->logMailFailure($enquiry->referenceCode, self::STATUS_TEMPORARY_FAILURE, $summary);

                return [
                    'status' => self::STATUS_TEMPORARY_FAILURE,
                    'notified_at_utc' => null,
                    'error_summary' => $summary,
                ];
            }

            if ($repository->isEmailNotified($enquiry->id)) {
                return [
                    'status' => self::STATUS_ALREADY_NOTIFIED,
                    'notified_at_utc' => null,
                    'error_summary' => null,
                ];
            }

            $result = [
                'status' => self::STATUS_TEMPORARY_FAILURE,
                'notified_at_utc' => null,
                'error_summary' => 'Company enquiry notification failed unexpectedly.',
            ];
            try {
                $result = $this->sendEnquiryNotification($enquiry);
            } catch (Throwable $exception) {
                $summary = $this->sanitizeMailException($exception->getMessage(), self::STATUS_TEMPORARY_FAILURE);
                $this->logMailFailure($enquiry->referenceCode, self::STATUS_TEMPORARY_FAILURE, $summary);
                $result['error_summary'] = $summary;
            }

            if ($result['status'] === self::STATUS_SENT && $result['notified_at_utc'] !== null) {
                $repository->updateMailDeliverySuccessIfPending($enquiry->id, $result['notified_at_utc']);
            } elseif ($result['error_summary'] !== null) {
                $repository->updateMailDeliveryFailureIfPending($enquiry->id, $result['error_summary']);
            }

            // Send customer confirmation auto-reply independently so failure of either email never blocks the other
            $customerResult = [
                'status' => self::STATUS_TEMPORARY_FAILURE,
                'notified_at_utc' => null,
                'error_summary' => 'Customer confirmation failed unexpectedly.',
            ];
            try {
                $customerResult = $this->sendCustomerConfirmation($enquiry);
            } catch (Throwable $exception) {
                $summary = $this->sanitizeMailException($exception->getMessage(), self::STATUS_TEMPORARY_FAILURE);
                $this->logCustomerMailFailure($enquiry->referenceCode, self::STATUS_TEMPORARY_FAILURE, $summary);
                $customerResult['error_summary'] = $summary;
            }

            $result['admin_email_accepted'] = $result['status'] === self::STATUS_SENT;
            $result['customer_email_accepted'] = $customerResult['status'] === self::STATUS_SENT;
            $result['customer_status'] = $customerResult['status'];

            return $result;
        } finally {
            if ($lockAcquired) {
                try {
                    $repository->releaseMailDeliveryLock($enquiry->id);
                } catch (Throwable) {
                    // Advisory lock automatically releases on connection close
                }
            }
        }
    }

    private function createMailerInstance(): object
    {
        if ($this->mailerFactory !== null) {
            $factory = $this->mailerFactory;
            return $factory($this->mailConfig);
        }

        return new PHPMailer(true);
    }

    /**
     * @return 'temporary_failure'|'configuration_error'
     */
    private function classifyFailure(string $rawMessage): string
    {
        $lower = strtolower($rawMessage);

        foreach ([
            'could not authenticate',
            'smtp error: could not authenticate',
            'authentication failed',
            'username and password not accepted',
            '535 ',
            '534 ',
            '530 ',
            'invalid address',
            'from address failed',
            'certificate verify failed',
            'self signed certificate',
            'extension missing',
            'mailer_not_installed',
        ] as $configNeedle) {
            if (str_contains($lower, $configNeedle)) {
                return self::STATUS_CONFIGURATION_ERROR;
            }
        }

        foreach ([
            '550 5.1.1',
            '550-5.1.1',
            'user unknown',
            'does not exist',
            'recipient address rejected',
            'no such user',
            'mailbox unavailable',
        ] as $recipientNeedle) {
            if (str_contains($lower, $recipientNeedle)) {
                return self::STATUS_INVALID_RECIPIENT;
            }
        }

        return self::STATUS_TEMPORARY_FAILURE;
    }

    private function maskEmail(string $email): string
    {
        $clean = trim($email);
        $atPos = strrpos($clean, '@');
        if ($atPos === false || $atPos === 0) {
            return '[INVALID]';
        }
        $local = substr($clean, 0, $atPos);
        $domain = substr($clean, $atPos + 1);
        $visible = mb_substr($local, 0, min(2, mb_strlen($local, 'UTF-8')), 'UTF-8');
        return $visible . '***@' . $domain;
    }

    private function sanitizeMailException(string $rawMessage, string $classification): string
    {
        $clean = str_replace(["\r", "\n", "\0", "\t"], ' ', $rawMessage);
        if ($this->mailConfig->password !== '') {
            $clean = str_replace($this->mailConfig->password, '[REDACTED]', $clean);
        }
        if ($this->mailConfig->username !== '') {
            $clean = str_replace($this->mailConfig->username, '[REDACTED_USER]', $clean);
        }
        // Strip local server paths and stack markers before persistence or logging
        $clean = preg_replace('/([A-Za-z]:\\\\|\/)[A-Za-z0-9_.\-\/\\\\]+/', '[PATH]', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', ' ', trim($clean)) ?? '';

        $prefix = $classification === self::STATUS_CONFIGURATION_ERROR
            ? 'SMTP configuration/authentication failure'
            : 'SMTP temporary delivery failure';

        if ($clean === '') {
            return $prefix . '.';
        }

        return $this->truncateSummary($prefix . ': ' . $clean);
    }

    private function truncateSummary(string $summary): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $summary) ?? '';
        $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? '';

        if (mb_strlen($clean, 'UTF-8') > self::MAX_STORED_ERROR_LENGTH) {
            return mb_substr($clean, 0, self::MAX_STORED_ERROR_LENGTH - 3, 'UTF-8') . '...';
        }

        return $clean;
    }

    private function stripHeaderControls(string $value): string
    {
        $stripped = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        return preg_replace('/\s+/u', ' ', trim($stripped)) ?? '';
    }

    /**
     * Send the thank-you confirmation email back to the customer who submitted the enquiry.
     *
     * @return array{
     *   status: 'sent'|'disabled'|'temporary_failure'|'configuration_error',
     *   notified_at_utc: ?string,
     *   error_summary: ?string
     * }
     */
    public function sendCustomerConfirmation(Enquiry $enquiry): array
    {
        if (!$this->mailConfig->isEnabled()) {
            return [
                'status' => self::STATUS_DISABLED,
                'notified_at_utc' => null,
                'error_summary' => 'SMTP delivery disabled.',
            ];
        }

        $configError = $this->mailConfig->configurationError();
        if ($configError !== null) {
            $summary = $this->truncateSummary($configError);
            $this->logCustomerMailFailure($enquiry->referenceCode, self::STATUS_CONFIGURATION_ERROR, $summary);
            return [
                'status' => self::STATUS_CONFIGURATION_ERROR,
                'notified_at_utc' => null,
                'error_summary' => $summary,
            ];
        }

        $cleanCustomerEmail = Sanitizer::normalizeEmail($enquiry->email);
        $cleanCustomerName = $this->stripHeaderControls($enquiry->fullName);

        if (
            Sanitizer::hasHeaderInjectionChars($enquiry->email)
            || Sanitizer::hasHeaderInjectionChars($enquiry->fullName)
            || Sanitizer::hasHeaderInjectionChars($enquiry->referenceCode)
            || filter_var($cleanCustomerEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            $summary = 'Customer confirmation rejected malformed email or header value.';
            $this->logCustomerMailFailure($enquiry->referenceCode, self::STATUS_CONFIGURATION_ERROR, $summary);
            return [
                'status' => self::STATUS_CONFIGURATION_ERROR,
                'notified_at_utc' => null,
                'error_summary' => $summary,
            ];
        }

        $rendered = $this->template->buildCustomerConfirmation($enquiry, $this->appConfig);
        $cleanSubject = $this->stripHeaderControls($rendered['subject']);

        try {
            $mailer = $this->createMailerInstance();
            $mailer->isSMTP();
            $mailer->SMTPDebug = 0;
            $mailer->Debugoutput = static function (): void {
            };
            $mailer->Host = $this->mailConfig->host;
            $mailer->Port = $this->mailConfig->port;
            $mailer->SMTPAuth = true;
            $mailer->Username = $this->mailConfig->username;
            $mailer->Password = $this->mailConfig->password;
            $mailer->SMTPSecure = $this->mailConfig->encryption === 'ssl' ? 'ssl' : 'tls';
            $mailer->SMTPAutoTLS = true;
            $mailer->Timeout = $this->mailConfig->timeoutSeconds;
            $mailer->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false,
                ],
            ];
            $mailer->CharSet = 'UTF-8';
            $mailer->Encoding = 'quoted-printable';
            $mailer->XMailer = ' ';
            $mailer->Sender = $this->mailConfig->fromAddress;
            $fromDomain = substr(strrchr($this->mailConfig->fromAddress, '@') ?: '', 1);
            if ($fromDomain !== '') {
                $mailer->Hostname = $fromDomain;
            }
            if (method_exists($mailer, 'addCustomHeader')) {
                $mailer->addCustomHeader('Auto-Submitted', 'auto-replied');
            }

            $mailer->setFrom(
                $this->mailConfig->fromAddress,
                $this->stripHeaderControls($this->mailConfig->fromName)
            );
            $mailer->addAddress($cleanCustomerEmail, $cleanCustomerName);
            $mailer->addReplyTo(
                $this->mailConfig->toAddress,
                $this->stripHeaderControls($this->mailConfig->toName)
            );

            $mailer->Subject = $cleanSubject;
            $mailer->isHTML(true);
            $mailer->Body = $rendered['html'];
            $mailer->AltBody = $rendered['text'];

            $sent = $mailer->send();
            if ($sent !== true) {
                $errorInfo = is_string($mailer->ErrorInfo ?? null) ? $mailer->ErrorInfo : '';
                $classification = $this->classifyFailure($errorInfo);
                $summary = $this->sanitizeMailException($errorInfo, $classification);
                $this->logCustomerMailFailure($enquiry->referenceCode, $classification, $summary);
                return [
                    'status' => $classification,
                    'notified_at_utc' => null,
                    'error_summary' => $summary,
                ];
            }

            $notifiedAtUtc = gmdate('Y-m-d H:i:s');
            $this->logger?->info('Customer enquiry confirmation email accepted by SMTP', [
                'reference_code' => $enquiry->referenceCode,
                'status' => self::STATUS_SENT,
                'channel' => 'customer_auto_reply',
                'recipient' => $this->maskEmail($cleanCustomerEmail),
                'reply_to' => $this->maskEmail($this->mailConfig->toAddress),
                'accepted_at_utc' => $notifiedAtUtc,
            ], 'mail');

            return [
                'status' => self::STATUS_SENT,
                'notified_at_utc' => $notifiedAtUtc,
                'error_summary' => null,
            ];
        } catch (Throwable $exception) {
            $classification = $this->classifyFailure($exception->getMessage());
            $summary = $this->sanitizeMailException($exception->getMessage(), $classification);
            $this->logCustomerMailFailure($enquiry->referenceCode, $classification, $summary);
            return [
                'status' => $classification,
                'notified_at_utc' => null,
                'error_summary' => $summary,
            ];
        }
    }

    private function logMailFailure(string $referenceCode, string $classification, string $summary): void
    {
        $this->logger?->error('Company enquiry notification email failed', [
            'reference_code' => $referenceCode,
            'status' => $classification,
            'summary' => $summary,
        ], 'mail');
    }

    private function logCustomerMailFailure(string $referenceCode, string $classification, string $summary): void
    {
        $this->logger?->error('Customer enquiry confirmation email failed', [
            'reference_code' => $referenceCode,
            'status' => $classification,
            'summary' => $summary,
        ], 'mail');
    }
}
