<?php

namespace Core\Infrastructure\Provider;

use Illuminate\Support\ServiceProvider;
use Core\Application\Transaction\Repository\TransactionRepositoryInterface;
use Core\Infrastructure\Persistence\Repository\EloquentTransactionRepository;
use Core\Application\Transaction\UseCase\CreateTransactionUseCase;
use Core\Application\Transaction\UseCase\UpdateTransactionUseCase;
use Core\Application\Transaction\UseCase\DeleteTransactionUseCase;
use Core\Application\Transaction\UseCase\GetTransactionUseCase;
use Core\Application\Transaction\UseCase\ListTransactionsUseCase;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind repository interfaces to implementations
        $this->app->bind(
            TransactionRepositoryInterface::class,
            EloquentTransactionRepository::class
        );

        // Register use cases
        $this->app->singleton(CreateTransactionUseCase::class, function ($app) {
            return new CreateTransactionUseCase(
                $app->make(TransactionRepositoryInterface::class)
            );
        });

        $this->app->singleton(UpdateTransactionUseCase::class, function ($app) {
            return new UpdateTransactionUseCase(
                $app->make(TransactionRepositoryInterface::class)
            );
        });

        $this->app->singleton(DeleteTransactionUseCase::class, function ($app) {
            return new DeleteTransactionUseCase(
                $app->make(TransactionRepositoryInterface::class)
            );
        });

        $this->app->singleton(GetTransactionUseCase::class, function ($app) {
            return new GetTransactionUseCase(
                $app->make(TransactionRepositoryInterface::class)
            );
        });

        $this->app->singleton(ListTransactionsUseCase::class, function ($app) {
            return new ListTransactionsUseCase(
                $app->make(TransactionRepositoryInterface::class)
            );
        });
    }

    public function boot(): void
    {
        //
    }
}