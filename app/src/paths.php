<?php

declare(strict_types=1);

namespace Flimmer;

/**
 * File system layout.
 *
 * Server:  <root>/httpdocs (docroot), <root>/app, <root>/vendor, <root>/config.php
 * Local:   <root>/public  (docroot), <root>/app, <root>/vendor, <root>/config.php
 *
 * If PHP cannot write to <root> on the server, setup falls back to a protected
 * folder inside the docroot (<docroot>/_private) for config.php.
 */
final class Paths
{
    public const string PRIVATE_FALLBACK = '_private';

    public function __construct(
        public readonly string $root,
        public readonly string $docroot,
    ) {
    }

    public static function detect(): self
    {
        $root = dirname(__DIR__, 2);
        $docroot = is_dir($root . '/httpdocs') ? $root . '/httpdocs' : $root . '/public';

        return new self($root, $docroot);
    }

    public function app(): string
    {
        return $this->root . '/app';
    }

    public function migrations(): string
    {
        return $this->app() . '/migrations';
    }

    public function privateFallback(): string
    {
        return $this->docroot . '/' . self::PRIVATE_FALLBACK;
    }

    /** Directories that may hold config.php, preferred first. */
    public function privateCandidates(): array
    {
        return [$this->root, $this->privateFallback()];
    }

    /** Path of the existing config.php, or null if the app is not set up yet. */
    public function findConfig(): ?string
    {
        foreach ($this->privateCandidates() as $dir) {
            if (is_file($dir . '/config.php')) {
                return $dir . '/config.php';
            }
        }

        return null;
    }
}
