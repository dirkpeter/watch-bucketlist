<?php
/**
 * One-time migration trigger for the Deploy workflow ("migrate" option).
 *
 * This file is a template. The workflow fills in the token hash, uploads it to
 * httpdocs/ under a random name, calls it once with the token and deletes it
 * again; the file also deletes itself after running. It uses the deployed app
 * code and the server's config.php, so it needs no database secrets.
 * Never deploy it as is: without a filled-in hash it only answers 404.
 */

declare(strict_types=1);

$TOKEN_HASH = /*TOKEN_HASH*/ '';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$token = $_SERVER['HTTP_X_MIGRATE_TOKEN'] ?? '';
if ($TOKEN_HASH === '' || !hash_equals($TOKEN_HASH, hash('sha256', (string) $token))) {
    http_response_code(404);
    exit;
}

// One call only, whatever happens below.
register_shutdown_function(static fn () => @unlink(__FILE__));

require dirname(__DIR__) . '/app/bootstrap.php';

try {
    $paths = Flimmer\Paths::detect();
    $config = Flimmer\AppConfig::load($paths);
    $migrator = new Flimmer\Migrator(Flimmer\Database::connect($config->db()), $paths->migrations());

    $before = $migrator->currentVersion();
    $applied = $migrator->migrate();

    echo json_encode([
        'before' => $before,
        'applied' => $applied,
        'version' => $migrator->currentVersion(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e::class . ': ' . $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
