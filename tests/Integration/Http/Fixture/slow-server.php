<?php

declare(strict_types=1);

// Plain HTTP server that answers one request after a delay. Usage: slow-server.php <delay in milliseconds>
// Prints its port. A negative delay means that connections are never answered.

$arguments = $_SERVER['argv'] ?? null;
$delay = is_array($arguments) && is_numeric($arguments[1] ?? null) ? (int) $arguments[1] : 0;

$server = stream_socket_server('tcp://127.0.0.1:0');
if (false === $server) {
    exit(3);
}

echo parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT), "\n";

$connection = stream_socket_accept($server, 60);
if (false === $connection) {
    exit(4);
}

if ($delay < 0) {
    sleep(60);
}

usleep(max(0, $delay) * 1000);
fread($connection, 8192);
fwrite($connection, "HTTP/1.1 200 OK\r\nContent-Length: 4\r\nConnection: close\r\n\r\nslow");
fclose($connection);
