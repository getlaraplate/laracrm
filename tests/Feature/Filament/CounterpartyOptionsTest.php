<?php

declare(strict_types=1);

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Laraplate\Core\Tests\Stubs\Filament\SchemaHarnessComponent;
use Laraplate\CRM\Filament\Resources\Contacts\Schemas\ContactForm;
use Laraplate\CRM\Filament\Support\CounterpartyOptions;
use Laraplate\CRM\Models\Counterparty;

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

it('treats percent and underscore in the search as literal characters', function (): void {
    Counterparty::factory()->create(['name' => 'Plain Srl']);
    $literal = Counterparty::factory()->create(['name' => '100%_Srl']);

    expect(CounterpartyOptions::search('%'))->toBe([$literal->id => '100%_Srl'])
        ->and(CounterpartyOptions::search('_'))->toBe([$literal->id => '100%_Srl']);
});

it('wires the contact select without static options and resolves a saved value beyond the first page', function (): void {
    foreach (range(1, 60) as $number) {
        Counterparty::factory()->create(['name' => sprintf('Party %02d', $number)]);
    }

    $schema = ContactForm::configure(Schema::make(new SchemaHarnessComponent));
    $select = collect($schema->getComponents(withHidden: true))
        ->first(static fn (Component $component): bool => $component instanceof Select && $component->getName() === 'counterparty_ids');
    $last = Counterparty::query()->where('name', 'Party 60')->sole();

    expect($select->isPreloaded())->toBeFalse()
        ->and($select->getOptions())->toBe([])
        ->and(CounterpartyOptions::search(''))->not->toHaveKey($last->id)
        ->and($select->getOptionLabels(withDefaults: false))->toBe([]);

    $select->state([$last->id]);

    expect($select->getOptionLabels())->toBe([$last->id => 'Party 60']);
});
