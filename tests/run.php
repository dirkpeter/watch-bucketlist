<?php

declare(strict_types=1);

/*
 * Minimal test runner without dependencies: php tests/run.php [filter]
 *
 * Every tests/*_test.php returns an array of test name => callable. A test
 * fails if it throws. Use the helpers from tests/assert.php.
 * Tests that need a database are skipped unless FLIMMER_TEST_DB_NAME is set
 * (CI runs them against a MySQL service container).
 */

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/assert.php';
require __DIR__ . '/test_client.php';

$filter = $argv[1] ?? '';
$passed = $failed = $skipped = 0;
$failures = [];

$files = glob(__DIR__ . '/*_test.php') ?: [];
sort($files);

foreach ($files as $file) {
    $suite = basename($file, '_test.php');
    $tests = require $file;
    foreach ($tests as $name => $test) {
        $label = "$suite: $name";
        if ($filter !== '' && !str_contains($label, $filter)) {
            continue;
        }
        try {
            $test();
            $passed++;
            echo "  ✓ $label\n";
        } catch (SkipTest $e) {
            $skipped++;
            echo "  – $label (skipped: {$e->getMessage()})\n";
        } catch (Throwable $e) {
            $failed++;
            $failures[] = "$label\n    " . get_class($e) . ': ' . $e->getMessage()
                . "\n    at " . $e->getFile() . ':' . $e->getLine();
            echo "  ✗ $label\n";
        }
    }
}

echo "\n$passed passed, $failed failed, $skipped skipped\n";
if ($failures !== []) {
    echo "\nFailures:\n\n" . implode("\n\n", $failures) . "\n";
    exit(1);
}
