<?php

namespace Core\Application\Transaction\UseCase;

use Core\Application\Transaction\DTO\TransactionResponseDTO;
use Core\Application\Transaction\Repository\TransactionRepositoryInterface;
use Core\Domain\Transaction\ValueObject\TransactionId;

class GetTransactionUseCase
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository
    ) {}

    public function execute(string $id): TransactionResponseDTO
    {
        $transactionId = new TransactionId($id);
        $transaction = $this->transactionRepository->find($transactionId);

        if ($transaction === null) {
            throw new \DomainException('Transaction not found');
        }

        return TransactionResponseDTO::fromEntity($transaction);
    }
}