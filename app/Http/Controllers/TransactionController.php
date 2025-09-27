<?php

namespace App\Http\Controllers;

use Core\Application\Transaction\DTO\CreateTransactionDTO;
use Core\Application\Transaction\DTO\UpdateTransactionDTO;
use Core\Application\Transaction\UseCase\CreateTransactionUseCase;
use Core\Application\Transaction\UseCase\UpdateTransactionUseCase;
use Core\Application\Transaction\UseCase\DeleteTransactionUseCase;
use Core\Application\Transaction\UseCase\GetTransactionUseCase;
use Core\Application\Transaction\UseCase\ListTransactionsUseCase;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TransactionController extends Controller
{
    public function index(ListTransactionsUseCase $listTransactionsUseCase)
    {
        $transactions = $listTransactionsUseCase->execute();

        return Inertia::render('Transactions/Index', [
            'transactions' => array_map(fn($t) => $t->toArray(), $transactions)
        ]);
    }

    public function create()
    {
        return Inertia::render('Transactions/Create');
    }

    public function store(Request $request, CreateTransactionUseCase $createTransactionUseCase)
    {
        $request->validate([
            'description' => 'required|string|max:500',
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
            'currency' => 'sometimes|string|size:3'
        ]);

        $dto = CreateTransactionDTO::fromArray($request->all());
        $createTransactionUseCase->execute($dto);

        return redirect()->route('transactions.index')
            ->with('success', 'Transaction created successfully.');
    }

    public function edit($id, GetTransactionUseCase $getTransactionUseCase)
    {
        $transaction = $getTransactionUseCase->execute($id);

        return Inertia::render('Transactions/Edit', [
            'transaction' => $transaction->toArray()
        ]);
    }

    public function update(Request $request, $id, UpdateTransactionUseCase $updateTransactionUseCase)
    {
        $request->validate([
            'description' => 'required|string|max:500',
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
            'currency' => 'sometimes|string|size:3'
        ]);

        $data = $request->all();
        $data['id'] = $id;

        $dto = UpdateTransactionDTO::fromArray($data);
        $updateTransactionUseCase->execute($dto);

        return redirect()->route('transactions.index')
            ->with('success', 'Transaction updated successfully.');
    }

    public function destroy($id, DeleteTransactionUseCase $deleteTransactionUseCase)
    {
        $deleteTransactionUseCase->execute($id);

        return redirect()->route('transactions.index')
            ->with('success', 'Transaction deleted successfully.');
    }
}