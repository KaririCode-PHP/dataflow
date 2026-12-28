<?php

// Run by HttpServer::answering(): port and the base64 of the bytes that answer every request.
[, $port, $response] = $argv;
$server = stream_socket_server("tcp://127.0.0.1:{$port}");

while (true) {
    $client = @stream_socket_accept($server, 60);

    if ($client === false) {
        exit;
    }

    stream_set_timeout($client, 2);
    do {
        $line = fgets($client);
    } while ($line !== false && $line !== "\r\n");

    @fwrite($client, base64_decode($response));
    fclose($client);
}
