<?php declare(strict_types=1);

namespace App\Utils;

use Throwable;

final class InternalErrorResponder
{
    public static function respond(Throwable $exception, string $context): Response
    {
        $backendRoot = dirname(__DIR__, 2);
        $logger = new Logger($backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs');
        $logger->error($context, [
            'exception' => $exception::class,
            'exception_message' => $exception->getMessage(),
        ]);

        return Response::error('SERVER_ERROR', 'An internal server error occurred.', 500);
    }
}
