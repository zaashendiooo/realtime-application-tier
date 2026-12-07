<?php

declare(strict_types=1);

/**
 * Router untuk PHP Built-in Development Server:
 * php -S localhost:8000 -t public public/router.php
 */
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uriPath = is_string($uriPath) ? $uriPath : '/';

if ($uriPath !== '/' && $uriPath !== '/router.php') {
    $targetFile = __DIR__ . $uriPath;
    if (is_file($targetFile)) {
        return false;
    }
}

require __DIR__ . '/index.php';
