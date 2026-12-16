<?php declare(strict_types=1);

namespace App\Routes;

use App\Middleware\MiddlewareInterface;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Dependency-free HTTP API router with explicit route matching,
 * middleware pipeline execution, and strict JSON 404/405 handling.
 */
final class Router
{
    /** @var list<MiddlewareInterface> */
    private array $globalMiddleware = [];

    /**
     * @var list<array{
     *   method: string,
     *   path: string,
     *   handler: callable(Request): Response,
     *   middleware: list<MiddlewareInterface>
     * }>
     */
    private array $routes = [];

    public function addGlobalMiddleware(MiddlewareInterface $middleware): void
    {
        $this->globalMiddleware[] = $middleware;
    }

    /**
     * @param callable(Request): Response $handler
     * @param list<MiddlewareInterface> $middleware
     */
    public function addRoute(string $method, string $path, callable $handler, array $middleware = []): void
    {
        $normalizedMethod = strtoupper(trim($method));
        $normalizedPath = $path === '/' ? '/' : '/' . ltrim($path, '/');

        $this->routes[] = [
            'method' => $normalizedMethod,
            'path' => $normalizedPath,
            'handler' => $handler,
            'middleware' => array_values($middleware),
        ];
    }

    /**
     * @param callable(Request): Response $handler
     * @param list<MiddlewareInterface> $middleware
     */
    public function get(string $path, callable $handler, array $middleware = []): void
    {
        $this->addRoute('GET', $path, $handler, $middleware);
    }

    /**
     * @param callable(Request): Response $handler
     * @param list<MiddlewareInterface> $middleware
     */
    public function post(string $path, callable $handler, array $middleware = []): void
    {
        $this->addRoute('POST', $path, $handler, $middleware);
    }

    /**
     * @param callable(Request): Response $handler
     * @param list<MiddlewareInterface> $middleware
     */
    public function patch(string $path, callable $handler, array $middleware = []): void
    {
        $this->addRoute('PATCH', $path, $handler, $middleware);
    }

    /**
     * @param callable(Request): Response $handler
     * @param list<MiddlewareInterface> $middleware
     */
    public function put(string $path, callable $handler, array $middleware = []): void
    {
        $this->addRoute('PUT', $path, $handler, $middleware);
    }

    /**
     * @param callable(Request): Response $handler
     * @param list<MiddlewareInterface> $middleware
     */
    public function delete(string $path, callable $handler, array $middleware = []): void
    {
        $this->addRoute('DELETE', $path, $handler, $middleware);
    }

    public function dispatch(Request $request): Response
    {
        $coreHandler = function (Request $req): Response {
            return $this->resolveRoute($req);
        };

        return $this->runPipeline($request, $this->globalMiddleware, $coreHandler);
    }

    private function resolveRoute(Request $request): Response
    {
        $requestPath = $request->path();
        $requestMethod = $request->method();

        $pathMatches = [];
        foreach ($this->routes as $route) {
            if ($route['path'] === $requestPath) {
                $pathMatches[] = $route;
            }
        }

        if ($pathMatches === []) {
            return Response::error('NOT_FOUND', 'The requested API endpoint was not found.', 404);
        }

        $allowedMethods = [];
        foreach ($pathMatches as $candidate) {
            if (!in_array($candidate['method'], $allowedMethods, true)) {
                $allowedMethods[] = $candidate['method'];
            }
        }

        foreach ($pathMatches as $route) {
            if ($route['method'] === $requestMethod) {
                return $this->runPipeline($request, $route['middleware'], $route['handler']);
            }
        }

        return Response::error(
            code: 'METHOD_NOT_ALLOWED',
            message: 'HTTP method is not allowed for this endpoint.',
            statusCode: 405,
            headers: ['Allow' => implode(', ', $allowedMethods)]
        );
    }

    /**
     * @param list<MiddlewareInterface> $middlewares
     * @param callable(Request): Response $target
     */
    private function runPipeline(Request $request, array $middlewares, callable $target): Response
    {
        $next = $target;

        foreach (array_reverse($middlewares) as $middleware) {
            $next = static fn (Request $req): Response => $middleware->handle($req, $next);
        }

        return $next($request);
    }
}
