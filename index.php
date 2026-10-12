<?php

$productionPublic = __DIR__.'/../xplora/current/public';
$publicDirectory = is_file($productionPublic.'/index.php') ? $productionPublic : __DIR__.'/public';
$requestPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

if (preg_match('~(?:^|/)\.(?!well-known(?:/|$))|^/(?:app|bootstrap|config|database|resources|routes|vendor|tests|scripts|public|node_modules)(?:/|$)~i', $requestPath)) {
    http_response_code(403);
    exit;
}

$assetRequest = preg_match('~^/build/assets/.+\.(?:js|css|woff2?|ttf|otf|png|jpe?g|gif|svg|webp|ico|map)$~i', $requestPath)
    || in_array($requestPath, ['/mascot.jpg', '/favicon.ico', '/robots.txt'], true);

if ($assetRequest) {
    $assetDirectories = [$publicDirectory];
    if ($publicDirectory === $productionPublic && str_starts_with($requestPath, '/build/assets/')) {
        $assetDirectories = [...$assetDirectories, ...(glob(__DIR__.'/../xplora/releases/*/public', GLOB_ONLYDIR) ?: [])];
    }
    $assetPath = false;
    foreach ($assetDirectories as $directory) {
        $publicRoot = realpath($directory);
        $candidate = realpath($directory.$requestPath);
        if ($publicRoot !== false && $candidate !== false && is_file($candidate)
            && str_starts_with($candidate, $publicRoot.DIRECTORY_SEPARATOR)) {
            $assetPath = $candidate;
            break;
        }
    }

    if ($assetPath === false) {
        http_response_code(404);
        exit;
    }

    if (! in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        http_response_code(405);
        exit;
    }

    $contentType = match (strtolower(pathinfo($assetPath, PATHINFO_EXTENSION))) {
        'js' => 'application/javascript', 'css' => 'text/css', 'woff' => 'font/woff',
        'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
        'map' => 'application/json', default => 'text/plain',
    };
    header('Content-Type: '.$contentType);
    header('Content-Length: '.filesize($assetPath));
    header('X-Content-Type-Options: nosniff');
    header(str_starts_with($requestPath, '/build/assets/')
        ? 'Cache-Control: public, max-age=31536000, immutable'
        : 'Cache-Control: public, max-age=3600');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        readfile($assetPath);
    }
    exit;
}

if (! is_file($publicDirectory.'/index.php')) {
    http_response_code(503);
    header('Retry-After: 30');
    exit('Application deployment is being prepared.');
}

require $publicDirectory.'/index.php';
