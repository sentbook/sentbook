<?php

declare(strict_types=1);

// Sends requests with the production client factory. Usage: client.php <url>...
// Runs as a separate process, because the trusted test CA can be set only with "-d curl.cainfo=".

use App\Provider\Http\HttpFailure;
use App\Provider\Http\OutboundHttpClientFactory;
use App\Provider\ProviderCredential;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? null;
if (!is_array($arguments)) {
    exit(2);
}

foreach (array_slice($arguments, 1) as $url) {
    if (!is_string($url) || 1 !== preg_match('~\A(https://[^/]+)/~', $url, $match)) {
        exit(2);
    }

    try {
        $response = (new OutboundHttpClientFactory())
            ->create([$match[1]])
            ->request('GET', $url, credential: new ProviderCredential('synthetic-secret-value'));
        echo $response->status, ' ', $response->body, "\n";
    } catch (HttpFailure $failure) {
        echo 'failed ', $failure->reason->value, "\n";
        // Everything an error handler could write about the failure.
        fwrite(STDERR, (string) $failure . print_r($failure, true));
    }
}
