<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Set of documented fields that were missing or null in a provider response.
 */
final readonly class SchemaFlags
{
    private function __construct(public int $bits) {}

    public static function none(): self
    {
        return new self(0);
    }

    public static function missing(DocumentedField ...$fields): self
    {
        $bits = 0;
        foreach ($fields as $field) {
            $bits |= $field->value;
        }

        return new self($bits);
    }

    public function isMissing(DocumentedField $field): bool
    {
        return 0 !== ($this->bits & $field->value);
    }

    public function isEmpty(): bool
    {
        return 0 === $this->bits;
    }
}
