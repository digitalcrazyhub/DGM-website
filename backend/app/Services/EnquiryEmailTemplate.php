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

    /**
     * Build subject, responsive HTML body, and plain-text alternative for the customer confirmation email.
     *
     * @return array{subject: string, html: string, text: string}
     */
    public function buildCustomerConfirmation(Enquiry $enquiry, AppConfig $appConfig): array
    {
        $propertyLabel = DomainCatalog::PROPERTY_TYPES[$enquiry->propertyType] ?? $enquiry->propertyType;
        $serviceLabel = $enquiry->serviceSlug === DomainCatalog::GENERAL_ENQUIRY_OPTION['slug']
            ? 'AMC'
            : (DomainCatalog::APPROVED_SERVICES[$enquiry->serviceSlug] ?? $enquiry->serviceSlug);
        $submittedFormatted = $this->formatSubmissionTimestamp($enquiry->consentAcceptedAt, $appConfig->timezone);

        $referenceCode = $this->cleanHeaderText($enquiry->referenceCode);
        $fullName = Sanitizer::cleanSingleLine($enquiry->fullName);
        $location = Sanitizer::cleanSingleLine($enquiry->location);
        $messageText = Sanitizer::cleanMultiLine($enquiry->message);

        $subject = mb_substr(
            sprintf('Thank You for Contacting DGM Facility Services — %s', $referenceCode),
            0,
            180,
            'UTF-8'
        );

        $esc = static fn (string $v): string => Sanitizer::escapeHtml($v);
        $messageHtml = $messageText !== ''
            ? nl2br($esc($messageText), false)
            : '<span style="color:#94a3b8;font-style:italic;">No message provided.</span>';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Enquiry Received — {$esc($referenceCode)}</title>
</head>
<body style="margin:0;padding:0;background-color:#eef1f5;font-family:'Poppins',Arial,'Helvetica Neue',Helvetica,sans-serif;color:#1e293b;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#eef1f5;padding:32px 12px;">
  <tr>
    <td align="center">
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:#ffffff;">
        <tr>
          <td style="background-color:#0b7aff;background-image:linear-gradient(135deg,#0066ff 0%,#0b7aff 52%,#1d8cff 100%);padding:24px 36px 48px;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
              <tr>
                <td align="right" style="padding-bottom:28px;">
                  <span style="font-size:20px;font-weight:700;letter-spacing:-0.4px;color:#ffffff;">DGM<sup style="font-size:10px;color:#f2c34b;">&#9679;</sup></span>
                </td>
              </tr>
              <tr>
                <td align="center" style="padding:10px 0 18px;">
                  <h1 style="margin:0;font-size:24px;line-height:1.3;letter-spacing:0.6px;text-transform:uppercase;color:#ffffff;font-weight:700;">THANK YOU FOR<br>CONTACTING US!</h1>
                </td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td style="padding:36px 40px 10px;">
            <h2 style="margin:0 0 16px;font-size:17px;line-height:1.4;color:#0f172a;font-weight:700;">Hello {$esc($fullName)},</h2>
            <p style="margin:0 0 16px;font-size:14px;line-height:1.65;color:#475569;">
              Thank you for reaching out to DGM Facility Services. We have received your property maintenance enquiry and our team will review it and get back to you shortly.
            </p>
            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#0f172a;font-weight:600;">Summary of your enquiry:</p>
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;">
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Reference Number:</strong> {$esc($referenceCode)}</td>
              </tr>
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Requested Service:</strong> {$esc($serviceLabel)}</td>
              </tr>
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Property Type:</strong> {$esc($propertyLabel)}</td>
              </tr>
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Location:</strong> {$esc($location)}</td>
              </tr>
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Submitted At:</strong> {$esc($submittedFormatted)}</td>
              </tr>
              <tr>
                <td style="padding:8px 0 4px;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Message:</strong> {$messageHtml}</td>
              </tr>
            </table>
            <p style="margin:0 0 26px;font-size:13px;line-height:1.6;color:#64748b;">
              Need to add any extra details? Simply reply to this email and quote your reference number.
            </p>
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
              <tr>
                <td align="center" style="padding:0 0 28px;">
                  <a href="https://dgmfacilityservices.com" style="display:inline-block;padding:12px 34px;background-color:#0b7aff;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;border-radius:999px;">Visit Our Website</a>
                </td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td style="padding:20px 40px 28px;border-top:1px solid #eef1f5;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
              <tr>
                <td valign="top" style="font-size:12px;line-height:1.6;color:#94a3b8;">
                  Regards, DGM Facility Services<br>
                  Hasthinapuram, Chennai
                </td>
                <td valign="top" align="right" style="font-size:12px;line-height:1.6;color:#94a3b8;">
                  <a href="https://dgmfacilityservices.com" style="color:#94a3b8;text-decoration:none;">dgmfacilityservices.com</a><br>
                  <a href="mailto:dgmfacilityservices@gmail.com" style="color:#94a3b8;text-decoration:none;">dgmfacilityservices@gmail.com</a>
                </td>
              </tr>
              <tr>
                <td colspan="2" style="padding-top:18px;font-size:11px;line-height:1.5;color:#cbd5e1;">
                  This is an automated confirmation for your enquiry submitted on DGM Facility Services.
                </td>
              </tr>
            </table>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
HTML;

        $text = implode("\n", [
            'DGM FACILITY SERVICES — ENQUIRY RECEIVED',
            '====================================================',
            'Hello ' . $fullName . ',',
            '',
            'Thank you for contacting DGM Facility Services. We have received your enquiry and our team will review it shortly.',
            '',
            'Reference Number : ' . $referenceCode,
            'Requested Service: ' . $serviceLabel,
            'Property Type    : ' . $propertyLabel,
            'Location         : ' . $location,
            'Submitted At     : ' . $submittedFormatted,
            '',
            'Your Message:',
            '----------------------------------------------------',
            $messageText !== '' ? $messageText : 'No message provided.',
            '----------------------------------------------------',
            'If you need to add details, reply to this email or write to dgmfacilityservices@gmail.com.',
            'DGM Facility Services — Hasthinapuram, Chennai, Tamil Nadu',
        ]);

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
                '<tr><td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Phone:</strong> %s</td></tr>',
                $esc($phone)
            )
            : '';

        $messageHtml = $messageText !== ''
            ? nl2br($esc($messageText), false)
            : '<span style="color:#94a3b8;font-style:italic;">No message provided.</span>';

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>New Website Enquiry — {$esc($referenceCode)}</title>
</head>
<body style="margin:0;padding:0;background-color:#eef1f5;font-family:'Poppins',Arial,'Helvetica Neue',Helvetica,sans-serif;color:#1e293b;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#eef1f5;padding:32px 12px;">
  <tr>
    <td align="center">
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:#ffffff;">
        <tr>
          <td style="background-color:#0b7aff;background-image:linear-gradient(135deg,#0066ff 0%,#0b7aff 52%,#1d8cff 100%);padding:24px 36px 48px;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
              <tr>
                <td align="right" style="padding-bottom:28px;">
                  <span style="font-size:20px;font-weight:700;letter-spacing:-0.4px;color:#ffffff;">DGM<sup style="font-size:10px;color:#f2c34b;">&#9679;</sup></span>
                </td>
              </tr>
              <tr>
                <td align="center" style="padding:10px 0 18px;">
                  <h1 style="margin:0;font-size:24px;line-height:1.3;letter-spacing:0.6px;text-transform:uppercase;color:#ffffff;font-weight:700;">NEW ENQUIRY<br>RECEIVED!</h1>
                </td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td style="padding:36px 40px 10px;">
            <h2 style="margin:0 0 16px;font-size:17px;line-height:1.4;color:#0f172a;font-weight:700;">New Lead Notification — {$esc($referenceCode)}</h2>
            <p style="margin:0 0 16px;font-size:14px;line-height:1.65;color:#475569;">
              A new property maintenance enquiry has been submitted through the DGM Facility Services website and saved to your database.
            </p>
            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#0f172a;font-weight:600;">Enquiry details:</p>
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;">
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Full Name:</strong> {$esc($fullName)}</td>
              </tr>
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Email Address:</strong> <a href="mailto:{$esc($email)}" style="color:#0b7aff;text-decoration:underline;">{$esc($email)}</a></td>
              </tr>
              {$phoneRow}
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Property Type:</strong> {$esc($propertyLabel)}</td>
              </tr>
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Enquiry Type:</strong> {$esc($enquiryTypeLabel)}</td>
              </tr>
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Requested Service:</strong> {$esc($serviceLabel)}</td>
              </tr>
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Location:</strong> {$esc($location)}</td>
              </tr>
              <tr>
                <td style="padding:4px 0;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Submitted At:</strong> {$esc($submittedFormatted)}</td>
              </tr>
              <tr>
                <td style="padding:8px 0 4px;font-size:13px;line-height:1.6;color:#475569;">&#8226;&nbsp;<strong style="color:#0f172a;">Message:</strong> {$messageHtml}</td>
              </tr>
            </table>
            <p style="margin:0 0 26px;font-size:13px;line-height:1.6;color:#64748b;">
              Click below to reply directly to the customer with their reference number.
            </p>
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
              <tr>
                <td align="center" style="padding:0 0 28px;">
                  <a href="mailto:{$esc($email)}?subject=Re:%20{$esc($referenceCode)}" style="display:inline-block;padding:12px 34px;background-color:#0b7aff;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;border-radius:999px;">Reply to Customer</a>
                </td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td style="padding:20px 40px 28px;border-top:1px solid #eef1f5;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
              <tr>
                <td valign="top" style="font-size:12px;line-height:1.6;color:#94a3b8;">
                  DGM Facility Services<br>
                  Hasthinapuram, Chennai
                </td>
                <td valign="top" align="right" style="font-size:12px;line-height:1.6;color:#94a3b8;">
                  <a href="https://dgmfacilityservices.com" style="color:#94a3b8;text-decoration:none;">dgmfacilityservices.com</a><br>
                  <a href="mailto:dgmfacilityservices@gmail.com" style="color:#94a3b8;text-decoration:none;">dgmfacilityservices@gmail.com</a>
                </td>
              </tr>
              <tr>
                <td colspan="2" style="padding-top:18px;font-size:11px;line-height:1.5;color:#cbd5e1;">
                  Internal company notification generated for a stored website enquiry. Reply directly to respond to the customer.
                </td>
              </tr>
            </table>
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

        $messageBody = $messageText !== '' ? $messageText : 'No message provided.';

        $lines = array_merge($lines, [
            'Property Type    : ' . $propertyLabel,
            'Enquiry Type     : ' . $enquiryTypeLabel,
            'Requested Service: ' . $serviceLabel,
            'Location         : ' . $location,
            'Submitted At     : ' . $submittedFormatted,
            '',
            'Message:',
            '----------------------------------------------------',
            $messageBody,
            '----------------------------------------------------',
            'Internal company notification. Reply directly to contact the customer.',
        ]);

        return implode("\n", $lines);
    }
}
