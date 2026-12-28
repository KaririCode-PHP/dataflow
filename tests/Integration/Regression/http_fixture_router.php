<?php

// Router for `php -S` used by SourcesAndSinksTest and HttpSourceTest.
$path  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = [];
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
header('Content-Type: application/json');

echo match ($path) {
    '/pages'   => json_encode(['data' => [['p' => (int) ($query['page'] ?? 0)]], 'more' => (int) ($query['page'] ?? 0) < 3]),
    '/stuck'   => json_encode(['data' => [['x' => 1]], 'next' => 'same-cursor']),
    '/scalar'  => '5',
    '/echo'    => json_encode([[
        'uri'     => $_SERVER['REQUEST_URI'],
        'headers' => array_intersect_key(array_change_key_case(getallheaders()), ['accept' => 1, 'x-tenant' => 1]),
    ]]),
    '/multiple' => (static function (): string {
        http_response_code(300);
        return '[{"body":"of the choice"}]';
    })(),
    '/slow' => (static function (): string {
        sleep(3);
        return '[]';
    })(),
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
