<?php

// Router for `php -S` used by SourcesAndSinksTest (HttpSource over real cURL).
$path  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = [];
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
header('Content-Type: application/json');

echo match ($path) {
    '/pages'   => json_encode(['data' => [['p' => (int) ($query['page'] ?? 0)]], 'more' => (int) ($query['page'] ?? 0) < 3]),
    '/stuck'   => json_encode(['data' => [['x' => 1]], 'next' => 'same-cursor']),
    '/redirect' => (static function (): string {
        http_response_code(302);
        header('Location: /pages?page=1');
        return '{}';
    })(),
    '/secret'  => (static function (): string {
        http_response_code(500);
        return '{}';
    })(),
    default    => (static function (): string {
        http_response_code(404);
        return '{}';
    })(),
};
