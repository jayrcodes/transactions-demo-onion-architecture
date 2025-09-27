# Onion Architecture Guidelines

## Overview

This document provides comprehensive guidelines for implementing Onion Architecture (also known as Clean Architecture or Hexagonal Architecture) in this Laravel application. The architecture promotes separation of concerns, testability, and maintainability by organizing code into distinct layers with clear dependencies.

## Core Principles

1. **Dependency Rule**: Dependencies only point inward. Inner layers know nothing about outer layers.
2. **Domain-Centric**: Business logic is at the center, independent of frameworks and infrastructure.
3. **Testability**: Each layer can be tested independently with appropriate mocks/stubs.
4. **Framework Independence**: Business logic doesn't depend on Laravel or any other framework.
5. **Database Independence**: Business rules don't know about database implementation details.

## Architecture Layers

### 1. Domain Layer (Core) - Innermost
Located in: `core/Domain/`

The heart of the application containing enterprise business rules and entities.

#### Components:
- **Entities**: Core business objects with business rules
- **Value Objects**: Immutable objects representing concepts
- **Domain Events**: Events that occur within the domain
- **Domain Services**: Business logic that doesn't belong to a single entity
- **Specifications**: Business rules for filtering/validation

#### Example Entity:
```php
// core/Domain/Transaction/Entity/Transaction.php
namespace Core\Domain\Transaction\Entity;

class Transaction
{
    private string $id;
    private Money $amount;
    private TransactionStatus $status;
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $id,
        Money $amount,
        TransactionStatus $status
    ) {
        $this->validateAmount($amount);
        $this->id = $id;
        $this->amount = $amount;
        $this->status = $status;
        $this->createdAt = new \DateTimeImmutable();
    }

    private function validateAmount(Money $amount): void
    {
        if ($amount->isNegative()) {
            throw new InvalidTransactionException('Transaction amount cannot be negative');
        }
    }

    public function approve(): void
    {
        if (!$this->status->isPending()) {
            throw new InvalidTransactionStateException('Only pending transactions can be approved');
        }
        $this->status = TransactionStatus::approved();
    }
}
```

#### Example Value Object:
```php
// core/Domain/Shared/ValueObject/Money.php
namespace Core\Domain\Shared\ValueObject;

final class Money
{
    private float $amount;
    private string $currency;

    public function __construct(float $amount, string $currency = 'USD')
    {
        $this->amount = $amount;
        $this->currency = $currency;
    }

    public function add(Money $other): Money
    {
        if ($this->currency !== $other->currency) {
            throw new CurrencyMismatchException();
        }
        return new Money($this->amount + $other->amount, $this->currency);
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }
}
```

### 2. Application Layer
Located in: `core/Application/`

Contains application-specific business rules and orchestrates the flow of data.

#### Components:
- **Use Cases**: Application-specific business rules
- **DTOs**: Data Transfer Objects for input/output
- **Interfaces**: Port interfaces for infrastructure services
- **Application Services**: Orchestrate use cases
- **Command/Query Handlers**: CQRS pattern implementation

#### Example Use Case:
```php
// core/Application/Transaction/UseCase/CreateTransactionUseCase.php
namespace Core\Application\Transaction\UseCase;

class CreateTransactionUseCase
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository,
        private PaymentGatewayInterface $paymentGateway,
        private EventDispatcherInterface $eventDispatcher
    ) {}

    public function execute(CreateTransactionDTO $dto): TransactionResponseDTO
    {
        // Create domain entity
        $transaction = new Transaction(
            id: Uuid::generate(),
            amount: new Money($dto->amount, $dto->currency),
            status: TransactionStatus::pending()
        );

        // Process payment through gateway
        $paymentResult = $this->paymentGateway->process($transaction);

        if ($paymentResult->isSuccessful()) {
            $transaction->approve();
        }

        // Persist transaction
        $this->transactionRepository->save($transaction);

        // Dispatch domain events
        $this->eventDispatcher->dispatch(
            new TransactionCreatedEvent($transaction)
        );

        return TransactionResponseDTO::fromEntity($transaction);
    }
}
```

#### Example Repository Interface:
```php
// core/Application/Transaction/Repository/TransactionRepositoryInterface.php
namespace Core\Application\Transaction\Repository;

interface TransactionRepositoryInterface
{
    public function find(string $id): ?Transaction;
    public function save(Transaction $transaction): void;
    public function findByStatus(TransactionStatus $status): array;
    public function delete(string $id): void;
}
```

### 3. Infrastructure Layer
Located in: `core/Infrastructure/`

Contains all external dependencies and framework-specific code.

#### Components:
- **Repository Implementations**: Database persistence
- **External Service Integrations**: APIs, payment gateways, etc.
- **Framework Configurations**: Laravel-specific configurations
- **Messaging**: Queue implementations, event broadcasting
- **Persistence Models**: Eloquent models

#### Example Repository Implementation:
```php
// core/Infrastructure/Persistence/Repository/EloquentTransactionRepository.php
namespace Core\Infrastructure\Persistence\Repository;

use App\Models\Transaction as EloquentTransaction;

class EloquentTransactionRepository implements TransactionRepositoryInterface
{
    public function find(string $id): ?Transaction
    {
        $model = EloquentTransaction::find($id);

        if (!$model) {
            return null;
        }

        return $this->toDomainEntity($model);
    }

    public function save(Transaction $transaction): void
    {
        $model = EloquentTransaction::updateOrCreate(
            ['id' => $transaction->getId()],
            $this->toEloquentArray($transaction)
        );
    }

    private function toDomainEntity(EloquentTransaction $model): Transaction
    {
        return new Transaction(
            id: $model->id,
            amount: new Money($model->amount, $model->currency),
            status: new TransactionStatus($model->status)
        );
    }

    private function toEloquentArray(Transaction $transaction): array
    {
        return [
            'id' => $transaction->getId(),
            'amount' => $transaction->getAmount()->getValue(),
            'currency' => $transaction->getAmount()->getCurrency(),
            'status' => $transaction->getStatus()->getValue(),
            'created_at' => $transaction->getCreatedAt(),
        ];
    }
}
```

#### Example External Service:
```php
// core/Infrastructure/Payment/StripePaymentGateway.php
namespace Core\Infrastructure\Payment;

use Stripe\StripeClient;

class StripePaymentGateway implements PaymentGatewayInterface
{
    private StripeClient $stripe;

    public function __construct()
    {
        $this->stripe = new StripeClient(config('services.stripe.secret'));
    }

    public function process(Transaction $transaction): PaymentResult
    {
        try {
            $charge = $this->stripe->charges->create([
                'amount' => $transaction->getAmount()->getValueInCents(),
                'currency' => $transaction->getAmount()->getCurrency(),
                'source' => 'tok_visa', // Would come from request
            ]);

            return PaymentResult::success($charge->id);
        } catch (\Exception $e) {
            return PaymentResult::failure($e->getMessage());
        }
    }
}
```

### 4. Presentation Layer (Outermost)
Located in: `app/Http/` (Laravel's default)

Handles HTTP requests, responses, and user interface concerns.

#### Components:
- **Controllers**: Handle HTTP requests
- **Requests**: Validation and input formatting
- **Resources**: API response formatting
- **Middleware**: Cross-cutting concerns

#### Example Controller:
```php
// app/Http/Controllers/Api/TransactionController.php
namespace App\Http\Controllers\Api;

use Core\Application\Transaction\UseCase\CreateTransactionUseCase;
use Core\Application\Transaction\DTO\CreateTransactionDTO;

class TransactionController extends Controller
{
    public function __construct(
        private CreateTransactionUseCase $createTransactionUseCase
    ) {}

    public function store(CreateTransactionRequest $request)
    {
        $dto = new CreateTransactionDTO(
            amount: $request->input('amount'),
            currency: $request->input('currency', 'USD'),
            description: $request->input('description')
        );

        $result = $this->createTransactionUseCase->execute($dto);

        return response()->json($result->toArray(), 201);
    }
}
```

## Directory Structure

```
project-root/
├── core/                           # Core business logic (Onion Architecture)
│   ├── Domain/                     # Domain Layer (innermost)
│   │   ├── Transaction/
│   │   │   ├── Entity/
│   │   │   ├── ValueObject/
│   │   │   ├── Event/
│   │   │   ├── Exception/
│   │   │   └── Service/
│   │   └── Shared/                 # Shared domain components
│   │       ├── ValueObject/
│   │       └── Specification/
│   ├── Application/                # Application Layer
│   │   ├── Transaction/
│   │   │   ├── UseCase/
│   │   │   ├── DTO/
│   │   │   ├── Repository/        # Repository interfaces
│   │   │   ├── Service/           # Application service interfaces
│   │   │   └── Command/
│   │   └── Shared/
│   │       ├── Interface/
│   │       └── Exception/
│   └── Infrastructure/             # Infrastructure Layer
│       ├── Persistence/
│       │   ├── Repository/        # Repository implementations
│       │   └── Model/             # Eloquent models
│       ├── Payment/               # External payment services
│       ├── Messaging/             # Queue/Event implementations
│       └── Provider/              # Laravel service providers
├── app/                            # Laravel application (Presentation Layer)
│   ├── Http/
│   │   ├── Controllers/
│   │   ├── Requests/
│   │   ├── Resources/
│   │   └── Middleware/
│   └── Providers/
├── database/
├── routes/
└── tests/
    ├── Unit/                       # Unit tests for domain/application
    │   ├── Domain/
    │   └── Application/
    ├── Integration/                # Integration tests
    └── Feature/                    # Feature/End-to-end tests
```

## Dependency Injection Configuration

### Service Provider Setup
```php
// core/Infrastructure/Provider/CoreServiceProvider.php
namespace Core\Infrastructure\Provider;

use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bind repository interfaces to implementations
        $this->app->bind(
            \Core\Application\Transaction\Repository\TransactionRepositoryInterface::class,
            \Core\Infrastructure\Persistence\Repository\EloquentTransactionRepository::class
        );

        // Bind external service interfaces
        $this->app->bind(
            \Core\Application\Payment\PaymentGatewayInterface::class,
            \Core\Infrastructure\Payment\StripePaymentGateway::class
        );

        // Register use cases
        $this->app->singleton(
            \Core\Application\Transaction\UseCase\CreateTransactionUseCase::class,
            function ($app) {
                return new CreateTransactionUseCase(
                    $app->make(TransactionRepositoryInterface::class),
                    $app->make(PaymentGatewayInterface::class),
                    $app->make(EventDispatcherInterface::class)
                );
            }
        );
    }
}
```

### Register in Laravel
```php
// config/app.php
'providers' => [
    // ...
    Core\Infrastructure\Provider\CoreServiceProvider::class,
],
```

## Testing Strategy

### 1. Domain Layer Tests
Test business logic without any dependencies.

```php
// tests/Unit/Domain/Transaction/Entity/TransactionTest.php
class TransactionTest extends TestCase
{
    public function test_transaction_cannot_have_negative_amount(): void
    {
        $this->expectException(InvalidTransactionException::class);

        new Transaction(
            id: 'test-id',
            amount: new Money(-100, 'USD'),
            status: TransactionStatus::pending()
        );
    }

    public function test_can_approve_pending_transaction(): void
    {
        $transaction = new Transaction(
            id: 'test-id',
            amount: new Money(100, 'USD'),
            status: TransactionStatus::pending()
        );

        $transaction->approve();

        $this->assertTrue($transaction->getStatus()->isApproved());
    }
}
```

### 2. Application Layer Tests
Test use cases with mocked dependencies.

```php
// tests/Unit/Application/Transaction/UseCase/CreateTransactionUseCaseTest.php
class CreateTransactionUseCaseTest extends TestCase
{
    private CreateTransactionUseCase $useCase;
    private MockObject $repositoryMock;
    private MockObject $paymentGatewayMock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repositoryMock = $this->createMock(TransactionRepositoryInterface::class);
        $this->paymentGatewayMock = $this->createMock(PaymentGatewayInterface::class);

        $this->useCase = new CreateTransactionUseCase(
            $this->repositoryMock,
            $this->paymentGatewayMock,
            $this->createMock(EventDispatcherInterface::class)
        );
    }

    public function test_creates_transaction_successfully(): void
    {
        $dto = new CreateTransactionDTO(
            amount: 100.00,
            currency: 'USD',
            description: 'Test transaction'
        );

        $this->paymentGatewayMock
            ->expects($this->once())
            ->method('process')
            ->willReturn(PaymentResult::success('charge_123'));

        $this->repositoryMock
            ->expects($this->once())
            ->method('save');

        $result = $this->useCase->execute($dto);

        $this->assertInstanceOf(TransactionResponseDTO::class, $result);
        $this->assertEquals('approved', $result->status);
    }
}
```

### 3. Integration Tests
Test infrastructure implementations with real dependencies.

```php
// tests/Integration/Infrastructure/Repository/EloquentTransactionRepositoryTest.php
class EloquentTransactionRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EloquentTransactionRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new EloquentTransactionRepository();
    }

    public function test_can_save_and_retrieve_transaction(): void
    {
        $transaction = new Transaction(
            id: 'test-id',
            amount: new Money(100, 'USD'),
            status: TransactionStatus::pending()
        );

        $this->repository->save($transaction);
        $retrieved = $this->repository->find('test-id');

        $this->assertNotNull($retrieved);
        $this->assertEquals($transaction->getId(), $retrieved->getId());
    }
}
```

## Best Practices

### 1. Dependency Flow
- ✅ Domain → Nothing (no dependencies)
- ✅ Application → Domain
- ✅ Infrastructure → Application, Domain
- ✅ Presentation → Application
- ❌ Domain → Application (violates dependency rule)
- ❌ Application → Infrastructure (use interfaces instead)

### 2. Entity Design
- Keep entities focused on business logic
- Use value objects for complex attributes
- Implement domain validation in entities
- Avoid anemic domain models

### 3. Use Case Design
- One use case per business operation
- Keep use cases thin (orchestration only)
- Return DTOs, not domain entities
- Handle transaction boundaries

### 4. Repository Pattern
- Define interfaces in Application layer
- Implement in Infrastructure layer
- Return domain entities, not Eloquent models
- Keep queries simple (use Query Objects for complex queries)

### 5. Error Handling
- Create domain-specific exceptions
- Handle business rule violations in domain
- Use application exceptions for use case errors
- Transform to HTTP exceptions in controllers

### 6. Event Handling
```php
// Domain events should be immutable
class TransactionApprovedEvent
{
    public function __construct(
        public readonly string $transactionId,
        public readonly float $amount,
        public readonly \DateTimeImmutable $approvedAt
    ) {}
}
```

### 7. Command/Query Separation (CQRS)
```php
// Command for write operations
class CreateTransactionCommand
{
    public function __construct(
        public readonly float $amount,
        public readonly string $currency
    ) {}
}

// Query for read operations
class GetTransactionsByStatusQuery
{
    public function __construct(
        public readonly string $status,
        public readonly int $limit = 10
    ) {}
}
```

## PHP 8.4 Modern Syntax Implementation

This codebase leverages PHP 8.4's modern features to create clean, immutable, and type-safe domain objects. This section documents our implementation approach using final readonly classes with constructor property promotion.

### Core Features Used

#### 1. Final Readonly Classes
All domain entities and value objects are implemented as `final readonly` classes for true immutability:

```php
// ✅ Modern PHP 8.4 approach
final readonly class Transaction
{
    // Properties are implicitly readonly and immutable
}

// ❌ Old mutable approach
class Transaction
{
    private string $id;
    private Money $amount;
    // Mutable properties that can be changed
}
```

#### 2. Constructor Property Promotion
Combines property declaration with constructor parameters for cleaner syntax:

```php
// ✅ PHP 8.4 Constructor Property Promotion
final readonly class TransactionId
{
    public function __construct(private string $value)
    {
        if (empty($value)) {
            throw new InvalidTransactionIdException('Transaction ID cannot be empty');
        }
    }
}

// ❌ Traditional verbose approach
final readonly class TransactionId
{
    private readonly string $value;

    public function __construct(string $value)
    {
        if (empty($value)) {
            throw new InvalidTransactionIdException('Transaction ID cannot be empty');
        }
        $this->value = $value;
    }
}
```

#### 3. Default Constructor Values with Readonly
Handling timestamps and computed values in readonly classes:

```php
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

        // Set defaults during construction only
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->updatedAt = $updatedAt ?? new \DateTimeImmutable();
    }
}
```

### Domain Layer Implementation

#### Entity Pattern with Factory Methods

```php
// core/Domain/Transaction/Entity/Transaction.php
namespace Core\Domain\Transaction\Entity;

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

    // Factory method for new entities
    public static function create(
        TransactionId $id,
        string $description,
        Money $amount,
        \DateTimeImmutable $transactionDate
    ): self {
        return new self($id, $description, $amount, $transactionDate);
    }

    // Factory method for repository reconstruction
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

    // Immutable update method
    public function withUpdatedDetails(
        string $description,
        Money $amount,
        \DateTimeImmutable $transactionDate
    ): self {
        $this->validateDescription($description);

        return new self(
            $this->id,
            $description,
            $amount,
            $transactionDate,
            $this->createdAt,
            new \DateTimeImmutable()  // New updated timestamp
        );
    }

    // Getters remain the same
    public function getId(): TransactionId { return $this->id; }
    public function getDescription(): string { return $this->description; }
    public function getAmount(): Money { return $this->amount; }
    public function getTransactionDate(): \DateTimeImmutable { return $this->transactionDate; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
```

#### Value Object Pattern

```php
// core/Domain/Transaction/ValueObject/TransactionId.php
namespace Core\Domain\Transaction\ValueObject;

final readonly class TransactionId
{
    public function __construct(private string $value)
    {
        if (empty($value)) {
            throw new InvalidTransactionIdException('Transaction ID cannot be empty');
        }
    }

    public static function generate(): self
    {
        return new self((string) \Illuminate\Support\Str::uuid());
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function equals(TransactionId $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
```

#### Money Value Object with Validation

```php
// core/Domain/Shared/ValueObject/Money.php
namespace Core\Domain\Shared\ValueObject;

final readonly class Money
{
    private readonly float $amount;

    public function __construct(
        float $amount,
        private string $currency = 'USD'
    ) {
        if ($amount < 0) {
            throw new InvalidMoneyException('Amount cannot be negative');
        }

        // Round amount during construction
        $this->amount = round($amount, 2);
    }

    public function getAmount(): float
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function equals(Money $other): bool
    {
        return $this->amount === $other->amount &&
               $this->currency === $other->currency;
    }

    public function add(Money $other): Money
    {
        $this->assertSameCurrency($other);
        return new Money($this->amount + $other->amount, $this->currency);
    }

    public function subtract(Money $other): Money
    {
        $this->assertSameCurrency($other);
        $newAmount = $this->amount - $other->amount;

        if ($newAmount < 0) {
            throw new InvalidMoneyException('Result cannot be negative');
        }

        return new Money($newAmount, $this->currency);
    }
}
```

### Application Layer Adaptation

#### Use Cases with Immutable Entities

```php
// core/Application/Transaction/UseCase/UpdateTransactionUseCase.php
namespace Core\Application\Transaction\UseCase;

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

        // ✅ Immutable update approach
        $updatedTransaction = $transaction->withUpdatedDetails(
            description: $dto->description,
            amount: new Money($dto->amount, $dto->currency),
            transactionDate: new \DateTimeImmutable($dto->transactionDate)
        );

        $this->transactionRepository->save($updatedTransaction);

        return TransactionResponseDTO::fromEntity($updatedTransaction);
    }
}
```

### Infrastructure Layer Integration

#### Repository Pattern with Readonly Entities

```php
// core/Infrastructure/Persistence/Repository/EloquentTransactionRepository.php
namespace Core\Infrastructure\Persistence\Repository;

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

    public function save(Transaction $transaction): void
    {
        EloquentTransaction::updateOrCreate(
            ['id' => $transaction->getId()->getValue()],
            $this->toEloquentArray($transaction)
        );
    }

    private function toDomainEntity(EloquentTransaction $model): Transaction
    {
        // ✅ Use repository factory method for existing entities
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
```

### Exception Handling

```php
// Note: Exception classes cannot be readonly when extending non-readonly classes
namespace Core\Domain\Transaction\Exception;

final class InvalidTransactionException extends \DomainException
{
    // Keep as final class, not readonly, due to inheritance constraint
}
```

### Testing Readonly Classes

#### Unit Testing

```php
// tests/Unit/Domain/Transaction/Entity/TransactionTest.php
class TransactionTest extends TestCase
{
    public function test_transaction_is_immutable(): void
    {
        $id = new TransactionId('test-id');
        $money = new Money(100, 'USD');
        $date = new \DateTimeImmutable();

        $transaction = Transaction::create($id, 'Original', $money, $date);
        $updated = $transaction->withUpdatedDetails('Updated', $money, $date);

        // Original remains unchanged
        $this->assertEquals('Original', $transaction->getDescription());
        $this->assertEquals('Updated', $updated->getDescription());

        // Different instances
        $this->assertNotSame($transaction, $updated);
    }

    public function test_factory_methods_work_correctly(): void
    {
        $id = new TransactionId('test-id');
        $money = new Money(100, 'USD');
        $date = new \DateTimeImmutable('2023-01-01');
        $createdAt = new \DateTimeImmutable('2023-01-01 10:00:00');
        $updatedAt = new \DateTimeImmutable('2023-01-01 11:00:00');

        // Test create factory
        $newTransaction = Transaction::create($id, 'New', $money, $date);
        $this->assertInstanceOf(Transaction::class, $newTransaction);

        // Test repository factory
        $existingTransaction = Transaction::fromRepository($id, 'Existing', $money, $date, $createdAt, $updatedAt);
        $this->assertEquals($createdAt, $existingTransaction->getCreatedAt());
        $this->assertEquals($updatedAt, $existingTransaction->getUpdatedAt());
    }
}
```

### Benefits of This Approach

#### 1. **True Immutability**
- Objects cannot be modified after creation
- Thread-safe by design
- Prevents accidental state changes

#### 2. **Type Safety**
- All properties are strictly typed
- Constructor validation ensures valid state
- No runtime property assignment errors

#### 3. **Memory Efficiency**
- Readonly properties use less memory
- Compiler optimizations for immutable objects
- Reduced garbage collection overhead

#### 4. **Functional Programming Support**
- Encourages pure functions
- Easier to reason about data flow
- Better composability

#### 5. **Testing Benefits**
- Predictable object behavior
- No need to mock readonly objects
- Clear state isolation between tests

### Common Patterns and Solutions

#### Pattern 1: Handling Computed Properties
```php
final readonly class Transaction
{
    private readonly \DateTimeImmutable $createdAt;

    public function __construct(
        private TransactionId $id,
        ?\DateTimeImmutable $createdAt = null
    ) {
        // Compute during construction
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }
}
```

#### Pattern 2: Factory Methods for Different Contexts
```php
// For new entities
Transaction::create($id, $description, $amount, $date);

// For repository reconstruction
Transaction::fromRepository($id, $description, $amount, $date, $createdAt, $updatedAt);

// For updates (returns new instance)
$updated = $transaction->withUpdatedDetails($newDescription, $newAmount, $newDate);
```

#### Pattern 3: Repository Integration
```php
// Always use factory methods in repositories
return Transaction::fromRepository(/* all fields including timestamps */);

// Save includes all readonly properties
$this->toEloquentArray($transaction); // includes timestamps
```

### Migration Checklist

When converting existing classes to PHP 8.4 readonly:

- [ ] Add `final readonly` keywords to class declaration
- [ ] Convert properties to constructor parameters with `private` visibility
- [ ] Handle computed properties during construction only
- [ ] Replace mutation methods with `with*` methods that return new instances
- [ ] Update use cases to handle immutable updates
- [ ] Add factory methods for different creation contexts
- [ ] Update repositories to use appropriate factory methods
- [ ] Update tests to verify immutability
- [ ] Ensure exception classes don't use `readonly` if extending non-readonly classes

### Performance Considerations

#### Memory Usage
- Readonly properties consume less memory per instance
- Immutable objects reduce memory fragmentation
- Better cache locality for readonly data

#### CPU Performance
- Constructor validation happens once per object
- No runtime property assignment overhead
- Compiler optimizations for readonly access

#### Trade-offs
- Creating new instances for updates uses more memory temporarily
- Functional approach may require learning curve for teams
- Debugging immutable objects requires different strategies

## Migration Guide from Traditional MVC

### Step 1: Identify Domain Entities
- Extract business logic from Eloquent models
- Create pure PHP domain entities
- Move validation to domain layer

### Step 2: Create Use Cases
- Extract business logic from controllers
- Create use case classes for each operation
- Define DTOs for input/output

### Step 3: Define Repository Interfaces
- Create interfaces in Application layer
- Implement using existing Eloquent models
- Gradually refactor data access patterns

### Step 4: Refactor Controllers
- Remove business logic
- Call use cases instead
- Handle only HTTP concerns

### Step 5: Add Tests
- Start with domain unit tests
- Add use case tests with mocks
- Create integration tests for repositories

## Common Pitfalls to Avoid

1. **Framework Coupling in Domain**
   - ❌ Using Eloquent models as entities
   - ❌ Using Laravel validation in domain
   - ✅ Pure PHP classes with business logic

2. **Anemic Domain Models**
   - ❌ Entities with only getters/setters
   - ✅ Entities with business behavior

3. **Fat Use Cases**
   - ❌ Business logic in use cases
   - ✅ Use cases only orchestrate

4. **Leaking Infrastructure**
   - ❌ Returning Eloquent models from repositories
   - ✅ Converting to domain entities

5. **Violating Dependency Rule**
   - ❌ Domain depending on application
   - ✅ Dependencies pointing inward

## Command Reference

### Create New Entity
```bash
# Create a new domain entity
php artisan make:entity {name} --domain={domain}
```

### Create Use Case
```bash
# Create a new use case
php artisan make:usecase {name} --domain={domain}
```

### Create Repository
```bash
# Create repository interface and implementation
php artisan make:repository {name} --domain={domain}
```

## Resources

- [Clean Architecture by Robert C. Martin](https://blog.cleancoder.com/uncle-bob/2012/08/13/the-clean-architecture.html)
- [Domain-Driven Design by Eric Evans](https://domainlanguage.com/ddd/)
- [Implementing Domain-Driven Design by Vaughn Vernon](https://www.amazon.com/Implementing-Domain-Driven-Design-Vaughn-Vernon/dp/0321834577)

## Quick Reference Checklist

Before implementing a feature, ensure:
- [ ] Domain entities are free from framework dependencies
- [ ] Use cases only orchestrate, not implement business logic
- [ ] Repository interfaces are defined in Application layer
- [ ] Infrastructure implementations are isolated
- [ ] Dependencies flow inward only
- [ ] DTOs are used for data transfer between layers
- [ ] Tests are written for each layer appropriately
- [ ] Domain events are dispatched for important state changes
- [ ] Error handling follows the layer's responsibility
- [ ] Controllers only handle HTTP concerns