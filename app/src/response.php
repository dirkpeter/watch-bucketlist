<?php

declare(strict_types=1);

namespace Flimmer;

/** A JSON response. */
final class Response
{
    private const int JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    /**
     * @param array<string, string> $headers
     * @param list<string> $cookies Set-Cookie header values
     */
    public function __construct(
        public readonly int $status,
        public readonly mixed $data,
        public readonly array $headers = [],
        public readonly array $cookies = [],
        /** True if $data is the body as is (e.g. an image), with its own Content-Type in $headers. */
        public readonly bool $raw = false,
    ) {
    }

    /** @param list<string> $cookies Set-Cookie header values */
    public function withCookies(array $cookies): self
    {
        return $cookies === [] ? $this : new self($this->status, $this->data, $this->headers, [...$this->cookies, ...$cookies], $this->raw);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, $data);
    }

    /** @param array<string, string> $headers e.g. Cache-Control, which replaces the default no-store */
    public static function binary(string $bytes, string $contentType, array $headers = []): self
    {
        return new self(200, $bytes, ['Content-Type' => $contentType] + $headers, [], true);
    }

    public static function noContent(): self
    {
        return new self(204, null);
    }

    public static function error(ApiError $error): self
    {
        return new self($error->status, $error->toArray(), $error->headers);
    }

    public function body(): string
    {
        if ($this->status === 204) {
            return '';
        }

        return $this->raw ? (string) $this->data : json_encode($this->data, self::JSON_FLAGS);
    }

    public function send(): void
    {
        $body = $this->body();
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        // API data is personal: never cached, never indexed, never framed.
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        header('Referrer-Policy: no-referrer');
        // Own headers (Content-Type of a raw body, Cache-Control, Allow) replace the defaults above.
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        foreach ($this->cookies as $cookie) {
            header("Set-Cookie: $cookie", false);
        }
        echo $body;
    }
}
