<?php

// Router for PHP's built-in development server.
// Start with: php -S 127.0.0.1:8000 -t public public/router.php

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Never expose dotfiles, the router itself, or traversal paths.
if (
    $path === '/router.php'
    || str_contains($path, '..')
    || preg_match('#(^|/)\.#', $path)
) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not found';
    return true;
}

// The API keeps its single front controller.
if (str_starts_with($path, '/api/')) {
    require __DIR__ . '/index.php';
    return true;
}

// Let the built-in server serve real static files.
if ($path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}

// Everything else is the portal shell.
if ($path === '/' || $path === '/index.html' || $path === '/portal.html') {
    header('Content-Type: text/html; charset=UTF-8');
    readfile(__DIR__ . '/portal.html');
    return true;
}

http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
echo 'Not found';
return true;
