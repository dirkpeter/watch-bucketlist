<?php

declare(strict_types=1);

final class AssertionFailed extends RuntimeException
{
}

final class SkipTest extends RuntimeException
{
}

function assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionFailed(trim($message . ' expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)));
    }
}

function assert_true(bool $condition, string $message = 'expected true'): void
{
    if (!$condition) {
        throw new AssertionFailed($message);
    }
}

/** @param class-string<Throwable> $class */
function assert_throws(string $class, callable $fn, string $message = ''): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $class) {
            return $e;
        }
        throw new AssertionFailed(trim("$message expected $class, got " . get_class($e) . ': ' . $e->getMessage()));
    }
    throw new AssertionFailed(trim("$message expected $class, nothing thrown"));
}

/** Temporary directory, removed at shutdown. */
function temp_dir(): string
{
    $dir = sys_get_temp_dir() . '/flimmer-test-' . bin2hex(random_bytes(6));
    mkdir($dir, 0777, true);
    register_shutdown_function(static function () use ($dir): void {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($it as $file) {
            // Links are removed, never followed.
            ($file->isDir() && !$file->isLink()) ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    });

    return $dir;
}

/** PDO for the test database from FLIMMER_TEST_DB_*; skips the test if not configured. */
function test_db(): PDO
{
    $name = getenv('FLIMMER_TEST_DB_NAME');
    if ($name === false || $name === '') {
        throw new SkipTest('FLIMMER_TEST_DB_NAME not set');
    }

    return Flimmer\Database::connect([
        'host' => getenv('FLIMMER_TEST_DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('FLIMMER_TEST_DB_PORT') ?: 3306),
        'name' => $name,
        'user' => getenv('FLIMMER_TEST_DB_USER') ?: 'root',
        'pass' => getenv('FLIMMER_TEST_DB_PASS') ?: '',
    ]);
}

/** Drops the app's tables (flimmer_*) of the test database; tables of other apps stay. */
function reset_test_db(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query("SHOW TABLES LIKE 'flimmer\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '``', $table) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}
