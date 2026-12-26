<?php

declare(strict_types=1);

namespace App\Provider\Http;

/**
 * Why no usable response was received. Safe to log and to show to administrators.
 */
enum HttpFailureReason: string
{
    case Dns = 'dns';
    case Connect = 'connect';
    case Timeout = 'timeout';
    case Certificate = 'certificate';
    case HostName = 'host_name';
    case TlsHandshake = 'tls_handshake';
    case BodyTooLarge = 'body_too_large';
    case Other = 'other';

    /**
     * Derives the reason from the text of a libcurl error. The text itself is never kept,
     * because it can contain the request URL. An unknown text gives Other.
     */
    public static function fromTransportMessage(string $message): self
    {
        return match (1) {
            preg_match('/could not resolve/i', $message) => self::Dns,
            preg_match('/no alternative certificate subject name|does not match target host/i', $message) => self::HostName,
            preg_match('/certificate/i', $message) => self::Certificate,
            preg_match('/timed? ?out|timeout/i', $message) => self::Timeout,
            preg_match('/\b(?:SSL|TLS)\b|OpenSSL/i', $message) => self::TlsHandshake,
            preg_match('/failed to connect|could not connect|couldn\'t connect|connection refused/i', $message) => self::Connect,
            default => self::Other,
        };
    }
}
