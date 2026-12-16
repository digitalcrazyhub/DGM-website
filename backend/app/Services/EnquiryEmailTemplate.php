<?php declare(strict_types=1);

namespace App\Services;

use App\Config\AppConfig;
use App\Config\DomainCatalog;
use App\Models\Enquiry;
use App\Utils\Sanitizer;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Generates sanitized, responsive company-notification HTML and plain-text emails
 * for persisted website enquiries. Strictly decoupled from SMTP transport.
 */
final class EnquiryEmailTemplate
{
    /**
     * Build subject, responsive HTML body, and plain-text alternative for internal notification.
     *
     * @return array{subject: string, html: string, text: string}
     */
    public function buildCompanyNotification(Enquiry $enquiry, AppConfig $appConfig): array
    {
        $propertyLabel = DomainCatalog::PROPERTY_TYPES[$enquiry->propertyType] ?? $enquiry->propertyType;
        $enquiryTypeLabel = DomainCatalog::ENQUIRY_TYPES[$enquiry->enquiryType] ?? $enquiry->enquiryType;
        $serviceLabel = $this->resolveServiceLabel($enquiry->serviceSlug);
        $submittedFormatted = $this->formatSubmissionTimestamp($enquiry->consentAcceptedAt, $appConfig->timezone);

        $referenceCode = $this->cleanHeaderText($enquiry->referenceCode);
        $fullName = Sanitizer::cleanSingleLine($enquiry->fullName);
        $email = Sanitizer::cleanSingleLine($enquiry->email);
        $phone = Sanitizer::cleanSingleLine($enquiry->phone);
        $location = Sanitizer::cleanSingleLine($enquiry->location);
        $messageText = Sanitizer::cleanMultiLine($enquiry->message);

        $subjectRaw = sprintf(
            '[DGM Enquiry] %s — %s (%s)',
            $referenceCode,
            $this->cleanHeaderText($enquiryTypeLabel),
            $this->cleanHeaderText($serviceLabel)
        );
        $subject = mb_substr($subjectRaw, 0, 180, 'UTF-8');

        $html = $this->renderHtml(
            referenceCode: $referenceCode,
            fullName: $fullName,
            email: $email,
            phone: $phone,
            propertyLabel: $propertyLabel,
            enquiryTypeLabel: $enquiryTypeLabel,
            serviceLabel: $serviceLabel,
            location: $location,
            messageText: $messageText,
            submittedFormatted: $submittedFormatted,
        );

        $text = $this->renderPlainText(
            referenceCode: $referenceCode,
            fullName: $fullName,
            email: $email,
            phone: $phone,
            propertyLabel: $propertyLabel,
            enquiryTypeLabel: $enquiryTypeLabel,
            serviceLabel: $serviceLabel,
            location: $location,
            messageText: $messageText,
            submittedFormatted: $submittedFormatted,
        );

        return [
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ];
    }

    private function resolveServiceLabel(string $serviceSlug): string
    {
        if ($serviceSlug === DomainCatalog::GENERAL_ENQUIRY_OPTION['slug']) {
            return DomainCatalog::GENERAL_ENQUIRY_OPTION['name'];
        }

        return DomainCatalog::APPROVED_SERVICES[$serviceSlug] ?? $serviceSlug;
    }

    private function formatSubmissionTimestamp(string $utcTimestamp, string $targetTimezone): string
    {
        try {
            $utc = new DateTimeZone('UTC');
            $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $utcTimestamp, $utc);
            if ($parsed === false) {
                $parsed = new DateTimeImmutable($utcTimestamp, $utc);
            }

            $tz = new DateTimeZone($targetTimezone !== '' ? $targetTimezone : 'UTC');
            $local = $parsed->setTimezone($tz);

            return sprintf('%s (%s)', $local->format('d M Y, h:i A T'), $tz->getName());
        } catch (Throwable) {
            return $utcTimestamp . ' UTC';
        }
    }

    private function cleanHeaderText(string $value): string
    {
        $stripped = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        return preg_replace('/\s+/u', ' ', trim($stripped)) ?? '';
    }

    private function renderHtml(
        string $referenceCode,
        string $fullName,
        string $email,
        string $phone,
        string $propertyLabel,
        string $enquiryTypeLabel,
        string $serviceLabel,
        string $location,
        string $messageText,
        string $submittedFormatted,
    ): string {
        $esc = static fn (string $v): string => Sanitizer::escapeHtml($v);

        $phoneRow = $phone !== ''
            ? sprintf(
                '<tr><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;font-weight:600;width:36%%;">Phone</td><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;">%s</td></tr>',
                $esc($phone)
            )
            : '';

        $messageHtml = nl2br($esc($messageText), false);

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>New Website Enquiry — {$esc($referenceCode)}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f6f9;font-family:'Nunito',Arial,'Helvetica Neue',Helvetica,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f4f6f9;padding:24px 12px;">
  <tr>
    <td align="center">
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:640px;background-color:#ffffff;border:1px solid #cbd5e1;border-radius:8px;overflow:hidden;">
        <tr>
          <td style="background-color:#0b1f3a;padding:22px 24px;border-bottom:4px solid #c9a227;">
            <div style="font-size:12px;letter-spacing:1.2px;text-transform:uppercase;color:#e2c66d;font-weight:700;">DGM Facility Services</div>
            <h1 style="margin:6px 0 0;font-size:20px;line-height:1.3;color:#ffffff;font-weight:700;">New Website Enquiry Notification</h1>
          </td>
        </tr>
        <tr>
          <td style="padding:20px 24px 8px;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;">
              <tr>
                <td style="padding:12px 14px;">
                  <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.8px;color:#475569;font-weight:700;">Enquiry Reference</div>
                  <div style="margin-top:4px;font-size:18px;font-weight:700;color:#0b1f3a;">{$esc($referenceCode)}</div>
                </td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td style="padding:12px 24px;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid #e2e8f0;border-radius:6px;border-collapse:collapse;">
              <tr>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;font-weight:600;width:36%;">Full Name</td>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;">{$esc($fullName)}</td>
              </tr>
              <tr>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;font-weight:600;">Email Address</td>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;"><a href="mailto:{$esc($email)}" style="color:#0b1f3a;text-decoration:underline;">{$esc($email)}</a></td>
              </tr>
              {$phoneRow}
              <tr>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;font-weight:600;">Property Type</td>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;">{$esc($propertyLabel)}</td>
              </tr>
              <tr>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;font-weight:600;">Enquiry Type</td>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;">{$esc($enquiryTypeLabel)}</td>
              </tr>
              <tr>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;font-weight:600;">Requested Service</td>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;">{$esc($serviceLabel)}</td>
              </tr>
              <tr>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;font-weight:600;">Location</td>
                <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;">{$esc($location)}</td>
              </tr>
              <tr>
                <td style="padding:10px 14px;color:#475569;font-size:13px;font-weight:600;">Submitted At</td>
                <td style="padding:10px 14px;color:#0f172a;font-size:14px;">{$esc($submittedFormatted)}</td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td style="padding:8px 24px 20px;">
            <div style="font-size:12px;text-transform:uppercase;letter-spacing:0.8px;color:#475569;font-weight:700;margin-bottom:8px;">Customer Message</div>
            <div style="padding:14px 16px;background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;line-height:1.6;color:#0f172a;">{$messageHtml}</div>
          </td>
        </tr>
        <tr>
          <td style="padding:14px 24px;background-color:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;line-height:1.5;color:#64748b;">
            Internal company notification generated for a stored DGM Facility Services website enquiry. Reply directly to respond to the customer.
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
HTML;
    }

    private function renderPlainText(
        string $referenceCode,
        string $fullName,
        string $email,
        string $phone,
        string $propertyLabel,
        string $enquiryTypeLabel,
        string $serviceLabel,
        string $location,
        string $messageText,
        string $submittedFormatted,
    ): string {
        $lines = [
            'DGM FACILITY SERVICES — NEW WEBSITE ENQUIRY',
            '====================================================',
            'Reference Code   : ' . $referenceCode,
            'Full Name        : ' . $fullName,
            'Email            : ' . $email,
        ];

        if ($phone !== '') {
            $lines[] = 'Phone            : ' . $phone;
        }

        $lines = array_merge($lines, [
            'Property Type    : ' . $propertyLabel,
            'Enquiry Type     : ' . $enquiryTypeLabel,
            'Requested Service: ' . $serviceLabel,
            'Location         : ' . $location,
            'Submitted At     : ' . $submittedFormatted,
            '',
            'Message:',
            '----------------------------------------------------',
            $messageText,
            '----------------------------------------------------',
            'Internal company notification. Reply directly to contact the customer.',
        ]);

        return implode("\n", $lines);
    }
}
