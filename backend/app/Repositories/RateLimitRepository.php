<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Config\SecurityConfig;
use PDO;
use RuntimeException;
use Throwable;

/**
 * MySQL-backed fixed-window rate limiter using the `rate_limits` table.
 *
 * Strategy & Privacy:
 * - Fixed window counter with cooldown blocking stored per HMAC-SHA256 hashed scope_key.
 * - Raw client IP addresses are never stored in `rate_limits.scope_key`.
 * - Atomic concurrency safety on a single MySQL database uses `INSERT IGNORE` + `SELECT ... FOR UPDATE`
 *   inside an InnoDB transaction.
 * - Designed strictly for single-database host throttling; distributed multi-IP botnet mitigation
 *   belongs at the upstream CDN/WAF layer.
 */
final class RateLimitRepository
{
    public function __construct(
        private readonly DatabaseConfig $databaseConfig,
        private readonly SecurityConfig $securityConfig,
    ) {
    }

    /**
     * Consume one attempt slot inside the active window and return rate-limit outcome.
     *
     * @return array{allowed: bool, retry_after: int, remaining: int}
     */
    public function consume(string $bucket, string $identifier, int $maxAttempts, int $windowSeconds): array
    {
        $scopeKey = $this->computeScopeKey($bucket, $identifier);
        $max = max(1, $maxAttempts);
        $window = max(60, $windowSeconds);
        $now = time();
        $nowUtc = gmdate('Y-m-d H:i:s', $now);

        $pdo = ConnectionFactory::getConnection($this->databaseConfig);
        $pdo->beginTransaction();

        try {
            $seedStmt = $pdo->prepare(
                'INSERT IGNORE INTO `rate_limits` (`scope_key`, `attempts`, `window_started_at`, `blocked_until`)
                 VALUES (:scope_key, 0, :window_started_at, NULL)'
            );
            $seedStmt->bindValue(':scope_key', $scopeKey, PDO::PARAM_STR);
            $seedStmt->bindValue(':window_started_at', $nowUtc, PDO::PARAM_STR);
            $seedStmt->execute();

            $lockStmt = $pdo->prepare(
                'SELECT `id`, `attempts`, `window_started_at`, `blocked_until`
                 FROM `rate_limits`
                 WHERE `scope_key` = :scope_key
                 LIMIT 1
                 FOR UPDATE'
            );
            $lockStmt->bindValue(':scope_key', $scopeKey, PDO::PARAM_STR);
            $lockStmt->execute();

            /** @var array{id: int|string, attempts: int|string, window_started_at: string, blocked_until: string|null}|false $row */
            $row = $lockStmt->fetch();
            if ($row === false) {
                $pdo->rollBack();
                throw new RuntimeException('Unable to lock rate-limit bucket.');
            }

            $id = (int) $row['id'];
            $attempts = (int) $row['attempts'];
            $windowStartTs = $this->parseUtcTimestamp((string) $row['window_started_at'], $now);
            $blockedUntilTs = $row['blocked_until'] !== null
                ? $this->parseUtcTimestamp((string) $row['blocked_until'], 0)
                : null;

            if ($blockedUntilTs !== null && $blockedUntilTs > $now) {
                $pdo->commit();
                return [
                    'allowed' => false,
                    'retry_after' => max(1, $blockedUntilTs - $now),
                    'remaining' => 0,
                ];
            }

            // Start fresh fixed window when empty or expired
            if ($attempts === 0 || ($windowStartTs + $window) <= $now) {
                $resetStmt = $pdo->prepare(
                    'UPDATE `rate_limits`
                     SET `attempts` = 1, `window_started_at` = :window_started_at, `blocked_until` = NULL
                     WHERE `id` = :id'
                );
                $resetStmt->bindValue(':window_started_at', $nowUtc, PDO::PARAM_STR);
                $resetStmt->bindValue(':id', $id, PDO::PARAM_INT);
                $resetStmt->execute();

                $pdo->commit();
                $this->maybePruneStaleRows($pdo, $window);

                return [
                    'allowed' => true,
                    'retry_after' => 0,
                    'remaining' => max(0, $max - 1),
                ];
            }

            $nextAttempts = min(65535, $attempts + 1);
            if ($nextAttempts > $max) {
                $blockUntilTs = max($now + 1, $windowStartTs + $window);
                $blockUntilUtc = gmdate('Y-m-d H:i:s', $blockUntilTs);

                $blockStmt = $pdo->prepare(
                    'UPDATE `rate_limits`
                     SET `attempts` = :attempts, `blocked_until` = :blocked_until
                     WHERE `id` = :id'
                );
                $blockStmt->bindValue(':attempts', $nextAttempts, PDO::PARAM_INT);
                $blockStmt->bindValue(':blocked_until', $blockUntilUtc, PDO::PARAM_STR);
                $blockStmt->bindValue(':id', $id, PDO::PARAM_INT);
                $blockStmt->execute();

                $pdo->commit();
                return [
                    'allowed' => false,
                    'retry_after' => max(1, $blockUntilTs - $now),
                    'remaining' => 0,
                ];
            }

            $incStmt = $pdo->prepare(
                'UPDATE `rate_limits` SET `attempts` = :attempts WHERE `id` = :id'
            );
            $incStmt->bindValue(':attempts', $nextAttempts, PDO::PARAM_INT);
            $incStmt->bindValue(':id', $id, PDO::PARAM_INT);
            $incStmt->execute();

            $pdo->commit();
            return [
                'allowed' => true,
                'retry_after' => 0,
                'remaining' => max(0, $max - $nextAttempts),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function resetBucket(string $bucket, string $identifier): void
    {
        $scopeKey = $this->computeScopeKey($bucket, $identifier);
        $pdo = ConnectionFactory::getConnection($this->databaseConfig);
        $stmt = $pdo->prepare('DELETE FROM `rate_limits` WHERE `scope_key` = :scope_key LIMIT 1');
        $stmt->bindValue(':scope_key', $scopeKey, PDO::PARAM_STR);
        $stmt->execute();
    }

    public function computeScopeKey(string $bucket, string $identifier): string
    {
        if ($this->securityConfig->appKey === '') {
            throw new RuntimeException('Application HMAC key (APP_KEY) is not configured.');
        }

        return hash_hmac('sha256', 'rl:' . $bucket . ':' . $identifier, $this->securityConfig->appKey);
    }

    private function parseUtcTimestamp(string $utcDateTime, int $fallback): int
    {
        $ts = strtotime($utcDateTime . ' UTC');
        return $ts !== false ? $ts : $fallback;
    }

    private function maybePruneStaleRows(PDO $pdo, int $windowSeconds): void
    {
        try {
            if (random_int(1, 100) !== 1) {
                return;
            }

            $cutoffUtc = gmdate('Y-m-d H:i:s', time() - max(86400, $windowSeconds * 4));
            $nowUtc = gmdate('Y-m-d H:i:s');

            $pruneStmt = $pdo->prepare(
                'DELETE FROM `rate_limits`
                 WHERE `window_started_at` < :cutoff_utc
                   AND (`blocked_until` IS NULL OR `blocked_until` < :now_utc)
                 LIMIT 100'
            );
            $pruneStmt->bindValue(':cutoff_utc', $cutoffUtc, PDO::PARAM_STR);
            $pruneStmt->bindValue(':now_utc', $nowUtc, PDO::PARAM_STR);
            $pruneStmt->execute();
        } catch (Throwable) {
            // Non-critical housekeeping never fails the main API request
        }
    }
}
