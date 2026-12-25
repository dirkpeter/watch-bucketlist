<?php

declare(strict_types=1);

use Flimmer\Migrator;
use Flimmer\Paths;

return [
    'parses migration file names' => function (): void {
        assert_same(['version' => 1, 'name' => 'initial_schema'], Migrator::parseFilename('001_initial_schema.sql'));
        assert_same(['version' => 12, 'name' => 'add_x'], Migrator::parseFilename('012_add_x.sql'));
        assert_same(null, Migrator::parseFilename('1_short.sql'));
        assert_same(null, Migrator::parseFilename('001_Upper.sql'));
        assert_same(null, Migrator::parseFilename('001_notes.md'));
    },

    'splits statements at semicolons at line end' => function (): void {
        $sql = "-- comment; ignored\nCREATE TABLE a (\n  id INT\n);\n\nINSERT INTO a VALUES (1);\nINSERT INTO s VALUES ('x; y');\n";
        assert_same(
            ["CREATE TABLE a (\n  id INT\n)", 'INSERT INTO a VALUES (1)', "INSERT INTO s VALUES ('x; y')"],
            Migrator::splitStatements($sql),
        );
    },

    'keeps a last statement without semicolon' => function (): void {
        assert_same(['SELECT 1', 'SELECT 2'], Migrator::splitStatements("SELECT 1;\r\nSELECT 2\r\n"));
    },

    'migration files are named and numbered without gaps' => function (): void {
        $files = array_values(array_filter(
            scandir(Paths::detect()->migrations()) ?: [],
            static fn (string $f): bool => !str_starts_with($f, '.'),
        ));
        $expected = 1;
        foreach ($files as $file) {
            $parsed = Migrator::parseFilename($file);
            assert_true($parsed !== null, "unexpected file in migrations/: $file");
            assert_same($expected, $parsed['version'], "numbering of $file:");
            $expected++;
        }
        assert_true($expected > 1, 'no migrations found');
    },

    'applies all migrations to MySQL and is idempotent' => function (): void {
        $pdo = test_db();
        reset_test_db($pdo);
        $migrator = new Migrator($pdo, Paths::detect()->migrations());

        $applied = $migrator->migrate();
        assert_true($applied !== [], 'nothing applied');
        assert_same([], $migrator->migrate(), 'second run:');
        assert_same(count($migrator->available()), $migrator->currentVersion());

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach (['users', 'sessions', 'rate_limits', 'security_events', 'lists', 'list_members', 'invites',
                     'settings', 'schema_version'] as $name) {
            $table = 'flimmer_' . $name;
            assert_true(in_array($table, $tables, true), "table $table missing");
        }
    },

    'schema stores utf8mb4, enforces checks and cascades' => function (): void {
        $pdo = test_db();
        reset_test_db($pdo);
        (new Migrator($pdo, Paths::detect()->migrations()))->migrate();

        $pdo->exec("INSERT INTO flimmer_users (username, password_hash) VALUES ('dirk', 'x')");
        $userId = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO flimmer_lists (name, created_by) VALUES ('Filmabend 🍿 Ä', $userId)");
        $listId = (int) $pdo->lastInsertId();
        assert_same('Filmabend 🍿 Ä', $pdo->query("SELECT name FROM flimmer_lists WHERE id = $listId")->fetchColumn());

        // Names compare case-insensitively.
        assert_throws(PDOException::class, fn () => $pdo->exec("INSERT INTO flimmer_users (username, password_hash) VALUES ('DIRK', 'x')"), 'duplicate name:');
        assert_throws(PDOException::class, fn () => $pdo->exec(
            "INSERT INTO flimmer_list_members (list_id, user_id, role) VALUES ($listId, $userId, 'viewer')",
        ), 'unknown role:');

        $pdo->exec("INSERT INTO flimmer_list_members (list_id, user_id, role) VALUES ($listId, $userId, 'owner')");
        $pdo->exec("DELETE FROM flimmer_users WHERE id = $userId");
        assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM flimmer_list_members')->fetchColumn(), 'membership left');
        assert_same(null, $pdo->query("SELECT created_by FROM flimmer_lists WHERE id = $listId")->fetchColumn(), 'created_by kept');

        assert_same('+00:00', $pdo->query('SELECT @@session.time_zone')->fetchColumn());
    },
    'shares a database with Paul without touching its tables' => function (): void {
        $pdo = test_db();
        reset_test_db($pdo);
        // Paul's names (no prefix) as they exist in the shared database.
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->exec('DROP TABLE IF EXISTS sessions, users, schema_version');
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $pdo->exec('CREATE TABLE users (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) NOT NULL)');
        $pdo->exec('CREATE TABLE sessions (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
            CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE schema_version (version INT UNSIGNED NOT NULL PRIMARY KEY, name VARCHAR(190) NOT NULL)');
        $pdo->exec("INSERT INTO users (username) VALUES ('paul-dirk')");
        $pdo->exec("INSERT INTO schema_version VALUES (11, 'ip_blocks_and_devices')");

        try {
            $migrator = new Migrator($pdo, Paths::detect()->migrations());
            assert_same(0, $migrator->currentVersion(), "Paul's schema_version counted:");
            assert_true($migrator->migrate() !== []);
            assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(), "Paul's users changed");
            assert_same(11, (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn(), "Paul's schema_version changed");

            // Every table Flimmer created carries the prefix.
            $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            assert_same(['schema_version', 'sessions', 'users'], array_values(array_filter($tables, static fn (string $t): bool => !str_starts_with($t, 'flimmer_'))));
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            $pdo->exec('DROP TABLE IF EXISTS sessions, users, schema_version');
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    },
];
