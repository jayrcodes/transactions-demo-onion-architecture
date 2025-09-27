<?php

namespace Core\Application\Transaction\UseCase;

use Core\Application\Transaction\DTO\TransactionResponseDTO;
use Core\Application\Transaction\Repository\TransactionRepositoryInterface;

class ListTransactionsUseCase
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository
    ) {}

    public function execute(): array
    {
        $transactions = $this->transactionRepository->findAll();

        return array_map(
            fn($transaction) => TransactionResponseDTO::fromEntity($transaction),
            $transactions
        );
    }
}