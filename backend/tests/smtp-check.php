<?php declare(strict_types=1);

/**
 * DGM Facility Services — PHP 8.4 SMTP Configuration, Template & Delivery Runtime Check
 *
 * Execute on local Windows XAMPP once downloaded (runs isolated unit checks without live SMTP):
 *   C:\xampp\php\php.exe backend\tests\smtp-check.php
 */

$backendRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'backend';
require_once $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

use App\Config\AppConfig;
use App\Config\EnvLoader;
use App\Config\MailConfig;
use App\Models\Enquiry;
use App\Services\EnquiryEmailTemplate;
use App\Services\SmtpMailerService;
use App\Utils\Logger;

$failures = 0;
$assertTrue = static function (bool $condition, string $label) use (&$failures): void {
    if ($condition) {
        fwrite(STDOUT, "[PASS] {$label}\n");
    } else {
        $failures++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
};

$resetMailEnv = static function (): void {
    EnvLoader::resetLoadedCache();
    foreach ([
        'MAIL_ENABLED',
        'MAIL_HOST',
        'MAIL_PORT',
        'MAIL_ENCRYPTION',
        'MAIL_USERNAME',
        'MAIL_PASSWORD',
        'MAIL_FROM_ADDRESS',
        'MAIL_FROM_NAME',
        'MAIL_TO_ADDRESS',
        'MAIL_TO_NAME',
        'MAIL_TIMEOUT',
    ] as $key) {
        unset($_ENV[$key], $_SERVER[$key]);
    }
};

// 1. Fail-closed MailConfig behavior & credential redaction
$resetMailEnv();
$defaultCfg = MailConfig::fromEnv();
$assertTrue($defaultCfg->isEnabled() === false, 'Missing MAIL_ENABLED fails closed (false)');
$assertTrue($defaultCfg->isConfiguredAndEnabled() === false, 'Default MailConfig is not configured/enabled');

foreach (['false', '0', 'no', 'off', '', 'invalid'] as $badFlag) {
    $resetMailEnv();
    $_ENV['MAIL_ENABLED'] = $badFlag;
    $cfg = MailConfig::fromEnv();
    $assertTrue($cfg->isEnabled() === false, "MAIL_ENABLED='{$badFlag}' keeps mail disabled");
}

$resetMailEnv();
$_ENV['MAIL_ENABLED'] = 'true';
$_ENV['MAIL_HOST'] = 'smtp.example.com';
$_ENV['MAIL_PORT'] = '587';
$_ENV['MAIL_ENCRYPTION'] = 'none';
$_ENV['MAIL_USERNAME'] = 'smtp-user@example.com';
$_ENV['MAIL_PASSWORD'] = 'super-secret-smtp-pass';
$_ENV['MAIL_FROM_ADDRESS'] = 'noreply@example.com';
$_ENV['MAIL_TO_ADDRESS'] = 'dgmfacilityservices@gmail.com';
$noneEncCfg = MailConfig::fromEnv();
$assertTrue($noneEncCfg->isConfiguredAndEnabled() === false, 'Unencrypted MAIL_ENCRYPTION=none fails closed');

$_ENV['MAIL_ENCRYPTION'] = 'tls';
$validCfg = MailConfig::fromEnv();
$assertTrue($validCfg->isConfiguredAndEnabled() === true, 'Complete TLS MailConfig enables properly');
$debugText = print_r($validCfg, true);
$assertTrue(
    !str_contains($debugText, 'super-secret-smtp-pass') && !str_contains($debugText, 'smtp-user@example.com'),
    'MailConfig::__debugInfo() masks SMTP password and username'
);

// 2. Template escaping, UTF-8, header safety, timezone conversion, and zero sensitive data leakage
$appCfg = new AppConfig(
    name: 'DGM Facility Services',
    env: 'local',
    debug: false,
    timezone: 'Asia/Kolkata',
    url: 'http://dgm.local',
);
$enquiry = new Enquiry(
    id: 101,
    referenceCode: 'DGM-2026-AB12CD34',
    fullName: 'Ramesh <script>alert(1)</script> Nair',
    email: 'ramesh.nair@example.com',
    phone: '+91 98765 43210',
    phoneDigits: '919876543210',
    propertyType: 'commercial_building',
    enquiryType: 'maintenance_contract',
    serviceId: null,
    serviceSlug: 'general-enquiry',
    location: 'Ernakulam & Kochi — Block B',
    message: "Need quarterly HVAC + electrical inspection.\n<b>Urgent</b> follow-up please.",
    enquirySource: 'contact',
    consentAccepted: true,
    consentAcceptedAt: '2026-12-11 14:30:00',
    privacyPolicyVersion: 'v1.0',
    submissionFingerprint: str_repeat('a', 64),
    ipAddress: '203.0.113.45',
    status: 'new',
);

$template = new EnquiryEmailTemplate();
$rendered = $template->buildCompanyNotification($enquiry, $appCfg);

$assertTrue($rendered['subject'] === 'New Website Enquiry – DGM Facility Services', 'Subject matches approved admin notification subject');
$assertTrue(!str_contains($rendered['subject'], "\r") && !str_contains($rendered['subject'], "\n"), 'Subject contains zero CR/LF');
$assertTrue(str_contains($rendered['html'], '&lt;script&gt;alert(1)&lt;/script&gt;'), 'HTML escapes customer name XSS attempt');
$assertTrue(str_contains($rendered['html'], '&lt;b&gt;Urgent&lt;/b&gt;'), 'HTML escapes customer message markup');
$assertTrue(str_contains($rendered['html'], 'Asia/Kolkata') && str_contains($rendered['text'], 'Asia/Kolkata'), 'Timestamp formatted in configured timezone');
$assertTrue(str_contains($rendered['text'], 'DGM-2026-AB12CD34') && str_contains($rendered['text'], 'Maintenance Contract'), 'Plain-text body includes formatted enquiry fields');
$assertTrue(
    !str_contains($rendered['html'], '203.0.113.45')
        && !str_contains($rendered['html'], str_repeat('a', 64))
        && !str_contains($rendered['text'], '203.0.113.45'),
    'Template excludes IP address and HMAC fingerprint'
);

// 2b. Customer confirmation template escaping & exclusion of internal data
$customerRendered = $template->buildCustomerConfirmation($enquiry, $appCfg);
$assertTrue($customerRendered['subject'] === 'Your Enquiry Has Been Received – DGM Facility Services', 'Customer confirmation subject matches approved subject');
$assertTrue(str_contains($customerRendered['html'], '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Customer confirmation escapes XSS in name');
$assertTrue(
    !str_contains($customerRendered['html'], '203.0.113.45')
        && !str_contains($customerRendered['html'], str_repeat('a', 64)),
    'Customer confirmation excludes IP and HMAC fingerprint'
);

// 3. SmtpMailerService outcome handling (disabled, config error, temporary failure, auth error, success)
$tmpLogDir = __DIR__ . DIRECTORY_SEPARATOR . '.tmp-mail-log-' . bin2hex(random_bytes(4));
@mkdir($tmpLogDir, 0775, true);
$logger = new Logger($tmpLogDir);

$disabledMailer = new SmtpMailerService($defaultCfg, $appCfg, $template, $logger);
$disabledRes = $disabledMailer->sendEnquiryNotification($enquiry);
$assertTrue($disabledRes['status'] === SmtpMailerService::STATUS_DISABLED, 'Disabled MailConfig returns disabled status without invoking PHPMailer');

$invalidMailer = new SmtpMailerService($noneEncCfg, $appCfg, $template, $logger);
$invalidRes = $invalidMailer->sendEnquiryNotification($enquiry);
$assertTrue($invalidRes['status'] === SmtpMailerService::STATUS_CONFIGURATION_ERROR, 'Incomplete/unencrypted MailConfig returns configuration_error');

$fakeSuccessTransport = new class {
    public int $SMTPDebug = 0;
    public mixed $Debugoutput = null;
    public string $Host = '';
    public int $Port = 0;
    public bool $SMTPAuth = false;
    public string $Username = '';
    public string $Password = '';
    public string $SMTPSecure = '';
    public bool $SMTPAutoTLS = false;
    public int $Timeout = 0;
    /** @var array<string, mixed> */
    public array $SMTPOptions = [];
    public string $CharSet = '';
    public string $Encoding = '';
    public string $XMailer = '';
    public string $Sender = '';
    public string $Hostname = '';
    public string $Subject = '';
    public string $Body = '';
    public string $AltBody = '';
    public string $ErrorInfo = '';
    public bool $usedSmtp = false;
    public bool $usedHtml = false;
    /** @var array<string, string> */
    public array $capturedReplyTo = [];

    public function isSMTP(): void
    {
        $this->usedSmtp = true;
    }

    public function setFrom(string $address, string $name = ''): void
    {
    }

    public function addAddress(string $address, string $name = ''): void
    {
    }

    public function addReplyTo(string $address, string $name = ''): void
    {
        $this->capturedReplyTo = ['address' => $address, 'name' => $name];
    }

    public function isHTML(bool $isHtml = true): void
    {
        $this->usedHtml = $isHtml;
    }

    public function send(): bool
    {
        return true;
    }
};

$successMailer = new SmtpMailerService(
    $validCfg,
    $appCfg,
    $template,
    $logger,
    static fn (): object => $fakeSuccessTransport
);
$successRes = $successMailer->sendEnquiryNotification($enquiry);
$assertTrue($successRes['status'] === SmtpMailerService::STATUS_SENT && $successRes['notified_at_utc'] !== null, 'Authenticated SMTP transport sends and returns UTC timestamp');
$assertTrue($fakeSuccessTransport->usedSmtp === true && $fakeSuccessTransport->SMTPAuth === true, 'Transport strictly enforces isSMTP() + SMTPAuth');
$assertTrue($fakeSuccessTransport->SMTPSecure === 'tls' && ($fakeSuccessTransport->SMTPOptions['ssl']['verify_peer'] ?? false) === true, 'Transport enforces TLS + peer verification');
$assertTrue(($fakeSuccessTransport->capturedReplyTo['address'] ?? '') === 'ramesh.nair@example.com', 'Reply-To points to customer email');

$authFailMailer = new SmtpMailerService(
    $validCfg,
    $appCfg,
    $template,
    $logger,
    static fn (): object => new #[\AllowDynamicProperties] class {
        public function __call(string $name, array $args): mixed
        {
            if ($name === 'send') {
                throw new RuntimeException('SMTP Error: Could not authenticate using password super-secret-smtp-pass.');
            }
            return true;
        }
    }
);
$authFailRes = $authFailMailer->sendEnquiryNotification($enquiry);
$assertTrue($authFailRes['status'] === SmtpMailerService::STATUS_CONFIGURATION_ERROR, 'Auth exception classifies as configuration_error');
$assertTrue(
    is_string($authFailRes['error_summary']) && !str_contains($authFailRes['error_summary'], 'super-secret-smtp-pass'),
    'Sanitized failure summary strips SMTP password'
);

$tempFailMailer = new SmtpMailerService(
    $validCfg,
    $appCfg,
    $template,
    $logger,
    static fn (): object => new #[\AllowDynamicProperties] class {
        public function __call(string $name, array $args): mixed
        {
            if ($name === 'send') {
                throw new RuntimeException('SMTP connect() failed: Connection timed out.');
            }
            return true;
        }
    }
);
$tempFailRes = $tempFailMailer->sendEnquiryNotification($enquiry);
$assertTrue($tempFailRes['status'] === SmtpMailerService::STATUS_TEMPORARY_FAILURE, 'Connection timeout classifies as temporary_failure');

$mailLogContents = @file_get_contents($tmpLogDir . DIRECTORY_SEPARATOR . 'mail.log') ?: '';
$assertTrue(
    !str_contains($mailLogContents, 'super-secret-smtp-pass')
        && !str_contains($mailLogContents, 'Need quarterly HVAC'),
    'Private mail.log contains zero SMTP credentials and zero customer message bodies'
);

// Cleanup temp log directory & env
@unlink($tmpLogDir . DIRECTORY_SEPARATOR . 'mail.log');
@rmdir($tmpLogDir);
$resetMailEnv();

if ($failures > 0) {
    fwrite(STDERR, "\nTotal failures: {$failures}\n");
    exit(1);
}

fwrite(STDOUT, "\nAll PHP 8.4 SMTP configuration, template & delivery checks passed cleanly.\n");
exit(0);
