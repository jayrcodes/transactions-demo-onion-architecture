<?php

namespace Core\Application\Transaction\DTO;

use Core\Domain\Transaction\Entity\Transaction;

class TransactionResponseDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $description,
        public readonly float $amount,
        public readonly string $currency,
        public readonly string $transactionDate,
        public readonly string $createdAt,
        public readonly string $updatedAt
    ) {}

    public static function fromEntity(Transaction $transaction): self
    {
        return new self(
            id: $transaction->getId()->getValue(),
            description: $transaction->getDescription(),
            amount: $transaction->getAmount()->getAmount(),
            currency: $transaction->getAmount()->getCurrency(),
            transactionDate: $transaction->getTransactionDate()->format('Y-m-d'),
            createdAt: $transaction->getCreatedAt()->format('Y-m-d H:i:s'),
            updatedAt: $transaction->getUpdatedAt()->format('Y-m-d H:i:s')
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'description' => $this->description,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'transaction_date' => $this->transactionDate,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}