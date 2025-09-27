<?php

namespace Core\Infrastructure\Persistence\Repository;

use App\Models\Transaction as EloquentTransaction;
use Core\Application\Transaction\Repository\TransactionRepositoryInterface;
use Core\Domain\Shared\ValueObject\Money;
use Core\Domain\Transaction\Entity\Transaction;
use Core\Domain\Transaction\ValueObject\TransactionId;

class EloquentTransactionRepository implements TransactionRepositoryInterface
{
    public function find(TransactionId $id): ?Transaction
    {
        $model = EloquentTransaction::find($id->getValue());

        if (!$model) {
            return null;
        }

        return $this->toDomainEntity($model);
    }

    public function findAll(): array
    {
        $models = EloquentTransaction::orderBy('transaction_date', 'desc')->get();

        return $models->map(fn($model) => $this->toDomainEntity($model))->toArray();
    }

    public function save(Transaction $transaction): void
    {
        EloquentTransaction::updateOrCreate(
            ['id' => $transaction->getId()->getValue()],
            $this->toEloquentArray($transaction)
        );
    }

    public function delete(TransactionId $id): void
    {
        EloquentTransaction::destroy($id->getValue());
    }

    public function exists(TransactionId $id): bool
    {
        return EloquentTransaction::where('id', $id->getValue())->exists();
    }

    private function toDomainEntity(EloquentTransaction $model): Transaction
    {
        return Transaction::fromRepository(
            id: new TransactionId($model->id),
            description: $model->description,
            amount: new Money((float) $model->amount, $model->currency),
            transactionDate: new \DateTimeImmutable($model->transaction_date->format('Y-m-d')),
            createdAt: new \DateTimeImmutable($model->created_at),
            updatedAt: new \DateTimeImmutable($model->updated_at)
        );
    }

    private function toEloquentArray(Transaction $transaction): array
    {
        return [
            'id' => $transaction->getId()->getValue(),
            'description' => $transaction->getDescription(),
            'amount' => $transaction->getAmount()->getAmount(),
            'currency' => $transaction->getAmount()->getCurrency(),
            'transaction_date' => $transaction->getTransactionDate()->format('Y-m-d'),
            'created_at' => $transaction->getCreatedAt()->format('Y-m-d H:i:s'),
            'updated_at' => $transaction->getUpdatedAt()->format('Y-m-d H:i:s'),
        ];
    }
}