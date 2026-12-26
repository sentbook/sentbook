<?php

declare(strict_types=1);

// Minimal HTTPS server for TLS tests. Usage: server.php <certificate-and-key.pem> <tls12|any> <log file>
// Prints its port, then answers every request. Each accepted TCP connection and request is logged.

$arguments = $_SERVER['argv'] ?? null;
if (!is_array($arguments) || !is_string($arguments[1] ?? null) || !is_string($arguments[2] ?? null) || !is_string($arguments[3] ?? null)) {
    exit(2);
}
[, $pem, $mode, $log] = $arguments;

$context = stream_context_create(['ssl' => ['local_cert' => $pem]]);
$server = stream_socket_server('tcp://127.0.0.1:0', $code, $message, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if (false === $server) {
    exit(3);
}

echo parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT), "\n";

$method = 'tls12' === $mode
    ? STREAM_CRYPTO_METHOD_TLSv1_2_SERVER
    : STREAM_CRYPTO_METHOD_TLSv1_2_SERVER | STREAM_CRYPTO_METHOD_TLSv1_3_SERVER;

while ($connection = @stream_socket_accept($server, 60)) {
    file_put_contents($log, "connection\n", FILE_APPEND);
    stream_set_timeout($connection, 5);

    if (true !== @stream_socket_enable_crypto($connection, true, $method)) {
        fclose($connection);

        continue;
    }

    $requestLine = (string) fgets($connection);
    if ('' === $requestLine) {
        // The client completed the handshake but refused the certificate.
        fclose($connection);

        continue;
    }

    do {
        $line = fgets($connection);
    } while (is_string($line) && "\r\n" !== $line);

    file_put_contents($log, 'request ' . trim($requestLine) . "\n", FILE_APPEND);

    $meta = stream_get_meta_data($connection);
    $body = $meta['crypto']['protocol'] ?? 'unknown';
    $status = str_contains($requestLine, ' /redirect ') ? "302 Found\r\nLocation: /target" : '200 OK';

    fwrite($connection, "HTTP/1.1 {$status}\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\n\r\n{$body}");
    fclose($connection);
}
