<?php

/**
 * PostfixAdmin Clean URL Front Controller.
 *
 * Configure your web server (Nginx/Apache) to route non-static requests here
 * and set $CONF['clean_urls'] = 'YES'; in config.local.php.
 * See DOCUMENTS/CLEAN_URLS.md for web server examples.
 */

// Allow PHP's built-in development server (`php -S`) to serve static non-PHP files strictly within public/
if (PHP_SAPI === 'cli-server') {
    $reqPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $publicRoot = realpath(__DIR__);
    $candidate = realpath(__DIR__ . '/' . ltrim($reqPath, '/'));
    if (
        $publicRoot !== false
        && $candidate !== false
        && strpos($candidate, $publicRoot . DIRECTORY_SEPARATOR) === 0
        && is_file($candidate)
        && strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'php'
    ) {
        return false;
    }
}

require_once __DIR__ . '/../model/Router.php';

// Read optional uncommented base_url_path without requiring full bootstrap (allows /setup and unconfigured / to work)
$basePath = '';
if (is_file(__DIR__ . '/../config.local.php')) {
    $localSnippet = @file_get_contents(__DIR__ . '/../config.local.php');
    if (is_string($localSnippet)) {
        $basePath = Router::extractBaseUrlPathFromSnippet($localSnippet);
    }
}

$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$requestPath = (string) (parse_url($requestUri, PHP_URL_PATH) ?: '/');

$route = Router::resolve($requestPath, $basePath);

if ($route === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '404 Not Found';
    exit;
}

// mARTdesign: users area switched off by $CONF['users_area'] = 'NO' in config.local.php
// (common.php checks it again with the full configuration)
if ($route['user_context'] && isset($localSnippet) && is_string($localSnippet)
    && Router::isUsersAreaDisabledInSnippet($localSnippet)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '404 Not Found';
    exit;
}

$targetDir = $route['user_context'] ? (__DIR__ . '/users') : __DIR__;
$targetFile = $targetDir . '/' . $route['script'];

if (!is_file($targetFile)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '404 Not Found';
    exit;
}

// mARTdesign (22/12/2026): the old addresses of the screens whose identity now lives in the path
// ("/virtual?domain=...&tab=...", "/edit/mailbox?edit=...") answer 301 with the new one, so bookmarks
// and saved links keep working (DOCUMENTS/CLEAN_URLS.md). Only GET and HEAD: a form post is never redirected.
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'GET' || $method === 'HEAD') {
    $canonical = Router::canonicalRedirect($route['script'], $route['params'], $_GET, $requestUri, $basePath);
    if ($canonical !== null) {
        header('Cache-Control: no-store'); // browsers keep a 301 forever: this one can still be undone
        header('Location: ' . $canonical, true, 301);
        exit;
    }
}

// Populate route parameters (e.g. /edit/mailbox -> $_GET['table'] = 'mailbox', and $_POST['table'] on POST).
// mARTdesign: on GET the path wins over the query (the canonical address never has both).
$isPost = $method === 'POST';
foreach ($route['params'] as $paramKey => $paramVal) {
    $_GET[$paramKey] = $paramVal;
    if ($isPost && !isset($_POST[$paramKey])) {
        $_POST[$paramKey] = $paramVal;
    }
    if (!isset($_REQUEST[$paramKey])) {
        $_REQUEST[$paramKey] = $paramVal;
    }
}

// Register Location header rewriter so redirects stay on clean URLs
Router::registerLocationRewriter($route['user_context'], $basePath);

// Preserve relative include semantics for scripts in public/ and public/users/
chdir($targetDir);
require $targetFile;
