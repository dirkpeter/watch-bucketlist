<?php

declare(strict_types=1);

use Flimmer\Api;
use Flimmer\ApiError;
use Flimmer\AppConfig;
use Flimmer\Paths;
use Flimmer\Request;

/** Body of a response as array. */
function body(Flimmer\Response $response): array
{
    return json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);
}

return [
    'health without config reports not_set_up' => function (): void {
        $root = temp_dir();
        mkdir($root . '/public');
        mkdir($root . '/app/migrations', 0777, true);
        $api = new Api(new Paths($root, $root . '/public'));
        $response = $api->handle(Request::make('GET', '/health'));
        assert_same(503, $response->status);
        assert_same('not_set_up', body($response)['status']);
    },

    'health reports database, schema and TMDB state' => function (): void {
        $c = new TestClient();
        $data = body($c->send('GET', '/health'));
        assert_same('ok', $data['status']);
        assert_same('ok', $data['database']);
        assert_same('missing', $data['tmdb']);
        assert_same($data['schema']['latest'], $data['schema']['current']);

        $c = new TestClient(config: ['tmdb' => ['token' => 'geheim-geheim-geheim']]);
        $response = $c->send('GET', '/health');
        assert_same('configured', body($response)['tmdb']);
        assert_true(!str_contains($response->body(), 'geheim'), 'token leaked');
    },

    'unknown paths, methods and private routes' => function (): void {
        $api = new Api(Paths::detect(), AppConfig::fromArray(['db' => []]));
        $missing = $api->handle(Request::make('GET', '/nope'));
        assert_same(404, $missing->status);
        assert_same('not_found', body($missing)['error']['code']);
        assert_same(405, $api->handle(Request::make('POST', '/health', [], ['host' => 'a.example']))->status);

        $api->router()->get('/private', static fn (): array => ['secret' => true]);
        assert_same(401, $api->handle(Request::make('GET', '/private'))->status);
    },

    'rejects cross-site writes and non-JSON bodies' => function (): void {
        $api = new Api(Paths::detect(), AppConfig::fromArray(['db' => []]));
        $api->router()->post('/echo', static fn (Request $r): array => $r->json(), public: true);

        $ok = $api->handle(Request::make('POST', '/echo', ['a' => 1], ['host' => 'flimmer.example', 'origin' => 'https://flimmer.example', 'sec-fetch-site' => 'same-origin']));
        assert_same(['a' => 1], body($ok));

        foreach ([
            ['host' => 'flimmer.example', 'sec-fetch-site' => 'cross-site'],
            ['host' => 'flimmer.example', 'origin' => 'https://evil.example'],
        ] as $headers) {
            $response = $api->handle(Request::make('POST', '/echo', ['a' => 1], $headers));
            assert_same(403, $response->status);
            assert_same('forbidden_origin', body($response)['error']['code']);
        }

        $form = new Request('POST', '/echo', ['host' => 'flimmer.example', 'content-type' => 'application/x-www-form-urlencoded'], [], 'a=1');
        assert_same(415, $api->handle($form)->status);
    },

    'unexpected errors become a 500 without details' => function (): void {
        $api = new Api(Paths::detect(), AppConfig::fromArray(['db' => []]));
        $api->router()->get('/boom', static fn (): never => throw new RuntimeException('secret detail'), public: true);
        $log = ini_set('error_log', '/dev/null');
        try {
            $response = $api->handle(Request::make('GET', '/boom'));
        } finally {
            ini_set('error_log', (string) $log);
        }
        assert_same(500, $response->status);
        assert_same('internal', body($response)['error']['code']);
        assert_true(!str_contains($response->body(), 'secret'));
    },
];
