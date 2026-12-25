<?php

declare(strict_types=1);

/*
 * Common entry for all PHP entry points (public/*.php, app/bin/*.php).
 * Loads the Composer autoloader and sets the defaults the app relies on.
 */

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    exit("vendor/autoload.php missing. Run `composer install`.\n");
}
require $autoload;

// Timestamps are UTC everywhere; calendar logic for the cron job uses Europe/Berlin explicitly.
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
