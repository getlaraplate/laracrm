<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Laraplate\Core\Models\Permission;
use Laraplate\Core\Support\PermissionName;
use Laraplate\CRM\Casts\EntityType;
use Laraplate\CRM\Database\Seeders\CRMDatabaseSeeder;
use Laraplate\CRM\Database\Seeders\DevCRMDatabaseSeeder;
use Laraplate\CRM\Models\Contact;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\CRM\Models\Entity;
use Laraplate\CRM\Models\Lead;
use Laraplate\CRM\Models\Opportunity;
use Laraplate\CRM\Models\OpportunityStage;
use Laraplate\CRM\Models\Preset;

it('seeds the opportunity stage entity and preset once', function (): void {
    $this->seed(CRMDatabaseSeeder::class);
    $this->seed(CRMDatabaseSeeder::class);

    $entities = Entity::query()->withoutGlobalScopes()->where('type', EntityType::OpportunityStages->value)->get();

    expect($entities)->toHaveCount(1)
        ->and($entities->first()->name)->toBe('opportunity_stage')
        ->and(Preset::query()->withoutGlobalScopes()->where('entity_id', $entities->first()->getKey())->count())->toBe(1);
});

it('seeds crud permissions for the crm entities', function (): void {
    Artisan::call('permission:refresh');

    $names = Permission::query()->pluck('name')->all();

    foreach ([Counterparty::class, Contact::class, Lead::class, Opportunity::class] as $model) {
        expect($names)->toContain(PermissionName::forClass($model, 'select'));
    }
});

it('seeds the demo pipeline once: stages, a prospect without a party, a lead and an opportunity', function (): void {
    $this->seed(CRMDatabaseSeeder::class);
    $this->seed(DevCRMDatabaseSeeder::class);
    $this->seed(DevCRMDatabaseSeeder::class);

    expect(OpportunityStage::query()->count())->toBe(5)
        ->and(Counterparty::query()->where('tax_id', '55566677788')->count())->toBe(1)
        ->and(Lead::query()->count())->toBe(1)
        ->and(Opportunity::query()->count())->toBe(1)
        ->and(Opportunity::query()->firstOrFail()->counterparty->name)->toBe('Prospect Demo S.r.l.');
});
