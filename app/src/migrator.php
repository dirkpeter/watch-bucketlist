<?php

declare(strict_types=1);

namespace Flimmer;

use PDO;
use RuntimeException;

/**
 * Applies the numbered SQL files in app/migrations (001_name.sql, 002_…) in
 * order and records each one in flimmer_schema_version (prefixed: the
 * database is shared with Paul, which has its own schema_version).
 *
 * MySQL commits DDL statements immediately, so a migration that fails halfway
 * cannot be rolled back. Keep each file small and never edit an applied one;
 * every schema change is a new file.
 */
final class Migrator
{
    public const string VERSION_TABLE = 'flimmer_schema_version';

    private const string FILE_PATTERN = '/^(\d{3})_([a-z0-9_]+)\.sql$/';

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
    ) {
    }

    /** @return list<array{version: int, name: string, file: string}> sorted by version */
    public function available(): array
    {
        $migrations = [];
        foreach (scandir($this->directory) ?: [] as $file) {
            $parsed = self::parseFilename($file);
            if ($parsed === null) {
                continue;
            }
            if (isset($migrations[$parsed['version']])) {
                throw new RuntimeException("Duplicate migration number {$parsed['version']}: $file");
            }
            $migrations[$parsed['version']] = $parsed + ['file' => $this->directory . '/' . $file];
        }
        ksort($migrations);

        return array_values($migrations);
    }

    public function currentVersion(): int
    {
        $this->ensureVersionTable();

        return (int) $this->pdo->query('SELECT COALESCE(MAX(version), 0) FROM ' . self::VERSION_TABLE)->fetchColumn();
    }

    /** @return list<array{version: int, name: string, file: string}> */
    public function pending(): array
    {
        $current = $this->currentVersion();

        return array_values(array_filter(
            $this->available(),
            static fn (array $m): bool => $m['version'] > $current,
        ));
    }

    /**
     * Applies all pending migrations.
     *
     * @return list<string> names of the applied migrations
     */
    public function migrate(): array
    {
        $applied = [];
        foreach ($this->pending() as $migration) {
            $sql = file_get_contents($migration['file']);
            if ($sql === false) {
                throw new RuntimeException("Cannot read {$migration['file']}");
            }

            foreach (self::splitStatements($sql) as $statement) {
                try {
                    $this->pdo->exec($statement);
                } catch (\PDOException $e) {
                    throw new RuntimeException(
                        sprintf('Migration %03d_%s failed: %s', $migration['version'], $migration['name'], $e->getMessage()),
                        0,
                        $e,
                    );
                }
            }

            $this->pdo
                ->prepare('INSERT INTO ' . self::VERSION_TABLE . ' (version, name) VALUES (?, ?)')
                ->execute([$migration['version'], $migration['name']]);
            $applied[] = sprintf('%03d_%s', $migration['version'], $migration['name']);
        }

        return $applied;
    }

    /** @return array{version: int, name: string}|null */
    public static function parseFilename(string $file): ?array
    {
        if (!preg_match(self::FILE_PATTERN, $file, $m)) {
            return null;
        }

        return ['version' => (int) $m[1], 'name' => $m[2]];
    }

    /**
     * Splits a migration file into statements. Statements end with a semicolon
     * at the end of a line; lines starting with "--" are comments. Semicolons
     * inside a line (e.g. in string literals) are kept.
     *
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        foreach (preg_split('/\R/', $sql) ?: [] as $line) {
            if (preg_match('/^\s*--/', $line)) {
                continue;
            }
            $current .= $line . "\n";
            if (preg_match('/;\s*$/', $line)) {
                $statement = trim(preg_replace('/;\s*$/', '', trim($current)) ?? '');
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $current = '';
            }
        }
        if (trim($current) !== '') {
            $statements[] = trim($current);
        }

        return $statements;
    }

    private function ensureVersionTable(): void
    {
        $this->pdo->exec(sprintf(
            'CREATE TABLE IF NOT EXISTS ' . self::VERSION_TABLE . ' (
                version INT UNSIGNED NOT NULL PRIMARY KEY,
                name VARCHAR(190) NOT NULL,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=%s COLLATE=%s',
            Database::CHARSET,
            Database::COLLATION,
        ));
    }
}
