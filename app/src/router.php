<?php

declare(strict_types=1);

namespace Flimmer;

use InvalidArgumentException;

/**
 * Maps method and path to a handler. Patterns are literal paths with
 * placeholders: "/lists/{list_id}/items/{id}" matches "/lists/3/items/12".
 * A placeholder named "id" or ending in "_id" only matches positive integers
 * and arrives as int.
 *
 * Routes are private (session required) unless registered with public: true.
 * Minimum roles in a list and admin routes come with their work packages.
 */
final class Router
{
    /** @var list<array{method: string, pattern: string, regex: string, handler: callable, public: bool}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler, bool $public = false): void
    {
        $this->add('GET', $pattern, $handler, $public);
    }

    public function post(string $pattern, callable $handler, bool $public = false): void
    {
        $this->add('POST', $pattern, $handler, $public);
    }

    public function put(string $pattern, callable $handler, bool $public = false): void
    {
        $this->add('PUT', $pattern, $handler, $public);
    }

    public function patch(string $pattern, callable $handler, bool $public = false): void
    {
        $this->add('PATCH', $pattern, $handler, $public);
    }

    public function delete(string $pattern, callable $handler, bool $public = false): void
    {
        $this->add('DELETE', $pattern, $handler, $public);
    }

    /** @param bool $public reachable without login; every other route requires a session */
    public function add(string $method, string $pattern, callable $handler, bool $public = false): void
    {
        $pattern = Request::normalizePath($pattern);
        $regex = preg_replace_callback(
            '#\{([a-z_][a-z0-9_]*)\}|[^{]+#',
            static function (array $m): string {
                if (!isset($m[1])) {
                    if (str_contains($m[0], '}')) {
                        throw new InvalidArgumentException("Invalid route pattern near '{$m[0]}'");
                    }

                    return preg_quote($m[0], '#');
                }
                $name = $m[1];
                $part = ($name === 'id' || str_ends_with($name, '_id')) ? '[1-9][0-9]{0,17}' : '[^/]+';

                return "(?P<$name>$part)";
            },
            $pattern,
        );

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'public' => $public,
        ];
    }

    /**
     * @return array{handler: callable, params: array<string, int|string>, public: bool}
     * @throws ApiError 404 if no pattern matches, 405 if only other methods match
     */
    public function match(string $method, string $path): array
    {
        $allowed = [];
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            if ($route['method'] !== $method && !($method === 'HEAD' && $route['method'] === 'GET')) {
                $allowed[] = $route['method'];
                continue;
            }

            $params = [];
            foreach ($m as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = ($key === 'id' || str_ends_with($key, '_id')) ? (int) $value : $value;
                }
            }

            return ['handler' => $route['handler'], 'params' => $params, 'public' => $route['public']];
        }

        if ($allowed !== []) {
            throw ApiError::methodNotAllowed(array_values(array_unique($allowed)));
        }

        throw ApiError::notFound();
    }
}
