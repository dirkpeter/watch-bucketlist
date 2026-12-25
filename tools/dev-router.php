<?php

declare(strict_types=1);

/*
 * Router for PHP's built-in server, which ignores .htaccess:
 *   php -S localhost:8000 -t public tools/dev-router.php
 * Sends /api/... to the API front controller, everything else to the file system.
 */

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/api' || str_starts_with($path, '/api/')) {
    require dirname(__DIR__) . '/public/api/index.php';

    return true;
}

return false;
