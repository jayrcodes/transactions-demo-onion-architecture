<?php

namespace Core\Domain\Transaction\ValueObject;

use Core\Domain\Transaction\Exception\InvalidTransactionIdException;

final readonly class TransactionId
{
    public function __construct(private string $value)
    {
        if (empty($value)) {
            throw new InvalidTransactionIdException('Transaction ID cannot be empty');
        }
    }

    public static function generate(): self
    {
        return new self((string) \Illuminate\Support\Str::uuid());
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function equals(TransactionId $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}