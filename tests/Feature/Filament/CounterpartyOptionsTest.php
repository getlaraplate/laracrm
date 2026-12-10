<?php

declare(strict_types=1);

use Modules\CRM\Filament\Support\CounterpartyOptions;
use Modules\CRM\Models\Counterparty;

it('bounds the search to 50 counterparties ordered by name', function (): void {
    foreach (range(1, 60) as $number) {
        Counterparty::factory()->create(['name' => sprintf('Party %02d', $number)]);
    }

    $options = CounterpartyOptions::search('');

    expect($options)->toHaveCount(50)
        ->and(array_values($options)[0])->toBe('Party 01')
        ->and(array_values($options)[49])->toBe('Party 50');
});

it('narrows the search to the matching counterparties', function (): void {
    Counterparty::factory()->create(['name' => 'Alpha zz Srl']);
    Counterparty::factory()->create(['name' => 'Beta Srl']);

    expect(array_values(CounterpartyOptions::search('zz')))->toBe(['Alpha zz Srl']);
});

it('resolves labels for the held ids and a single label', function (): void {
    $first = Counterparty::factory()->create(['name' => 'First']);
    $second = Counterparty::factory()->create(['name' => 'Second']);
    Counterparty::factory()->create(['name' => 'Other']);

    expect(CounterpartyOptions::labels([$first->id, $second->id]))->toBe([$first->id => 'First', $second->id => 'Second'])
        ->and(CounterpartyOptions::labels([]))->toBe([])
        ->and(CounterpartyOptions::label($second->id))->toBe('Second')
        ->and(CounterpartyOptions::label(999999))->toBeNull();
});

it('does not offer soft deleted counterparties', function (): void {
    $gone = Counterparty::factory()->create(['name' => 'Gone']);
    $gone->delete();

    expect(CounterpartyOptions::search('Gone'))->toBe([]);
});
