<?php

declare(strict_types=1);

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Laraplate\CRM\Models\Counterparty;

/**
 * Whether another owner could take the identity lock now; a lock it takes is given back at once.
 *
 * @param  array<string, mixed>  $attributes
 */
function crm_identity_lock_is_free(array $attributes): bool
{
    $probe = Cache::lock('crm:counterparty:' . Counterparty::identityLockKey($attributes), 1);

    if (! $probe->get()) {
        return false;
    }

    $probe->release();

    return true;
}

it('refuses a competitor that looks up the identity between the lookup and the insert', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $attributes = ['name' => 'Acme S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'it 0123456789'];
    $competitorRefused = false;
    $competitorRan = false;

    // The competitor runs while the first caller is about to insert: its lookup misses the row not written
    // yet, so without the lock it would insert a duplicate.
    Counterparty::creating(static function () use ($attributes, &$competitorRefused, &$competitorRan): void {
        if ($competitorRan) {
            return;
        }

        $competitorRan = true;

        try {
            Counterparty::attachOrCreate([...$attributes, 'vat_number' => 'IT0123456789']);
        } catch (LockTimeoutException) {
            $competitorRefused = true;
        }
    });

    $first = Counterparty::attachOrCreate($attributes);

    expect($competitorRefused)->toBeTrue()
        ->and(Counterparty::query()->withTrashed()->count())->toBe(1)
        ->and(Counterparty::attachOrCreate($attributes)->is($first))->toBeTrue();
});

it('holds the identity lock around the lookup and the insert', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $attributes = ['name' => 'Acme S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'IT0123456789'];
    $competitor = Cache::lock('crm:counterparty:' . Counterparty::identityLockKey($attributes), 10);
    $competitor->get();

    try {
        expect(fn (): Counterparty => Counterparty::attachOrCreate($attributes))->toThrow(LockTimeoutException::class)
            ->and(Counterparty::query()->withTrashed()->count())->toBe(0);
    } finally {
        $competitor->release();
    }

    expect(Counterparty::attachOrCreate($attributes)->exists)->toBeTrue();
});

it('keeps the identity lock until the outermost transaction commits', function (): void {
    $attributes = ['name' => 'Acme S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'IT0123456789'];
    $heldInside = [];

    (new Counterparty)->getConnection()->transaction(static function () use ($attributes, &$heldInside): void {
        (new Counterparty)->getConnection()->transaction(static function () use ($attributes): void {
            Counterparty::findOrCreateByFiscalIdentity($attributes);
        });

        $heldInside[] = ! crm_identity_lock_is_free($attributes);
    });

    expect($heldInside)->toBe([true])
        ->and(crm_identity_lock_is_free($attributes))->toBeTrue();
});

it('releases the identity lock when the transaction rolls back', function (): void {
    $attributes = ['name' => 'Acme S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'IT0123456789'];

    try {
        (new Counterparty)->getConnection()->transaction(static function () use ($attributes): void {
            Counterparty::findOrCreateByFiscalIdentity($attributes);

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect(crm_identity_lock_is_free($attributes))->toBeTrue()
        ->and(Counterparty::query()->withTrashed()->count())->toBe(0);
});

it('releases the identity lock at once when the lookup or the insert throws', function (): void {
    $attributes = ['name' => 'Acme S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'IT0123456789'];
    Counterparty::creating(static function (): void {
        throw new RuntimeException('insert refused');
    });
    $freeAfterFailure = [];

    (new Counterparty)->getConnection()->transaction(static function () use ($attributes, &$freeAfterFailure): void {
        try {
            Counterparty::findOrCreateByFiscalIdentity($attributes);
        } catch (RuntimeException) {
        }

        $freeAfterFailure[] = crm_identity_lock_is_free($attributes);
    });

    expect($freeAfterFailure)->toBe([true]);
});

it('lets the transaction holding the identity lock find or create that identity again', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $attributes = ['name' => 'Acme S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'IT0123456789'];

    [$first, $second] = (new Counterparty)->getConnection()->transaction(static fn (): array => [
        Counterparty::findOrCreateByFiscalIdentity($attributes),
        Counterparty::findOrCreateByFiscalIdentity($attributes),
    ]);

    expect($second->is($first))->toBeTrue()
        ->and(Counterparty::query()->withTrashed()->count())->toBe(1)
        ->and(crm_identity_lock_is_free($attributes))->toBeTrue();
});

it('shares the lock key of identities that normalize to the same subject', function (): void {
    expect(Counterparty::identityLockKey(['fiscal_country' => 'it', 'vat_number' => 'IT 01 23']))
        ->toBe(Counterparty::identityLockKey(['fiscal_country' => 'IT', 'vat_number' => 'it0123']))
        ->not->toBe(Counterparty::identityLockKey(['fiscal_country' => 'DE', 'vat_number' => 'IT0123']));
});

it('reads only a string or an integer as a fiscal identifier', function (float|bool $identifier): void {
    expect(Counterparty::identityLockKey(['name' => 'Acme', 'vat_number' => $identifier, 'tax_id' => $identifier]))
        ->toBe(Counterparty::identityLockKey(['name' => 'Acme']));
})->with([
    'float' => [123.0],
    'bool' => [true],
]);

it('reads an integer fiscal identifier as its digits', function (): void {
    expect(Counterparty::identityLockKey(['vat_number' => 123]))
        ->toBe(Counterparty::identityLockKey(['vat_number' => '123']));
});

/**
 * Runs the callback on the counterparty connection with the test transaction closed, then reopens it.
 *
 * @param  Closure(Illuminate\Database\Connection): void  $callback
 */
function crm_without_test_transaction(Closure $callback): void
{
    $connection = new Counterparty()->getConnection();
    $levels = $connection->transactionLevel();
    $connection->rollBack(0);

    try {
        $callback($connection);
    } finally {
        for ($level = 0; $level < $levels; $level++) {
            $connection->beginTransaction();
        }
    }
}

/**
 * @param  list<array{query: string}>  $queries
 * @return list<string>
 */
function crm_counterparty_selects(array $queries): array
{
    return array_values(array_filter(
        array_map(static fn (array $query): string => mb_strtolower($query['query']), $queries),
        static fn (string $sql): bool => str_starts_with($sql, 'select') && str_contains($sql, 'from `crm_counterparties`'),
    ));
}

it('reads the lookups with for update inside a transaction', function (): void {
    $connection = new Counterparty()->getConnection();
    $connection->setQueryGrammar(new Illuminate\Database\Query\Grammars\MySqlGrammar($connection));

    try {
        $queries = $connection->pretend(static function (): void {
            Counterparty::attachOrCreate(['name' => 'Acme S.r.l.', 'vat_number' => 'IT0123456789', 'tax_id' => 'TX1']);
        });
    } finally {
        $connection->useDefaultQueryGrammar();
    }

    $selects = crm_counterparty_selects($queries);

    expect($connection->transactionLevel())->toBeGreaterThan(0)
        ->and($selects)->not->toBeEmpty();

    foreach ($selects as $select) {
        expect($select)->toEndWith('for update');
    }
});

it('does not lock the lookups for update outside a transaction', function (): void {
    crm_without_test_transaction(static function (Illuminate\Database\Connection $connection): void {
        $connection->setQueryGrammar(new Illuminate\Database\Query\Grammars\MySqlGrammar($connection));

        try {
            $queries = $connection->pretend(static function (): void {
                Counterparty::attachOrCreate(['name' => 'Acme S.r.l.', 'vat_number' => 'IT0123456789']);
            });
        } finally {
            $connection->useDefaultQueryGrammar();
        }

        $selects = crm_counterparty_selects($queries);

        expect($selects)->not->toBeEmpty();

        foreach ($selects as $select) {
            expect($select)->not->toContain('for update');
        }
    });
});

it('takes the lock when a retained marker outlives its transaction', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $attributes = ['name' => 'Acme S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'IT0123456789'];
    $name = 'crm:counterparty:' . Counterparty::identityLockKey($attributes);

    $property = new ReflectionProperty(Counterparty::class, 'retainedIdentityLocks');
    $property->setValue(null, [$name => now()->getTimestamp() + 60]);
    $competitor = Cache::lock($name, 10);
    $competitor->get();

    try {
        crm_without_test_transaction(static function () use ($attributes): void {
            expect(fn (): Counterparty => Counterparty::attachOrCreate($attributes))->toThrow(LockTimeoutException::class);
        });
    } finally {
        $competitor->release();
        $property->setValue(null, []);
    }
});
