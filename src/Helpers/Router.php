<?php

declare(strict_types=1);

namespace App\Helpers;

use Closure;
use RuntimeException;
use Throwable;

/**
 * Lightweight regex router.
 *
 * Routes are registered in public/index.php with an optional middleware stack.
 * Placeholders such as `/orders/{id}` are passed to the controller through
 * $request->route('id'). Handlers may return a Response, a string, an array
 * (rendered as JSON) or nothing at all.
 */
final class Router
{
    /**
     * @var array<string, array<string, array{
     *     handler: mixed,
     *     middleware: list<mixed>,
     *     regex: string,
     *     parameters: list<string>,
     *     uri: string
     * }>>
     */
    private array $routes = [];

    /** Register a GET route. */
    public function get(string $uri, mixed $handler, array $middleware = []): self
    {
        return $this->add(['GET'], $uri, $handler, $middleware);
    }

    /** Register a POST route. */
    public function post(string $uri, mixed $handler, array $middleware = []): self
    {
        return $this->add(['POST'], $uri, $handler, $middleware);
    }

    /** Register a PUT route (also reachable via `_method=PUT` forms). */
    public function put(string $uri, mixed $handler, array $middleware = []): self
    {
        return $this->add(['PUT'], $uri, $handler, $middleware);
    }

    /** Register a PATCH route. */
    public function patch(string $uri, mixed $handler, array $middleware = []): self
    {
        return $this->add(['PATCH'], $uri, $handler, $middleware);
    }

    /** Register a DELETE route. */
    public function delete(string $uri, mixed $handler, array $middleware = []): self
    {
        return $this->add(['DELETE'], $uri, $handler, $middleware);
    }

    /**
     * Register a route that responds to several methods at once.
     *
     * @param list<string> $methods
     */
    public function match(array $methods, string $uri, mixed $handler, array $middleware = []): self
    {
        return $this->add(array_map('strtoupper', $methods), $uri, $handler, $middleware);
    }

    /**
     * Resolve the request against the route table and execute the matching
     * handler through its middleware pipeline.
     *
     * @throws HttpException 404 when no path matches, 405 when only the method differs
     */
    public function dispatch(Request $request): Response
    {
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $route = $this->find($method, $request->path());

        if ($route === null) {
            $allowed = $this->allowedMethods($request->path());

            if ($allowed !== []) {
                if ($request->method() === 'OPTIONS') {
                    return Response::noContent()->withHeader('Allow', implode(', ', $allowed));
                }

                throw HttpException::methodNotAllowed($allowed);
            }

            throw HttpException::notFound();
        }

        // Expose named route segments, e.g. {id} => 42.
        preg_match($route['regex'], $request->path(), $matches);
        $params = [];

        foreach ($route['parameters'] as $parameter) {
            if (isset($matches[$parameter]) && $matches[$parameter] !== '') {
                $params[$parameter] = rawurldecode($matches[$parameter]);
            }
        }

        $request->setRouteParams($params);

        // Build the pipeline from the inside out: handler -> m1 -> m2 -> ...
        $pipeline = array_reduce(
            array_reverse($route['middleware']),
            function (callable $next, mixed $middleware): Closure {
                return function (Request $request) use ($middleware, $next): Response {
                    return $this->runMiddleware($middleware, $request, $next);
                };
            },
            fn (Request $request): Response => $this->runHandler($route['handler'], $request)
        );

        return $pipeline($request);
    }

    /**
     * Flattened route list, useful for diagnostics screens and tests.
     *
     * @return list<array{method: string, uri: string}>
     */
    public function routes(): array
    {
        $flat = [];

        foreach ($this->routes as $method => $routes) {
            foreach ($routes as $route) {
                $flat[] = ['method' => $method, 'uri' => $route['uri']];
            }
        }

        usort($flat, static fn (array $a, array $b): int => [$a['uri'], $a['method']] <=> [$b['uri'], $b['method']]);

        return $flat;
    }

    /**
     * @param list<string> $methods
     * @param list<mixed>  $middleware
     */
    private function add(array $methods, string $uri, mixed $handler, array $middleware): self
    {
        $compiled = $this->compile($uri);

        foreach ($methods as $method) {
            $this->routes[$method][$compiled['uri']] = [
                'handler' => $handler,
                'middleware' => $middleware,
                'regex' => $compiled['regex'],
                'parameters' => $compiled['parameters'],
                'uri' => $compiled['uri'],
            ];
        }

        return $this;
    }

    /**
     * @return array{regex: string, parameters: list<string>, uri: string}
     */
    private function compile(string $uri): array
    {
        $uri = '/' . trim($uri, '/');
        $uri = $uri === '/' ? '/' : rtrim($uri, '/');

        if ($uri === '/') {
            return ['regex' => '#^/?$#', 'parameters' => [], 'uri' => $uri];
        }

        $regex = '';
        $parameters = [];

        foreach (explode('/', ltrim($uri, '/')) as $segment) {
            if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/', $segment, $match) === 1) {
                $parameters[] = $match[1];
                $regex .= '/(?P<' . $match[1] . '>[^/]+)';
                continue;
            }

            $regex .= '/' . preg_quote($segment, '#');
        }

        return ['regex' => '#^' . $regex . '/?$#', 'parameters' => $parameters, 'uri' => $uri];
    }

    /**
     * @return array{handler: mixed, middleware: list<mixed>, regex: string, parameters: list<string>, uri: string}|null
     */
    private function find(string $method, string $path): ?array
    {
        foreach ($this->routes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $path) === 1) {
                return $route;
            }
        }

        return null;
    }

    /**
     * All methods that would match the given path, used for 405 responses.
     *
     * @return list<string>
     */
    private function allowedMethods(string $path): array
    {
        $allowed = [];

        foreach ($this->routes as $method => $routes) {
            foreach ($routes as $route) {
                if (preg_match($route['regex'], $path) === 1) {
                    $allowed[] = $method;
                    break;
                }
            }
        }

        $allowed = array_values(array_unique($allowed));

        if ($allowed === []) {
            return [];
        }

        if (in_array('GET', $allowed, true)) {
            $allowed[] = 'HEAD';
        }

        $allowed[] = 'OPTIONS';

        return array_values(array_unique($allowed));
    }

    /**
     * Invoke a route handler and normalise its return value to a Response.
     *
     * Supported handlers:
     *  - Closure / invokable object / function name
     *  - [Controller::class, 'method'] or [$controllerInstance, 'method']
     *
     * @throws RuntimeException when the handler cannot be resolved
     */
    private function runHandler(mixed $handler, Request $request): Response
    {
        if (is_array($handler) && count($handler) === 2) {
            [$target, $method] = array_values($handler);
            $controller = is_object($target) ? $target : $this->instantiate($target);
            $result = $controller->{$method}($request);
        } elseif ($handler instanceof Closure || is_string($handler) && function_exists($handler)) {
            $result = $handler($request);
        } elseif (is_object($handler) && method_exists($handler, '__invoke')) {
            $result = $handler($request);
        } else {
            throw new RuntimeException('Route handler is not callable.');
        }

        return $this->toResponse($result);
    }

    /**
     * Execute one middleware. A middleware receives the request and a $next
     * callable and must return a Response (or something convertible).
     */
    private function runMiddleware(mixed $middleware, Request $request, callable $next): Response
    {
        if (is_string($middleware) && class_exists($middleware)) {
            $middleware = $this->instantiate($middleware);
        }

        if (is_array($middleware) && count($middleware) === 2) {
            [$target, $method] = array_values($middleware);
            $instance = is_object($target) ? $target : $this->instantiate($target);
            $result = $instance->{$method}($request, $next);
        } elseif (is_object($middleware) && method_exists($middleware, 'handle')) {
            $result = $middleware->handle($request, $next);
        } elseif (is_callable($middleware)) {
            $result = $middleware($request, $next);
        } else {
            throw new RuntimeException('Route middleware is not callable.');
        }

        return $this->toResponse($result);
    }

    /** @throws RuntimeException */
    private function instantiate(string $class): object
    {
        if (!class_exists($class)) {
            throw new RuntimeException("Class [{$class}] not found for route handling.");
        }

        return new $class();
    }

    /**
     * Convert a handler's return value into a Response.
     *
     * @throws RuntimeException
     */
    private function toResponse(mixed $result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }

        if ($result === null) {
            return Response::html('');
        }

        if (is_string($result)) {
            return Response::html($result);
        }

        if (is_array($result) || is_object($result)) {
            return Response::json($result);
        }

        if (is_scalar($result)) {
            return Response::html((string) $result);
        }

        throw new RuntimeException('Unsupported route response type: ' . get_debug_type($result));
    }
}
