<?php

declare(strict_types=1);

namespace Flimmer;

use Throwable;

/** Endpoints without domain data: the health check. */
final class SystemEndpoints
{
    public static function register(Router $router): void
    {
        $router->get('/health', self::health(...), public: true);
    }

    /**
     * GET /api/health: is the API up, does the database answer, are migrations
     * pending, is a TMDB token set (never the token itself)? Used by the deploy
     * smoke test. 503 if the database is unusable.
     */
    public static function health(Request $request, Api $api): Response
    {
        $data = [
            'status' => 'ok',
            'version' => $api->version(),
            'time' => gmdate('Y-m-d\TH:i:s\Z'),
        ];

        try {
            $migrator = new Migrator($api->db()->pdo, $api->paths->migrations());
            $current = $migrator->currentVersion();
            $available = $migrator->available();
            $latest = $available === [] ? 0 : end($available)['version'];
            $data['database'] = 'ok';
            $data['tmdb'] = $api->config()->tmdbToken() !== null ? 'configured' : 'missing';
            $data['schema'] = ['current' => $current, 'latest' => $latest];
            if ($current < $latest) {
                $data['status'] = 'migrations_pending';
            }
        } catch (ApiError $e) {
            if ($e->errorCode !== 'not_set_up') {
                throw $e;
            }
            $data['status'] = 'not_set_up';

            return Response::json($data, 503);
        } catch (Throwable $e) {
            error_log('Flimmer API health: ' . $e::class . ': ' . $e->getMessage());
            $data['status'] = 'error';
            $data['database'] = 'error';

            return Response::json($data, 503);
        }

        return Response::json($data);
    }
}
