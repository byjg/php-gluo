# Finite State Machine: byjg/statemachine

`byjg/statemachine` provides a lightweight stateless FSM. The machine itself holds no
mutable state — you store and load the current state name yourself (e.g., a `status` DB column).

Install: `composer require "byjg/statemachine"`

---

## Core concepts

```
enum           — the states: a machine's states are exactly the cases of one enum
Transition     — a directed edge between two states; optionally guarded by a condition
                 and carrying an action (side effect)
FiniteStateMachine — the graph; validates and drives transitions
```

The library is **stateless**. Your code must:
1. Persist the current state name (e.g., a VARCHAR `status` column)
2. Load it, ask the machine to act on it, get back the next state
3. Persist the new state name, then call `process()` on that state to run the transition's action

All classes and interfaces are in `ByJG\StateMachine` (no `Interfaces` sub-namespace).

---

## Building the machine

### The states: an enum

A pure enum or a string-backed enum. A state is named by the case value (string-backed) or
the case name, compared uppercased.

```php
enum OrderStatus: string
{
    case DRAFT    = 'DRAFT';
    case PENDING  = 'PENDING';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
    case CLOSED   = 'CLOSED';
}
```

### Simple form (pairs)

Pass the enum and `[from, to]` pairs to `createMachine()`. Each end is an enum case or its
name; a state that is not a case of the enum throws `TransitionException` when the machine is built:

```php
use ByJG\StateMachine\FiniteStateMachine;

$machine = FiniteStateMachine::createMachine(OrderStatus::class, [
    [OrderStatus::DRAFT,    OrderStatus::PENDING],
    ['PENDING',  'APPROVED'],
    ['PENDING',  'REJECTED'],
    ['APPROVED', 'CLOSED'],
    ['REJECTED', 'CLOSED'],
])->throwErrorIfCannotTransition();
```

Each entry is `[from, to, condition?, action?, name?, priority?]`. The condition and the action
are an instance or a class name implementing `TransitionConditionInterface` /
`TransitionActionInterface` (a closure is not accepted). A class name is built with
`new $class()`, or by the resolver passed as the third argument (`[$container, 'get']`).

### Manual form (conditions and actions)

`TransitionConditionInterface::canTransition(?array $data): bool` decides whether a move is
allowed and must have no side effects. `TransitionActionInterface::execute(State $from, State $to, ?array $data): void`
is the side effect (email, audit log); it runs only when you call `process()` on the state the
transition produced:

```php
use ByJG\StateMachine\{FiniteStateMachine, State, Transition, TransitionActionInterface, TransitionConditionInterface};

$managerApproved = new class implements TransitionConditionInterface {
    public function canTransition(?array $data): bool {
        return ($data['manager_approved'] ?? false) === true;
    }
};
$notify = new class implements TransitionActionInterface {
    public function execute(State $from, State $to, ?array $data): void {
        // send the email
    }
};

$machine = FiniteStateMachine::createMachine(OrderStatus::class)
    ->addTransition(Transition::create(OrderStatus::PENDING, OrderStatus::APPROVED, $managerApproved, $notify))
    ->addTransition(Transition::create(OrderStatus::PENDING, OrderStatus::REJECTED))
    ->throwErrorIfCannotTransition();
```

> `Transition::create($from, $to, $condition, $action)` is a static factory — equivalent to `new Transition(...)`.

---

## Performing a transition (workflow case)

```php
// The state name from the DB
$current = $order->getStatus();   // e.g. 'PENDING'

if ($machine->canTransition($current, OrderStatus::APPROVED, $data)) {
    $next = $machine->transition($current, OrderStatus::APPROVED, $data);
    $order->setStatus($next->getState());   // persist 'APPROVED'
    $orderRepo->save($order);
    $next->process();                       // then run the transition's action
}
```

`transition()` returns the `State` reached, or `null` when the move is not allowed (or throws
`TransitionException` after `throwErrorIfCannotTransition()`). `$state->getState()` returns the
state name in uppercase.

---

## autoTransitionFrom — classification / routing

`autoTransitionFrom` is designed for **classification**: given data, determine which state
applies. The pattern uses a virtual origin state (a case such as `'__VOID__'`). Every domain
state is reachable from it via a condition; the machine picks the first matching one, in the
order the transitions were added (`selectWith(new Selector\HighestPriority())` or
`new Selector\RejectAmbiguous()` changes that policy).

```php
use ByJG\StateMachine\{FiniteStateMachine, Transition, TransitionConditionInterface};

enum Stock: string
{
    case Start      = '__VOID__';
    case InStock    = 'IN_STOCK';
    case LastUnits  = 'LAST_UNITS';
    case OutOfStock = 'OUT_OF_STOCK';
}

$machine = FiniteStateMachine::createMachine(Stock::class)
    ->addTransition(Transition::create(Stock::Start, Stock::InStock, new class implements TransitionConditionInterface {
        public function canTransition(?array $data): bool {
            return $data['qty'] >= $data['min_stock'];
        }
    }))
    ->addTransition(Transition::create(Stock::Start, Stock::LastUnits, new class implements TransitionConditionInterface {
        public function canTransition(?array $data): bool {
            return $data['qty'] > 0 && $data['qty'] < $data['min_stock'];
        }
    }))
    ->addTransition(Transition::create(Stock::Start, Stock::OutOfStock, new class implements TransitionConditionInterface {
        public function canTransition(?array $data): bool {
            return $data['qty'] === 0;
        }
    }));

// Classify stock status from current quantities
$result = $machine->autoTransitionFrom(Stock::Start, ['qty' => 30, 'min_stock' => 20]);
// → State('IN_STOCK')

$result = $machine->autoTransitionFrom(Stock::Start, ['qty' => 10, 'min_stock' => 20]);
// → State('LAST_UNITS')

$result = $machine->autoTransitionFrom(Stock::Start, ['qty' => 0,  'min_stock' => 20]);
// → State('OUT_OF_STOCK')

// No matching transition → null
$result = $machine->autoTransitionFrom(Stock::LastUnits, ['qty' => 0, 'min_stock' => 20]);
// → null  (no outgoing transitions from LAST_UNITS)
```

**When to use each:**

| Approach | Use when |
|---|---|
| `transition($from, $to, $data)` | You know the target state (workflow: approve, reject, close) |
| `autoTransitionFrom($from, $data)` | Data determines the next state (classification, routing, recalculation) |

---

## DI registration

Each machine is a named singleton. Use a descriptive string key — not the class name —
because a project can have multiple machines:

```php
// config/dev/05-services.php
use ByJG\Config\DependencyInjection as DI;
use ByJG\StateMachine\FiniteStateMachine;

'OrderStateMachine' => DI::bind(FiniteStateMachine::class)
    ->withFactoryMethod('createMachine', [
        OrderStatus::class,
        [
            ['DRAFT',    'PENDING'],
            ['PENDING',  'APPROVED'],
            ['PENDING',  'REJECTED'],
            ['APPROVED', 'CLOSED'],
            ['REJECTED', 'CLOSED'],
        ],
    ])
    ->withMethodCall('throwErrorIfCannotTransition')
    ->toSingleton(),
```

> `withFactoryMethod('createMachine', $args)` passes `$args` as the argument list:
> the enum class first, then the transition list.
> `withMethodCall` calls an instance method on the result — here `throwErrorIfCannotTransition()`.

Retrieve it anywhere:

```php
use ByJG\Config\Config;

$machine = Config::get('OrderStateMachine');
```

---

## Inspecting the machine

```php
$machine->isInitialState(OrderStatus::DRAFT);    // true — no incoming transitions
$machine->isFinalState(OrderStatus::CLOSED);     // true — no outgoing transitions
$machine->possibleTransitions(OrderStatus::PENDING);  // Transition[]
```

---

## Quick reference

| Goal | Code |
|---|---|
| Build from pairs | `FiniteStateMachine::createMachine(MyEnum::class, [['A','B'],['B','C']])` |
| Pair with condition/action | `['A', 'B', $condition, $action]` (instances or class names) |
| Side effect of a move | `TransitionActionInterface`, run by `$state->process()` |
| Create transition | `Transition::create($from, $to, $condition, $action)` |
| Multiple sources | `Transition::createMultiple([$s1, $s2], $dest, $cond, $action)` |
| Throw on invalid | `->throwErrorIfCannotTransition()` |
| DI registration | `DI::bind(FiniteStateMachine::class)->withFactoryMethod('createMachine',[MyEnum::class, [...]])->withMethodCall('throwErrorIfCannotTransition')->toSingleton()` |
| Retrieve from DI | `Config::get('MyStateMachine')` |
| Get State object | `$machine->state('STATE_NAME')` (or an enum case) |
| Get state name | `$state->getState()` (returns uppercase) |
| Perform transition | `$machine->transition($from, $to, $data)` → next `State\|null` |
| Classify from data | `$machine->autoTransitionFrom($voidState, $data)` → `State\|null` |
| Check transition | `$machine->canTransition($from, $to, $data)` → `bool` |
| Is initial/final | `$machine->isInitialState($s)` / `$machine->isFinalState($s)` |
