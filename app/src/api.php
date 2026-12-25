<?php

declare(strict_types=1);

namespace Flimmer;

use Closure;
use ErrorException;
use Throwable;

/**
 * The API kernel: checks the request, routes it to an endpoint and turns
 * every outcome into a JSON response in the common format. Entry point is
 * public/api/index.php; endpoint classes register their routes in ENDPOINTS.
 *
 * A handler is called as handler(Request, Api, params) and returns an array
 * (sent as 200 JSON), a Response, or null (204 No Content). It reports
 * problems by throwing ApiError; anything else becomes a generic 500.
 *
 * Every route requires a session unless it is registered as public. Until
 * login exists (work package 2), such routes answer 401.
 */
final class Api
{
    /** @var list<class-string> classes with a static register(Router) method */
    private const array ENDPOINTS = [
        SystemEndpoints::class,
    ];

    private ?AppConfig $config;
    private ?Db $db;
    private Router $router;

    /** @var list<string> Set-Cookie values for the response */
    private array $cookies = [];

    /** @param (Closure(): int)|null $clock current Unix time, replaceable in tests */
    public function __construct(
        public readonly Paths $paths,
        ?AppConfig $config = null,
        ?Db $db = null,
        private readonly ?Closure $clock = null,
    ) {
        $this->config = $config;
        $this->db = $db;
        $this->router = new Router();
        foreach (self::ENDPOINTS as $class) {
            $class::register($this->router);
        }
    }

    /** Handles the current HTTP request and sends the response. */
    public function run(): void
    {
        // Warnings must never end up as HTML inside a JSON response.
        ini_set('display_errors', '0');
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
                return true;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            $request = Request::fromGlobals();
        } catch (ApiError $e) {
            Response::error($e)->send();

            return;
        }

        $this->handle($request)->send();
    }

    public function handle(Request $request): Response
    {
        $this->cookies = [];

        return $this->dispatch($request)->withCookies($this->cookies);
    }

    private function dispatch(Request $request): Response
    {
        try {
            self::checkOrigin($request);
            // Bodies are JSON; it cannot be sent cross-site without a CORS
            // preflight, which the API never allows.
            if ($request->isStateChanging() && trim($request->body) !== '' && !$request->isJson()) {
                throw ApiError::unsupportedMediaType();
            }

            $route = $this->router->match($request->method, $request->path);
            if (!$route['public']) {
                throw ApiError::notAuthenticated();
            }
            $result = ($route['handler'])($request, $this, $route['params']);

            return match (true) {
                $result instanceof Response => $result,
                $result === null => Response::noContent(),
                default => Response::json($result),
            };
        } catch (ApiError $e) {
            return Response::error($e);
        } catch (Throwable $e) {
            error_log(sprintf(
                'Flimmer API %s %s: %s: %s in %s:%d',
                $request->method,
                $request->path,
                $e::class,
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
            ));

            return Response::error(ApiError::internal());
        }
    }

    public function router(): Router
    {
        return $this->router;
    }

    /** @throws ApiError 503 if the app has not been set up */
    public function config(): AppConfig
    {
        if ($this->config === null) {
            if (AppConfig::fromEnvironment() === null && $this->paths->findConfig() === null) {
                throw ApiError::notSetUp();
            }
            $this->config = AppConfig::load($this->paths);
        }

        return $this->config;
    }

    /** Database connection, opened on first use. */
    public function db(): Db
    {
        return $this->db ??= new Db(Database::connect($this->config()->db()));
    }

    /** @return (Closure(): int)|null the clock of this API (tests move it) */
    public function clock(): ?Closure
    {
        return $this->clock;
    }

    /** Short commit hash of the deployed release, "dev" locally. */
    public function version(): string
    {
        $file = $this->paths->app() . '/VERSION';

        return is_file($file) ? trim((string) file_get_contents($file)) : 'dev';
    }

    /**
     * CSRF protection. The app and the API share one origin, and the session
     * cookie is SameSite=Strict. On top of that, state-changing requests are
     * rejected if the browser marks them as cross-site (Sec-Fetch-Site) or if
     * their Origin differs from the requested host. Requests without both
     * headers do not come from a browser and cannot carry a forged session.
     */
    public static function checkOrigin(Request $request): void
    {
        if (!$request->isStateChanging()) {
            return;
        }

        $site = $request->header('sec-fetch-site');
        if ($site !== null && $site !== 'same-origin') {
            throw ApiError::forbiddenOrigin();
        }

        $origin = $request->header('origin');
        if ($origin === null) {
            return;
        }
        $parts = parse_url($origin);
        $host = strtolower((string) $request->header('host'));
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || $host === '') {
            throw ApiError::forbiddenOrigin();
        }
        $originHost = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if ($originHost !== $host) {
            throw ApiError::forbiddenOrigin();
        }
    }
}
