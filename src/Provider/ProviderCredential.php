<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Decrypted provider API key. Exists only in the worker's memory (spec 10).
 *
 * Dumping, exporting to a string and serializing never reveal the secret.
 */
final readonly class ProviderCredential
{
    private \SensitiveParameterValue $secret;

    public function __construct(#[\SensitiveParameter] string $secret)
    {
        if ('' === $secret || 1 === preg_match('/[^\x21-\x7E]/', $secret)) {
            throw new \InvalidArgumentException('The provider credential is empty or contains invalid characters.');
        }

        $this->secret = new \SensitiveParameterValue($secret);
    }

    public function reveal(): string
    {
        $secret = $this->secret->getValue();
        \assert(\is_string($secret));

        return $secret;
    }

    /**
     * @return array{secret: string}
     */
    public function __debugInfo(): array
    {
        return ['secret' => '[redacted]'];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new \LogicException('Provider credentials must not be serialized.');
    }
}
