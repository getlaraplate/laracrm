<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Laraplate\CRM\Casts\LeadStatus;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\CRM\Models\Lead;
use Laraplate\CRM\Models\Opportunity;
use Laraplate\CRM\Services\LeadConversionService;
use Laraplate\CRM\Tests\Support\OpportunityStageTaxonomy;

it('refuses a lead converted by another process after it was loaded and creates no opportunity', function (): void {
    $lead = Lead::query()->create([
        'title' => 'Inbound widget inquiry',
        'status' => LeadStatus::Qualified,
        'counterparty_id' => Counterparty::factory()->create()->getKey(),
    ]);
    $stale = Lead::query()->findOrFail($lead->getKey());
    Lead::query()->whereKey($lead->getKey())->update(['status' => LeadStatus::Converted]);

    expect(fn (): Opportunity => resolve(LeadConversionService::class)->convert($stale, OpportunityStageTaxonomy::insertMinimalId('locked-stage')))
        ->toThrow(ValidationException::class)
        ->and(Opportunity::query()->count())->toBe(0)
        ->and($lead->fresh()->converted_at)->toBeNull();
});

it('leaves the passed lead in sync with the converted row', function (): void {
    $lead = Lead::query()->create([
        'title' => 'Inbound widget inquiry',
        'status' => LeadStatus::Qualified,
        'counterparty_id' => Counterparty::factory()->create()->getKey(),
    ]);

    resolve(LeadConversionService::class)->convert($lead, OpportunityStageTaxonomy::insertMinimalId('locked-sync'));

    expect($lead->status)->toBe(LeadStatus::Converted)
        ->and($lead->isDirty())->toBeFalse()
        ->and($lead->converted_at)->not->toBeNull();
});
