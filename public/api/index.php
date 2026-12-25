<?php

declare(strict_types=1);

/*
 * Front controller of the API: every request below /api/ ends up here
 * (public/api/.htaccess on the server, tools/dev-router.php locally).
 * The code lives in app/ outside the docroot.
 */

require dirname(__DIR__, 2) . '/app/bootstrap.php';

(new Flimmer\Api(Flimmer\Paths::detect()))->run();
