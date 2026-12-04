<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

if (($_SERVER['REDIRECT_SIMRS_BARE_PUBLIC'] ?? null) === '1') {
    $parts = explode('?', $_SERVER['REQUEST_URI'], 2);
    if (preg_match('~^/(?:[A-Za-z0-9._-]+/)*public$~D', $parts[0]) === 1) {
        header('Location: '.$parts[0].'/'.(isset($parts[1]) ? '?'.$parts[1] : ''), true, 308);

        return;
    }
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
