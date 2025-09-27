<?php

namespace Core\Application\Transaction\UseCase;

use Core\Application\Transaction\DTO\UpdateTransactionDTO;
use Core\Application\Transaction\DTO\TransactionResponseDTO;
use Core\Application\Transaction\Repository\TransactionRepositoryInterface;
use Core\Domain\Shared\ValueObject\Money;
use Core\Domain\Transaction\ValueObject\TransactionId;

class UpdateTransactionUseCase
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository
    ) {}

    public function execute(UpdateTransactionDTO $dto): TransactionResponseDTO
    {
        $transactionId = new TransactionId($dto->id);
        $transaction = $this->transactionRepository->find($transactionId);

        if ($transaction === null) {
            throw new \DomainException('Transaction not found');
        }

        $updatedTransaction = $transaction->withUpdatedDetails(
            description: $dto->description,
            amount: new Money($dto->amount, $dto->currency),
            transactionDate: new \DateTimeImmutable($dto->transactionDate)
        );

        $this->transactionRepository->save($updatedTransaction);

        return TransactionResponseDTO::fromEntity($updatedTransaction);
    }
}