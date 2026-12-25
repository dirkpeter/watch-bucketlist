<?php

declare(strict_types=1);

/*
 * Applies pending database migrations.
 *
 * Server: Plesk → "Geplante Aufgaben" → "PHP-Skript ausführen" with this file,
 *         then "Jetzt ausführen". Not reachable over the web.
 * Local/CI: php app/bin/migrate.php (uses config.php or the FLIMMER_DB_* variables).
 */

use Flimmer\AppConfig;
use Flimmer\Database;
use Flimmer\Migrator;
use Flimmer\Paths;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

try {
    $paths = Paths::detect();
    $config = AppConfig::load($paths);
    $migrator = new Migrator(Database::connect($config->db()), $paths->migrations());

    $before = $migrator->currentVersion();
    $applied = $migrator->migrate();

    if ($applied === []) {
        echo "Schema is up to date (version $before).\n";
    } else {
        foreach ($applied as $name) {
            echo "Applied $name\n";
        }
        echo 'Schema version: ' . $migrator->currentVersion() . "\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
