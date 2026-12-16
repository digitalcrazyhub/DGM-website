<?php declare(strict_types=1);

namespace App\Utils;

use App\Config\DatabaseConfig;
use App\Repositories\ConnectionFactory;
use PDO;
use Throwable;

final class TransactionRunner
{
    /** @template TResult @param callable(PDO): TResult $callback @return TResult */
    public static function run(DatabaseConfig $config, callable $callback, ?PDO $pdo = null): mixed
    {
        $pdo = $pdo ?? ConnectionFactory::getConnection($config);
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $result = $callback($pdo);
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return $result;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
