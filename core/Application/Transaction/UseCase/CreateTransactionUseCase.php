<?php

namespace Core\Application\Transaction\UseCase;

use Core\Application\Transaction\DTO\CreateTransactionDTO;
use Core\Application\Transaction\DTO\TransactionResponseDTO;
use Core\Application\Transaction\Repository\TransactionRepositoryInterface;
use Core\Domain\Shared\ValueObject\Money;
use Core\Domain\Transaction\Entity\Transaction;
use Core\Domain\Transaction\ValueObject\TransactionId;

class CreateTransactionUseCase
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository
    ) {}

    public function execute(CreateTransactionDTO $dto): TransactionResponseDTO
    {
        $transaction = new Transaction(
            id: TransactionId::generate(),
            description: $dto->description,
            amount: new Money($dto->amount, $dto->currency),
            transactionDate: new \DateTimeImmutable($dto->transactionDate)
        );

        $this->transactionRepository->save($transaction);

        return TransactionResponseDTO::fromEntity($transaction);
    }
}