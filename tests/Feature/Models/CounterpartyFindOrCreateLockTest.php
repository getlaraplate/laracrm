<?php

declare(strict_types=1);

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Modules\CRM\Models\Counterparty;

it('creates one counterparty when the same identity is attached twice', function (): void {
    $attributes = ['name' => 'Acme S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'it 0123456789'];

    $first = Counterparty::attachOrCreate($attributes);
    $second = Counterparty::attachOrCreate([...$attributes, 'vat_number' => 'IT0123456789']);

    expect($second->is($first))->toBeTrue()
        ->and(Counterparty::query()->withTrashed()->count())->toBe(1);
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

it('shares the lock key of identities that normalize to the same subject', function (): void {
    expect(Counterparty::identityLockKey(['fiscal_country' => 'it', 'vat_number' => 'IT 01 23']))
        ->toBe(Counterparty::identityLockKey(['fiscal_country' => 'IT', 'vat_number' => 'it0123']))
        ->not->toBe(Counterparty::identityLockKey(['fiscal_country' => 'DE', 'vat_number' => 'IT0123']));
});
