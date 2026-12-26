<?php

declare(strict_types=1);

namespace Flimmer;

use PDO;
use RuntimeException;

/**
 * First-time setup: checks requirements, guards setup with a one-time token,
 * runs the migrations, creates the first user (admin) with the first list,
 * checks the TMDB token and writes config.php.
 *
 * The token protects the window between upload and setup: without it, anyone
 * could run setup.php first and point the app at their own database. It is
 * written to a file outside the docroot (or to the protected fallback folder),
 * which only someone with access to the web space can read.
 */
final class Installer
{
    // A .php file, so even in the fallback folder inside the docroot a web
    // request runs it (and gets nothing) instead of nginx serving the text.
    public const string TOKEN_FILE = 'setup-token.php';
    public const int MIN_PASSWORD_LENGTH = Users::MIN_PASSWORD_LENGTH;
    public const string FIRST_LIST_NAME = 'Unsere Watchlist';

    /** @var list<string> */
    public const array REQUIRED_EXTENSIONS = ['pdo_mysql', 'openssl', 'mbstring', 'curl'];

    /**
     * @param (\Closure(string): bool)|null $tmdbCheck tells whether a TMDB token
     *        is accepted; replaceable in tests (default: asks TMDB)
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly ?\Closure $tmdbCheck = null,
    ) {
    }

    public function isInstalled(): bool
    {
        return $this->paths->findConfig() !== null;
    }

    /** @return list<string> problems that block the setup */
    public function requirementProblems(): array
    {
        $problems = [];
        if (PHP_VERSION_ID < 80400) {
            $problems[] = 'PHP 8.4 oder neuer wird benötigt (vorhanden: ' . PHP_VERSION . ').';
        }
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            if (!extension_loaded($ext)) {
                $problems[] = "Die PHP-Erweiterung „{$ext}“ fehlt.";
            }
        }

        return $problems;
    }

    /**
     * Directory for config.php and the setup token: the folder above the
     * docroot if writable, else the protected fallback inside the docroot.
     *
     * @return array{dir: string, fallback: bool}
     */
    public function privateDir(): array
    {
        if (is_writable($this->paths->root)) {
            return ['dir' => $this->paths->root, 'fallback' => false];
        }

        $dir = $this->paths->privateFallback();
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException("Kann den Ordner $dir nicht anlegen.");
        }
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            file_put_contents($htaccess, "Require all denied\n");
        }

        return ['dir' => $dir, 'fallback' => true];
    }

    public function tokenPath(): string
    {
        return $this->privateDir()['dir'] . '/' . self::TOKEN_FILE;
    }

    /** Creates the token file on first use and returns its path. */
    public function ensureToken(): string
    {
        $path = $this->tokenPath();
        if (!is_file($path)) {
            // 10 characters from an unambiguous alphabet, about 50 bits.
            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            $token = '';
            for ($i = 0; $i < 10; $i++) {
                $token .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $content = "<?php http_response_code(404); exit; ?>\n"
                . "Einrichtungscode für setup.php (die letzte Zeile):\n"
                . $token . "\n";
            if (file_put_contents($path, $content, LOCK_EX) === false) {
                throw new RuntimeException("Kann die Datei $path nicht schreiben.");
            }
            @chmod($path, 0600);
        }

        return $path;
    }

    public function checkToken(string $given): bool
    {
        $path = $this->tokenPath();
        $lines = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $expected = trim((string) end($lines));

        return $expected !== '' && hash_equals($expected, strtoupper(trim($given)));
    }

    /**
     * Validates the form input.
     *
     * @param array<string, string> $input
     * @return array<string, string> field => message
     */
    public static function validate(array $input): array
    {
        $errors = [];
        foreach (['db_host' => 'Datenbankserver', 'db_name' => 'Datenbank', 'db_user' => 'Datenbankbenutzer'] as $field => $label) {
            if (trim($input[$field] ?? '') === '') {
                $errors[$field] = "$label fehlt.";
            }
        }
        $port = trim($input['db_port'] ?? '');
        if ($port !== '' && (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535)) {
            $errors['db_port'] = 'Der Port muss eine Zahl zwischen 1 und 65535 sein.';
        }

        if ($error = Users::usernameError(trim($input['username'] ?? ''))) {
            $errors['username'] = $error;
        }
        $password = $input['password'] ?? '';
        if ($error = Users::passwordError($password, $input['username'] ?? null)) {
            $errors['password'] = $error;
        } elseif ($password !== ($input['password_repeat'] ?? '')) {
            $errors['password_repeat'] = 'Die Passwörter stimmen nicht überein.';
        }

        $token = trim($input['tmdb_token'] ?? '');
        if ($token !== '' && !preg_match('/^[A-Za-z0-9._-]{20,1000}$/', $token)) {
            $errors['tmdb_token'] = 'Das sieht nicht wie ein TMDB-Token aus („API Read Access Token“, nicht der kurze API-Schlüssel).';
        }

        return $errors;
    }

    /**
     * Splits "host:port" as Plesk shows it (e.g. 10.35.232.140:3306).
     *
     * @return array{0: string, 1: int}
     */
    public static function splitHost(string $host, string $port): array
    {
        $host = trim($host);
        if ($port === '' && preg_match('/^([^:\[\]]+):(\d+)$/', $host, $m)) {
            return [$m[1], (int) $m[2]];
        }

        return [$host, $port === '' ? 3306 : (int) $port];
    }

    /**
     * Runs the whole setup. Call only after checkToken() and validate() passed.
     *
     * @param array<string, string> $input
     * @return array{config_path: string, fallback: bool, applied: list<string>, user_created: bool, tmdb: bool}
     * @throws RuntimeException also when TMDB rejects the token (nothing is written then)
     */
    public function install(array $input, string $appUrl): array
    {
        if ($this->isInstalled()) {
            throw new RuntimeException('Die App ist bereits eingerichtet.');
        }

        [$host, $port] = self::splitHost($input['db_host'], trim($input['db_port'] ?? ''));
        $db = [
            'host' => $host,
            'port' => $port,
            'name' => trim($input['db_name']),
            'user' => trim($input['db_user']),
            'pass' => $input['db_pass'] ?? '',
        ];

        $tmdbToken = trim($input['tmdb_token'] ?? '');
        if ($tmdbToken !== '' && !($this->tmdbCheck ?? self::askTmdb(...))($tmdbToken)) {
            throw new RuntimeException('TMDB hat den Token nicht angenommen. Bitte prüf den „API Read Access Token“ in deinem TMDB-Konto.');
        }

        $pdo = Database::connect($db);
        $applied = (new Migrator($pdo, $this->paths->migrations()))->migrate();
        $userCreated = $this->createFirstUser($pdo, trim($input['username']), $input['password']);

        ['dir' => $dir, 'fallback' => $fallback] = $this->privateDir();

        $config = [
            'db' => $db,
            'app' => ['url' => $appUrl],
            'tmdb' => ['token' => $tmdbToken],
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
        $configPath = $dir . '/config.php';
        $this->writeConfig($configPath, $config);
        @unlink($dir . '/' . self::TOKEN_FILE);

        return [
            'config_path' => $configPath,
            'fallback' => $fallback,
            'applied' => $applied,
            'user_created' => $userCreated,
            'tmdb' => $tmdbToken !== '',
        ];
    }

    /** Asks TMDB whether the token is valid (GET /3/authentication). */
    public static function askTmdb(string $token): bool
    {
        $ch = curl_init('https://api.themoviedb.org/3/authentication');
        if ($ch === false) {
            return false;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $data = is_string($body) ? json_decode($body, true) : null;

        return $status === 200 && is_array($data) && ($data['success'] ?? false) === true;
    }

    /**
     * Creates the first user unless users exist already (e.g. a database
     * restored from a dump): the admin, and owner of the first list.
     */
    private function createFirstUser(PDO $pdo, string $username, string $password): bool
    {
        if ((int) $pdo->query('SELECT COUNT(*) FROM flimmer_users')->fetchColumn() > 0) {
            return false;
        }

        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO flimmer_users (username, password_hash, is_admin) VALUES (?, ?, 1)')
            ->execute([$username, Users::hash($password)]);
        $userId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO flimmer_lists (name, created_by) VALUES (?, ?)')
            ->execute([self::FIRST_LIST_NAME, $userId]);
        $listId = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO flimmer_list_members (list_id, user_id, role) VALUES (?, ?, 'owner')")
            ->execute([$listId, $userId]);
        $pdo->commit();

        return true;
    }

    /** @param array<string, mixed> $config */
    private function writeConfig(string $path, array $config): void
    {
        $php = "<?php\n\n// Written by setup.php on {$config['created_at']}. Contains secrets: never commit or publish.\n\n"
            . 'return ' . var_export($config, true) . ";\n";

        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $php, LOCK_EX) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Kann $path nicht schreiben.");
        }
        @chmod($path, 0640);
    }
}
