<?php

namespace Core\Application\Transaction\UseCase;

use Core\Application\Transaction\Repository\TransactionRepositoryInterface;
use Core\Domain\Transaction\ValueObject\TransactionId;

class DeleteTransactionUseCase
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository
    ) {}

    public function execute(string $id): void
    {
        $transactionId = new TransactionId($id);

        if (!$this->transactionRepository->exists($transactionId)) {
            throw new \DomainException('Transaction not found');
        }

        $this->transactionRepository->delete($transactionId);
    }
}