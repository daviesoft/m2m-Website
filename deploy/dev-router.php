<?php
// LOCAL TESTING ONLY: lets the admin page run under `php -S` without Apache's password.
// Usage (from the site folder):  php -S localhost:8000 deploy/dev-router.php
// The /deploy folder is blocked by the Apache config, so this never runs on the live site.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/admin')) {
    $_SERVER['PHP_AUTH_USER'] = 'local-test';
    chdir(dirname(__DIR__) . '/admin');
    require dirname(__DIR__) . '/admin/index.php';
    return true;
}
return false; // serve everything else normally
