<?php

declare(strict_types=1);

namespace Flimmer;

use RuntimeException;

/**
 * Settings from config.php (written by setup.php), or from FLIMMER_* environment
 * variables for CLI use in CI.
 */
final class AppConfig
{
    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(Paths $paths): self
    {
        $env = self::fromEnvironment();
        if ($env !== null) {
            return $env;
        }

        $file = $paths->findConfig();
        if ($file === null) {
            throw new RuntimeException('Not set up yet: config.php not found. Run setup.php first.');
        }

        $values = require $file;
        if (!is_array($values) || !isset($values['db']) || !is_array($values['db'])) {
            throw new RuntimeException("Invalid config file: $file");
        }

        return new self($values);
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /**
     * Uses FLIMMER_DB_HOST, FLIMMER_DB_PORT, FLIMMER_DB_NAME, FLIMMER_DB_USER,
     * FLIMMER_DB_PASS and FLIMMER_TMDB_TOKEN if FLIMMER_DB_NAME is set.
     */
    public static function fromEnvironment(): ?self
    {
        $name = getenv('FLIMMER_DB_NAME');
        if ($name === false || $name === '') {
            return null;
        }

        return new self([
            'db' => [
                'host' => getenv('FLIMMER_DB_HOST') ?: '127.0.0.1',
                'port' => (int) (getenv('FLIMMER_DB_PORT') ?: 3306),
                'name' => $name,
                'user' => getenv('FLIMMER_DB_USER') ?: '',
                'pass' => getenv('FLIMMER_DB_PASS') ?: '',
            ],
            'tmdb' => ['token' => getenv('FLIMMER_TMDB_TOKEN') ?: ''],
        ]);
    }

    /** @return array{host: string, port: int, name: string, user: string, pass: string} */
    public function db(): array
    {
        $db = $this->values['db'];

        return [
            'host' => (string) ($db['host'] ?? 'localhost'),
            'port' => (int) ($db['port'] ?? 3306),
            'name' => (string) ($db['name'] ?? ''),
            'user' => (string) ($db['user'] ?? ''),
            'pass' => (string) ($db['pass'] ?? ''),
        ];
    }

    /** The TMDB "API Read Access Token", or null if none is set. */
    public function tmdbToken(): ?string
    {
        $tmdb = $this->values['tmdb'] ?? null;
        $token = is_array($tmdb) ? trim((string) ($tmdb['token'] ?? '')) : '';

        return $token === '' ? null : $token;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }
}
