<?php

declare(strict_types=1);

use Flimmer\Installer;
use Flimmer\Paths;

$validInput = [
    'db_host' => '10.35.232.140:3306', 'db_port' => '', 'db_name' => 'k1_flimmer', 'db_user' => 'k1_flimmer_gh',
    'db_pass' => 'x', 'username' => 'dirk', 'password' => 'lang-genug-12345', 'password_repeat' => 'lang-genug-12345',
    'tmdb_token' => '',
];

/** Fake installation: <tmp>/root with httpdocs/ and a copy of the real migrations. */
$fakePaths = static function (): Paths {
    $root = temp_dir();
    mkdir($root . '/httpdocs');
    mkdir($root . '/app/migrations', 0777, true);
    foreach (glob(Paths::detect()->migrations() . '/*.sql') ?: [] as $file) {
        copy($file, $root . '/app/migrations/' . basename($file));
    }

    return new Paths($root, $root . '/httpdocs');
};

return [
    'splits host and port as Plesk shows them' => function (): void {
        assert_same(['10.35.232.140', 3306], Installer::splitHost('10.35.232.140:3306', ''));
        assert_same(['db.example', 3307], Installer::splitHost(' db.example ', '3307'));
        assert_same(['localhost', 3306], Installer::splitHost('localhost', ''));
    },

    'accepts valid input' => function () use ($validInput): void {
        assert_same([], Installer::validate($validInput));
    },

    'rejects short or mismatching passwords and bad user names' => function () use ($validInput): void {
        $errors = Installer::validate(['password' => 'kurz', 'username' => 'a b'] + $validInput);
        assert_true(isset($errors['password']), 'short password accepted');
        assert_true(isset($errors['username']), 'username with space accepted');

        $errors = Installer::validate(['password_repeat' => 'anders-als-oben'] + $validInput);
        assert_true(isset($errors['password_repeat']), 'mismatch accepted');
    },

    'requires database fields and a valid port' => function () use ($validInput): void {
        $errors = Installer::validate(['db_host' => ' ', 'db_name' => '', 'db_port' => '70000'] + $validInput);
        assert_same(['db_host', 'db_name', 'db_port'], array_keys($errors));
    },

    'token file is created once and checked case-insensitively' => function () use ($fakePaths): void {
        $installer = new Installer($fakePaths());
        $path = $installer->ensureToken();
        assert_same($path, $installer->ensureToken(), 'second call:');
        assert_true(str_starts_with((string) file_get_contents($path), '<?php'), 'token file must be PHP');

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $token = end($lines);
        assert_same(10, strlen($token));
        assert_true($installer->checkToken(strtolower($token)), 'lower case rejected');
        assert_true(!$installer->checkToken('FALSCH1234'), 'wrong token accepted');
        assert_true(!$installer->checkToken(''), 'empty token accepted');
    },

    'falls back to a protected folder in the docroot' => function () use ($fakePaths): void {
        $paths = $fakePaths();
        chmod($paths->root, 0555);
        try {
            if (is_writable($paths->root)) {
                throw new SkipTest('running as root, cannot make the folder read-only');
            }
            $private = (new Installer($paths))->privateDir();
            assert_true($private['fallback']);
            assert_same($paths->privateFallback(), $private['dir']);
            assert_same("Require all denied\n", file_get_contents($private['dir'] . '/.htaccess'));
        } finally {
            chmod($paths->root, 0755);
        }
    },

    'rejects a TMDB token that cannot be one' => function () use ($validInput): void {
        assert_same([], Installer::validate(['tmdb_token' => 'eyJhbGciOiJIUzI1NiJ9.eyJhdWQiOiJ4In0.abc_DEF-123'] + $validInput));
        assert_true(isset(Installer::validate(['tmdb_token' => 'kurz'] + $validInput)['tmdb_token']));
        assert_true(isset(Installer::validate(['tmdb_token' => str_repeat('a', 30) . ' x'] + $validInput)['tmdb_token']));
    },

    'stops before writing anything when TMDB rejects the token' => function () use ($fakePaths, $validInput): void {
        $paths = $fakePaths();
        $installer = new Installer($paths, static fn (string $token): bool => false);
        $e = assert_throws(RuntimeException::class, fn () => $installer->install(['tmdb_token' => str_repeat('t', 40)] + $validInput, 'https://flimmer.example'));
        assert_true(str_contains($e->getMessage(), 'TMDB'));
        assert_true(!$installer->isInstalled());
    },

    'full install writes config, creates the user and locks itself' => function () use ($fakePaths, $validInput): void {
        $pdo = test_db();
        reset_test_db($pdo);
        $paths = $fakePaths();
        $checked = [];
        $installer = new Installer($paths, static function (string $token) use (&$checked): bool {
            $checked[] = $token;

            return true;
        });
        $installer->ensureToken();

        $input = ['tmdb_token' => str_repeat('t', 40)] + [
            'db_host' => getenv('FLIMMER_TEST_DB_HOST') ?: '127.0.0.1',
            'db_port' => getenv('FLIMMER_TEST_DB_PORT') ?: '3306',
            'db_name' => getenv('FLIMMER_TEST_DB_NAME'),
            'db_user' => getenv('FLIMMER_TEST_DB_USER') ?: 'root',
            'db_pass' => getenv('FLIMMER_TEST_DB_PASS') ?: '',
        ] + $validInput;

        $result = $installer->install($input, 'https://flimmer.example');
        assert_same($paths->root . '/config.php', $result['config_path']);
        assert_true(!$result['fallback']);
        assert_true($result['user_created']);
        assert_true(!is_file($paths->root . '/' . Installer::TOKEN_FILE), 'token file not removed');
        assert_true($result['tmdb']);
        assert_same([str_repeat('t', 40)], $checked);

        $config = require $result['config_path'];
        assert_same(getenv('FLIMMER_TEST_DB_NAME'), $config['db']['name']);
        assert_same('https://flimmer.example', $config['app']['url']);
        assert_same(str_repeat('t', 40), $config['tmdb']['token']);

        $hash = $pdo->query("SELECT password_hash FROM flimmer_users WHERE username = 'dirk'")->fetchColumn();
        assert_true(password_verify('lang-genug-12345', $hash), 'password hash does not match');
        // The first user is the admin and owner of the first list.
        $member = $pdo->query("SELECT u.is_admin, l.name, m.role FROM flimmer_users u JOIN flimmer_list_members m ON m.user_id = u.id JOIN flimmer_lists l ON l.id = m.list_id WHERE u.username = 'dirk'")->fetch(PDO::FETCH_ASSOC);
        assert_same(['is_admin' => 1, 'name' => 'Unsere Watchlist', 'role' => 'owner'], $member);

        assert_true($installer->isInstalled());
        assert_throws(RuntimeException::class, fn () => $installer->install($input, 'https://flimmer.example'));
    },
];
