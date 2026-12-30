<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Laraplate\Core\Models\User;
use Laraplate\Core\Privacy\PersonalDataExporter;
use Laraplate\CRM\Casts\LeadStatus;
use Laraplate\CRM\Models\Contact;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\CRM\Models\Lead;

/*
 * The CRM contact is an export subject: its own columns, the leads that name it, the counterparties it belongs to and the bank
 * accounts of those, each with the columns its map classifies and nothing else.
 */

beforeEach(function (): void {
    Storage::fake('local');
});

it('exports a contact with its leads, its counterparties and their bank accounts', function (): void {
    $contact = Contact::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.test', 'phone' => '+390000000']);
    $counterparty = Counterparty::factory()->create(['name' => 'Hopper Consulting']);
    $counterparty->contacts()->attach($contact->getKey());
    $account = $counterparty->bank_accounts()->create(['beneficiary_name' => 'Grace Hopper', 'iban' => 'IT60X0542811101000000123456', 'currency' => 'EUR']);
    $lead = Lead::query()->create(['counterparty_id' => $counterparty->getKey(), 'contact_id' => $contact->getKey(), 'title' => 'Internal label', 'status' => LeadStatus::New, 'notes' => 'Called her at home']);

    $path = resolve(PersonalDataExporter::class)->export($contact, User::factory()->create());

    $zip = new ZipArchive();
    expect($zip->open($path))->toBeTrue();
    $data = json_decode((string) $zip->getFromName('data.json'), true, 512, JSON_THROW_ON_ERROR);
    $zip->close();

    expect($data['subject']['alias'])->toBe('crm_contact')
        ->and($data['subject']['columns'])->toBe(['name' => 'Grace Hopper', 'email' => 'grace@example.test', 'phone' => '+390000000'])
        ->and($data['rows']['leads'][0])->toBe(['table' => $lead->getTable(), 'id' => (string) $lead->getKey(), 'columns' => ['notes' => 'Called her at home']])
        ->and($data['rows']['counterparties'][0]['id'])->toBe((string) $counterparty->getKey())
        ->and($data['rows']['counterparties'][0]['columns']['name'])->toBe('Hopper Consulting')
        ->and($data['rows']['counterparties.bank_accounts'][0]['columns'])->toBe(['beneficiary_name' => 'Grace Hopper', 'iban' => 'IT60X0542811101000000123456'])
        ->and(json_encode($data, JSON_THROW_ON_ERROR))->not->toContain('Internal label');
});

it('lists the subjects an export can start from', function (): void {
    expect(resolve(Laraplate\Core\Privacy\PersonalDataRegistry::class)->aliases())->toContain('user', 'crm_contact');
});
