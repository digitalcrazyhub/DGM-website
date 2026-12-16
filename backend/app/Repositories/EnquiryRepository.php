<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Models\Enquiry;
use PDO;
use Throwable;

/**
 * Parameterized PDO repository for `enquiries`, `services`, and `enquiry_status_history`.
 */
final class EnquiryRepository
{
    public function __construct(
        private readonly DatabaseConfig $databaseConfig,
        private readonly ?PDO $pdo = null,
    ) {
    }

    public function connection(): PDO
    {
        return $this->pdo ?? ConnectionFactory::getConnection($this->databaseConfig);
    }

    public function findByIdForMail(int $id): ?Enquiry
    {
        $stmt = $this->connection()->prepare(
            'SELECT e.*, s.`slug` AS `service_slug`
             FROM `enquiries` e
             LEFT JOIN `services` s ON s.`id` = e.`service_id`
             WHERE e.`id` = :id LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return new Enquiry(
            id: (int) $row['id'],
            referenceCode: (string) $row['reference_code'],
            fullName: (string) $row['full_name'],
            email: (string) $row['email'],
            phone: (string) $row['phone'],
            phoneDigits: (string) $row['phone_digits'],
            propertyType: (string) $row['property_type'],
            enquiryType: (string) $row['enquiry_type'],
            serviceId: $row['service_id'] !== null ? (int) $row['service_id'] : null,
            serviceSlug: $row['service_slug'] !== null ? (string) $row['service_slug'] : 'general-enquiry',
            location: (string) $row['location'],
            message: (string) $row['message'],
            enquirySource: (string) $row['enquiry_source'],
            consentAccepted: ((int) $row['consent_accepted']) === 1,
            consentAcceptedAt: (string) $row['consent_accepted_at'],
            privacyPolicyVersion: (string) $row['privacy_policy_version'],
            submissionFingerprint: (string) $row['submission_fingerprint'],
            ipAddress: $row['ip_address'] !== null ? (string) $row['ip_address'] : null,
            status: (string) $row['status'],
        );
    }

    public function findActiveServiceIdBySlug(string $slug): ?int
    {
        $stmt = $this->connection()->prepare(
            'SELECT `id` FROM `services` WHERE `slug` = :slug AND `is_active` = 1 LIMIT 1'
        );
        $stmt->bindValue(':slug', $slug, PDO::PARAM_STR);
        $stmt->execute();

        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    public function referenceCodeExists(string $referenceCode): bool
    {
        $stmt = $this->connection()->prepare(
            'SELECT 1 FROM `enquiries` WHERE `reference_code` = :reference_code LIMIT 1'
        );
        $stmt->bindValue(':reference_code', $referenceCode, PDO::PARAM_STR);
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    public function hasRecentFingerprint(string $fingerprint, int $windowSeconds): bool
    {
        $cutoffUtc = gmdate('Y-m-d H:i:s', time() - max(1, $windowSeconds));

        $stmt = $this->connection()->prepare(
            'SELECT 1 FROM `enquiries`
             WHERE `submission_fingerprint` = :fingerprint
               AND `created_at` >= :cutoff_utc
             LIMIT 1'
        );
        $stmt->bindValue(':fingerprint', $fingerprint, PDO::PARAM_STR);
        $stmt->bindValue(':cutoff_utc', $cutoffUtc, PDO::PARAM_STR);
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Acquire a per-fingerprint MySQL advisory lock to serialize concurrent identical submits
     * without adding schema migrations.
     */
    public function acquireFingerprintLock(string $fingerprint, int $timeoutSeconds = 3): bool
    {
        $lockName = 'dgm_fp_' . substr($fingerprint, 0, 32);
        $stmt = $this->connection()->prepare('SELECT GET_LOCK(:lock_name, :timeout)');
        $stmt->bindValue(':lock_name', $lockName, PDO::PARAM_STR);
        $stmt->bindValue(':timeout', max(0, $timeoutSeconds), PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn() === 1;
    }

    public function releaseFingerprintLock(string $fingerprint): void
    {
        $lockName = 'dgm_fp_' . substr($fingerprint, 0, 32);
        $stmt = $this->connection()->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $stmt->bindValue(':lock_name', $lockName, PDO::PARAM_STR);
        $stmt->execute();
    }

    /**
     * Persist an enquiry and its initial 'new' status history record atomically inside a PDO transaction.
     */
    public function insertWithInitialHistory(Enquiry $enquiry): Enquiry
    {
        $pdo = $this->connection();
        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $insertEnquiry = $pdo->prepare(
                'INSERT INTO `enquiries` (
                    `reference_code`,
                    `full_name`,
                    `email`,
                    `phone`,
                    `phone_digits`,
                    `property_type`,
                    `enquiry_type`,
                    `service_id`,
                    `location`,
                    `message`,
                    `enquiry_source`,
                    `consent_accepted`,
                    `consent_accepted_at`,
                    `privacy_policy_version`,
                    `submission_fingerprint`,
                    `ip_address`,
                    `status`
                ) VALUES (
                    :reference_code,
                    :full_name,
                    :email,
                    :phone,
                    :phone_digits,
                    :property_type,
                    :enquiry_type,
                    :service_id,
                    :location,
                    :message,
                    :enquiry_source,
                    :consent_accepted,
                    :consent_accepted_at,
                    :privacy_policy_version,
                    :submission_fingerprint,
                    :ip_address,
                    :status
                )'
            );

            $insertEnquiry->bindValue(':reference_code', $enquiry->referenceCode, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':full_name', $enquiry->fullName, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':email', $enquiry->email, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':phone', $enquiry->phone, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':phone_digits', $enquiry->phoneDigits, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':property_type', $enquiry->propertyType, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':enquiry_type', $enquiry->enquiryType, PDO::PARAM_STR);

            if ($enquiry->serviceId === null) {
                $insertEnquiry->bindValue(':service_id', null, PDO::PARAM_NULL);
            } else {
                $insertEnquiry->bindValue(':service_id', $enquiry->serviceId, PDO::PARAM_INT);
            }

            $insertEnquiry->bindValue(':location', $enquiry->location, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':message', $enquiry->message, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':enquiry_source', $enquiry->enquirySource, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':consent_accepted', $enquiry->consentAccepted ? 1 : 0, PDO::PARAM_INT);
            $insertEnquiry->bindValue(':consent_accepted_at', $enquiry->consentAcceptedAt, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':privacy_policy_version', $enquiry->privacyPolicyVersion, PDO::PARAM_STR);
            $insertEnquiry->bindValue(':submission_fingerprint', $enquiry->submissionFingerprint, PDO::PARAM_STR);

            if ($enquiry->ipAddress === null) {
                $insertEnquiry->bindValue(':ip_address', null, PDO::PARAM_NULL);
            } else {
                $insertEnquiry->bindValue(':ip_address', $enquiry->ipAddress, PDO::PARAM_STR);
            }

            $insertEnquiry->bindValue(':status', $enquiry->status, PDO::PARAM_STR);
            $insertEnquiry->execute();

            $enquiryId = (int) $pdo->lastInsertId();

            $insertHistory = $pdo->prepare(
                'INSERT INTO `enquiry_status_history` (
                    `enquiry_id`,
                    `entry_type`,
                    `old_status`,
                    `new_status`,
                    `changed_by_admin_id`,
                    `remark`,
                    `follow_up_at`
                ) VALUES (
                    :enquiry_id,
                    :entry_type,
                    :old_status,
                    :new_status,
                    :changed_by_admin_id,
                    :remark,
                    :follow_up_at
                )'
            );

            $insertHistory->bindValue(':enquiry_id', $enquiryId, PDO::PARAM_INT);
            $insertHistory->bindValue(':entry_type', 'status_change', PDO::PARAM_STR);
            $insertHistory->bindValue(':old_status', null, PDO::PARAM_NULL);
            $insertHistory->bindValue(':new_status', $enquiry->status, PDO::PARAM_STR);
            $insertHistory->bindValue(':changed_by_admin_id', null, PDO::PARAM_NULL);
            $insertHistory->bindValue(':remark', 'Enquiry submitted via public contact form.', PDO::PARAM_STR);
            $insertHistory->bindValue(':follow_up_at', null, PDO::PARAM_NULL);
            $insertHistory->execute();

            if ($startedTransaction) {
                $pdo->commit();
            }

            return $enquiry->withId($enquiryId);
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function isEmailNotified(int $enquiryId): bool
    {
        $stmt = $this->connection()->prepare(
            'SELECT `email_notified_at` FROM `enquiries` WHERE `id` = :id LIMIT 1'
        );
        $stmt->bindValue(':id', $enquiryId, PDO::PARAM_INT);
        $stmt->execute();

        $value = $stmt->fetchColumn();
        return $value !== false && $value !== null;
    }

    public function updateMailDeliverySuccessIfPending(int $enquiryId, string $notifiedAtUtc): bool
    {
        $stmt = $this->connection()->prepare(
            'UPDATE `enquiries`
             SET `email_notified_at` = :notified_at,
                 `last_mail_error` = NULL
             WHERE `id` = :id
               AND `email_notified_at` IS NULL'
        );
        $stmt->bindValue(':notified_at', $notifiedAtUtc, PDO::PARAM_STR);
        $stmt->bindValue(':id', $enquiryId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    public function updateMailDeliveryFailureIfPending(int $enquiryId, string $errorSummary): bool
    {
        $boundedError = mb_substr(trim($errorSummary), 0, 500, 'UTF-8');

        $stmt = $this->connection()->prepare(
            'UPDATE `enquiries`
             SET `last_mail_error` = :error_summary
             WHERE `id` = :id
               AND `email_notified_at` IS NULL'
        );
        $stmt->bindValue(':error_summary', $boundedError, PDO::PARAM_STR);
        $stmt->bindValue(':id', $enquiryId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    public function acquireMailDeliveryLock(int $enquiryId, int $timeoutSeconds = 2): bool
    {
        $lockName = 'dgm_mail_' . $enquiryId;
        $stmt = $this->connection()->prepare('SELECT GET_LOCK(:lock_name, :timeout)');
        $stmt->bindValue(':lock_name', $lockName, PDO::PARAM_STR);
        $stmt->bindValue(':timeout', max(0, $timeoutSeconds), PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn() === 1;
    }

    public function releaseMailDeliveryLock(int $enquiryId): void
    {
        $lockName = 'dgm_mail_' . $enquiryId;
        $stmt = $this->connection()->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $stmt->bindValue(':lock_name', $lockName, PDO::PARAM_STR);
        $stmt->execute();
    }
}

