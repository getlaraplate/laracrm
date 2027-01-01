<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Laraplate\Core\Filament\Support\UndeclaredComponents;
use Laraplate\Core\Support\PermissionName;
use Laraplate\Core\Tests\Support\BackofficeBrowser;
use Laraplate\CRM\Casts\LeadStatus;
use Laraplate\CRM\Filament\Pages\SalesPipelinePage;
use Laraplate\CRM\Filament\Resources\Counterparties\Pages\EditCounterparty;
use Laraplate\CRM\Filament\Resources\Counterparties\RelationManagers\ContactsRelationManager;
use Laraplate\CRM\Filament\Resources\Leads\LeadResource;
use Laraplate\CRM\Filament\Resources\Leads\Pages\ListLeads;
use Laraplate\CRM\Models\Contact;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\CRM\Models\Lead;
use Laraplate\CRM\Models\Opportunity;
use Livewire\Livewire;

/**
 * What the backoffice asks before it opens a page of the module or offers a button, for a person whose permissions are
 * on `web`, as `permission:refresh` creates them.
 */
it('has every resource, page and widget of the module say who may open it', function (): void {
    $panel = Filament::getPanel('admin');
    $components = array_filter(
        [...$panel->getResources(), ...$panel->getPages(), ...$panel->getWidgets()],
        static fn (string $class): bool => str_starts_with($class, 'Laraplate\\CRM\\'),
    );

    expect($components)->not->toBeEmpty()
        ->and(array_values(array_filter($components, UndeclaredComponents::contains(...))))->toBe([]);
});

it('opens the list of the leads to who may read them', function (): void {
    $user = BackofficeBrowser::signIn(new Lead);

    BackofficeBrowser::open(LeadResource::getUrl())->assertForbidden();
    BackofficeBrowser::grant($user, PermissionName::forClass(Lead::class, 'select'));
    BackofficeBrowser::open(LeadResource::getUrl())->assertOk();
});

it('opens the sales pipeline to who may read the opportunities', function (): void {
    $user = BackofficeBrowser::signIn(new Lead, 'select');

    BackofficeBrowser::open(SalesPipelinePage::getUrl())->assertForbidden();
    BackofficeBrowser::grant($user, PermissionName::forClass(Opportunity::class, 'select'));
    BackofficeBrowser::open(SalesPipelinePage::getUrl())->assertOk();
});

it('offers the conversion of a lead to who may update it and create the opportunity', function (): void {
    $lead = Lead::query()->create(['title' => 'Trade fair contact', 'status' => LeadStatus::Qualified]);
    $user = BackofficeBrowser::signIn($lead, 'select');

    foreach ([[Lead::class, 'update'], [Opportunity::class, 'insert']] as [$model, $operation]) {
        Livewire::test(ListLeads::class)->loadTable()->assertTableActionHidden('convert', $lead);
        BackofficeBrowser::grant($user, PermissionName::forClass($model, $operation));
    }

    Livewire::test(ListLeads::class)->loadTable()->assertTableActionVisible('convert', $lead);
});

it('writes the link of a contact for who may update the counterparty, as attaching does', function (): void {
    $counterparty = Counterparty::factory()->create();
    $contact = Contact::factory()->create();
    $counterparty->contacts()->attach($contact->getKey());
    $user = BackofficeBrowser::signIn($contact, 'select', 'update');
    BackofficeBrowser::grant($user, PermissionName::forClass(Counterparty::class, 'select'));
    $contacts = static fn () => Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $counterparty, 'pageClass' => EditCounterparty::class])->loadTable();

    $contacts()->assertTableActionHidden('edit', $contact);

    $user = BackofficeBrowser::signIn($contact, 'select');
    BackofficeBrowser::grant($user, PermissionName::forClass(Counterparty::class, 'select'), PermissionName::forClass(Counterparty::class, 'update'));

    $contacts()
        ->mountTableAction('edit', $contact)
        ->fillForm(['is_primary' => true])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($counterparty->contacts()->firstOrFail()->pivot->is_primary)->toBeTrue();
});
