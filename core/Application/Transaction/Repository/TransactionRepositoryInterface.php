<?php

namespace Core\Application\Transaction\Repository;

use Core\Domain\Transaction\Entity\Transaction;
use Core\Domain\Transaction\ValueObject\TransactionId;

interface TransactionRepositoryInterface
{
    public function find(TransactionId $id): ?Transaction;

    public function findAll(): array;

    public function save(Transaction $transaction): void;

    public function delete(TransactionId $id): void;

    public function exists(TransactionId $id): bool;
}