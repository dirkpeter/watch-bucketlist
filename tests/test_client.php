<?php

declare(strict_types=1);

use Flimmer\Api;
use Flimmer\AppConfig;
use Flimmer\Db;
use Flimmer\Migrator;
use Flimmer\Paths;
use Flimmer\Request;
use Flimmer\Response;
use Flimmer\Users;

/**
 * A test client: API on a fresh database with the user "dirk" (admin, owner
 * of list 1, as after setup.php), a clock the test can move ($c->now) and a
 * cookie jar per "device".
 */
final class TestClient
{
    public int $now = 1_800_000_000;
    public Api $api;
    public Db $db;
    /** @var array<string, string> device => cookie name => value */
    public array $jar = [];

    public const string PASSWORD = 'lang-genug-12345';

    /** @param array<string, mixed> $config extra config.php values (e.g. tmdb) */
    public function __construct(
        public array $headers = ['host' => 'flimmer.example', 'origin' => 'https://flimmer.example', 'sec-fetch-site' => 'same-origin'],
        array $config = [],
    ) {
        $pdo = test_db();
        reset_test_db($pdo);
        (new Migrator($pdo, Paths::detect()->migrations()))->migrate();
        $this->db = new Db($pdo);
        $userId = $this->db->insert('flimmer_users', ['username' => 'dirk', 'password_hash' => Users::hash(self::PASSWORD), 'is_admin' => 1]);
        $listId = $this->db->insert('flimmer_lists', ['name' => 'Unsere Watchlist', 'created_by' => $userId]);
        $this->db->insert('flimmer_list_members', ['list_id' => $listId, 'user_id' => $userId, 'role' => 'owner']);
        $this->api = new Api(Paths::detect(), AppConfig::fromArray(['db' => []] + $config), $this->db, fn (): int => $this->now);
    }

    /** Sends a request as $device, keeping its cookies up to date like a browser. */
    public function send(string $method, string $path, ?array $json = null, string $device = 'iphone', string $ip = '203.0.113.5'): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $search] = explode('?', $path, 2);
            parse_str($search, $query);
        }
        $headers = $this->headers + ['user-agent' => "Test $device"];
        if (($this->jar[$device] ?? []) !== []) {
            $headers['cookie'] = implode('; ', array_map(
                static fn (string $name, string $value): string => "$name=$value",
                array_keys($this->jar[$device]),
                $this->jar[$device],
            ));
        }
        $request = Request::make($method, $path, $json, $headers);
        $response = $this->api->handle(new Request($request->method, $request->path, $request->headers, $query, $request->body, $ip, $request->https));

        foreach ($response->cookies as $cookie) {
            [$pair] = explode(';', $cookie, 2);
            [$name, $value] = explode('=', $pair, 2);
            if ($value === '' || str_contains($cookie, 'Max-Age=0')) {
                unset($this->jar[$device][$name]);
            } else {
                $this->jar[$device][$name] = $value;
            }
        }

        return $response;
    }
}
