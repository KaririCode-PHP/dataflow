<?php

// Router for `php -S` used by HttpRedirectTest. /dir/go?to=URL redirects, /hops?left=N redirects
// N times; every other path answers with one record: its URI and the caller's headers.
header('Content-Type: application/json');

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/dir/go') {
    http_response_code(302);

    if (isset($_GET['to'])) {
        header('Location: ' . $_GET['to']);
    }

    echo '[{"body":"of the redirect"}]';

    return;
}

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/hops' && $_GET['left'] > 0) {
    http_response_code(302);
    header('location: ?left=' . ($_GET['left'] - 1));

    return;
}

$headers = array_change_key_case(getallheaders());

echo json_encode([[
    'uri'     => $_SERVER['REQUEST_URI'],
    'headers' => array_intersect_key($headers, ['authorization' => 1, 'cookie' => 1, 'x-api-key' => 1, 'x-cookie' => 1]),
]]);
