<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$routes = [
    '/api/admin-config' => 'admin-config.php',
    '/api/tips' => 'tips.php',
    '/api/gifts' => 'gifts.php',
    '/api/referrals' => 'referrals.php',
    '/api/locations' => 'locations.php',
    '/api/platform' => 'platform.php',
    '/api/webhook' => 'webhook.php',
    '/api/admin' => 'admin.php',
    '/api/features' => 'features.php',
];

if (isset($routes[$path])) {
    require __DIR__ . '/public_html/api/' . $routes[$path];
    return true;
}

return false;