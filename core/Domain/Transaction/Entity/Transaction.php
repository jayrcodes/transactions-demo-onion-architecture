<?php

namespace Core\Domain\Transaction\Entity;

use Core\Domain\Shared\ValueObject\Money;
use Core\Domain\Transaction\ValueObject\TransactionId;
use Core\Domain\Transaction\Exception\InvalidTransactionException;

final readonly class Transaction
{
    private readonly \DateTimeImmutable $createdAt;
    private readonly \DateTimeImmutable $updatedAt;

    public function __construct(
        private TransactionId $id,
        private string $description,
        private Money $amount,
        private \DateTimeImmutable $transactionDate,
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $updatedAt = null
    ) {
        $this->validateDescription($description);

        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->updatedAt = $updatedAt ?? new \DateTimeImmutable();
    }

    public static function fromRepository(
        TransactionId $id,
        string $description,
        Money $amount,
        \DateTimeImmutable $transactionDate,
        \DateTimeImmutable $createdAt,
        \DateTimeImmutable $updatedAt
    ): self {
        return new self($id, $description, $amount, $transactionDate, $createdAt, $updatedAt);
    }

    public static function create(
        TransactionId $id,
        string $description,
        Money $amount,
        \DateTimeImmutable $transactionDate
    ): self {
        return new self($id, $description, $amount, $transactionDate);
    }

    private function validateDescription(string $description): void
    {
        if (empty(trim($description))) {
            throw new InvalidTransactionException('Description cannot be empty');
        }

        if (strlen($description) > 500) {
            throw new InvalidTransactionException('Description cannot exceed 500 characters');
        }
    }

    public function withUpdatedDetails(string $description, Money $amount, \DateTimeImmutable $transactionDate): self
    {
        $this->validateDescription($description);

        return new self(
            $this->id,
            $description,
            $amount,
            $transactionDate,
            $this->createdAt,
            new \DateTimeImmutable()
        );
    }

    public function getId(): TransactionId
    {
        return $this->id;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getAmount(): Money
    {
        return $this->amount;
    }

    public function getTransactionDate(): \DateTimeImmutable
    {
        return $this->transactionDate;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id->getValue(),
            'description' => $this->description,
            'amount' => $this->amount->toArray(),
            'transaction_date' => $this->transactionDate->format('Y-m-d'),
            'created_at' => $this->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $this->updatedAt->format('Y-m-d H:i:s'),
        ];
    }
}