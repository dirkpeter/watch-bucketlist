<?php

declare(strict_types=1);

namespace Flimmer;

use JsonException;

/** An incoming API request. Built from PHP globals, or directly in tests. */
final class Request
{
    /** Largest accepted JSON body (an import file of a big list stays well below). */
    public const int MAX_JSON_BYTES = 4_194_304;

    /** @var array<string, mixed>|null */
    private ?array $json = null;

    /**
     * @param string $path path below /api, always starting with "/" and without trailing slash
     * @param array<string, string> $headers lower-case header name => value
     * @param array<string, mixed> $query
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $headers = [],
        public readonly array $query = [],
        public readonly string $body = '',
        public readonly string $ip = '127.0.0.1',
        public readonly bool $https = false,
    ) {
    }

    /** @param array<string, mixed> $json body for tests, sent as application/json */
    public static function make(string $method, string $path, ?array $json = null, array $headers = []): self
    {
        $body = '';
        if ($json !== null) {
            $body = json_encode($json, JSON_THROW_ON_ERROR);
            $headers += ['content-type' => 'application/json'];
        }

        $headers = array_change_key_case($headers);
        $https = str_starts_with((string) ($headers['origin'] ?? ''), 'https:');

        return new self(strtoupper($method), self::normalizePath($path), $headers, [], $body, '127.0.0.1', $https);
    }

    public static function fromGlobals(string $prefix = '/api'): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
        if (str_starts_with($path, $prefix . '/') || $path === $prefix) {
            $path = substr($path, strlen($prefix));
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $key => $name) {
            if (isset($_SERVER[$key])) {
                $headers[$name] = (string) $_SERVER[$key];
            }
        }

        $max = self::MAX_JSON_BYTES;
        $length = (int) ($headers['content-length'] ?? 0);
        if ($length > $max) {
            throw ApiError::payloadTooLarge();
        }
        $body = (string) file_get_contents('php://input', false, null, 0, $max + 1);
        if (strlen($body) > $max) {
            throw ApiError::payloadTooLarge();
        }

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            self::normalizePath($path),
            $headers,
            $_GET,
            $body,
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            ($_SERVER['HTTPS'] ?? '') !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off'
                || ($_SERVER['REQUEST_SCHEME'] ?? '') === 'https'
                || strtolower((string) ($headers['x-forwarded-proto'] ?? '')) === 'https',
        );
    }

    public static function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');

        return preg_replace('#/+#', '/', $path) ?? $path;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function cookie(string $name): ?string
    {
        foreach (explode(';', (string) $this->header('cookie')) as $pair) {
            $parts = explode('=', trim($pair), 2);
            if (count($parts) === 2 && $parts[0] === $name) {
                return urldecode($parts[1]);
            }
        }

        return null;
    }

    /**
     * Whether cookies must be Secure: always, except for plain HTTP on
     * localhost during development. On the server that holds even if PHP
     * does not see the HTTPS flag behind the proxy.
     */
    public function needsSecureCookies(): bool
    {
        if ($this->https) {
            return true;
        }
        $host = strtolower(preg_replace('/:\d+$/', '', (string) $this->header('host')) ?? '');

        return !in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
    }

    public function isStateChanging(): bool
    {
        return !in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    /** True if the body is declared as JSON (application/json, optionally with charset). */
    public function isJson(): bool
    {
        $type = strtolower(trim(explode(';', (string) $this->header('content-type'))[0]));

        return $type === 'application/json';
    }

    /**
     * The JSON body as an object (associative array). An empty body counts as {}.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if ($this->json !== null) {
            return $this->json;
        }
        if (trim($this->body) === '') {
            return $this->json = [];
        }

        try {
            $data = json_decode($this->body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ApiError::invalidJson();
        }
        // Only objects: a list or a scalar is never a valid body.
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw ApiError::invalidJson();
        }

        return $this->json = $data;
    }
}
