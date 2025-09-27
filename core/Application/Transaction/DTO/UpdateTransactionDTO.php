<?php

namespace Core\Application\Transaction\DTO;

class UpdateTransactionDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $description,
        public readonly float $amount,
        public readonly string $transactionDate,
        public readonly string $currency = 'USD'
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            description: $data['description'],
            amount: (float) $data['amount'],
            transactionDate: $data['transaction_date'],
            currency: $data['currency'] ?? 'USD'
        );
    }
}