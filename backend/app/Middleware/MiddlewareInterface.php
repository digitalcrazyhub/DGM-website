<?php declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Request;
use App\Utils\Response;

/**
 * Contract for HTTP API middleware components.
 */
interface MiddlewareInterface
{
    /**
     * Handle an incoming request or delegate to the next middleware/handler.
     *
     * @param callable(Request): Response $next
     */
    public function handle(Request $request, callable $next): Response;
}
