<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Laraplate\CRM\Casts\OpportunityStatus;
use Laraplate\CRM\Database\Seeders\CRMDatabaseSeeder;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\CRM\Models\Entity;
use Laraplate\CRM\Models\Opportunity;
use Laraplate\CRM\Models\OpportunityStage;
use Laraplate\CRM\Models\Pivot\Presettable;
use Laraplate\CRM\Services\SalesPipelineService;

/**
 * Report captured from the previous PHP implementation on the fixture.
 *
 * @return array<string, mixed>
 */
function pipelineAggregatesGolden(bool $won_range): array
{
    return $won_range ? [
        'by_status' => [
            'open' => ['status' => 'open', 'count' => 13, 'expected_value_doc' => '48148.1442', 'expected_value_local' => '101111.1101'],
            'won' => ['status' => 'won', 'count' => 14, 'expected_value_doc' => '50617.2798', 'expected_value_local' => '106296.2957'],
            'lost' => ['status' => 'lost', 'count' => 13, 'expected_value_doc' => '45855.3754', 'expected_value_local' => '96296.2949'],
            'cancelled' => ['status' => 'cancelled', 'count' => 0, 'expected_value_doc' => '0.0000', 'expected_value_local' => '0.0000'],
        ],
        'total_count' => 40,
        'won_count' => 8,
        'lost_count' => 13,
        'won_value_doc' => '27336.8585',
        'won_value_local' => '57407.4071',
        'total_expected_value_doc' => '144620.7994',
        'total_expected_value_local' => '303703.7007',
    ] : [
        'by_status' => [
            'open' => ['status' => 'open', 'count' => 13, 'expected_value_doc' => '48148.1442', 'expected_value_local' => '101111.1101'],
            'won' => ['status' => 'won', 'count' => 14, 'expected_value_doc' => '50617.2798', 'expected_value_local' => '106296.2957'],
            'lost' => ['status' => 'lost', 'count' => 13, 'expected_value_doc' => '45855.3754', 'expected_value_local' => '96296.2949'],
            'cancelled' => ['status' => 'cancelled', 'count' => 0, 'expected_value_doc' => '0.0000', 'expected_value_local' => '0.0000'],
        ],
        'total_count' => 40,
        'won_count' => 19,
        'lost_count' => 13,
        'won_value_doc' => '69135.7968',
        'won_value_local' => '145185.1841',
        'total_expected_value_doc' => '144620.7994',
        'total_expected_value_local' => '303703.7007',
    ];
}

/**
 * 40 opportunities across open, won and lost (no cancelled, so that bucket stays empty),
 * with won_at values on and around the range edges.
 */
function pipelineAggregatesSeedFixture(): void
{
    test()->seed(CRMDatabaseSeeder::class);

    $entity = Entity::query()->withoutGlobalScopes()->where('name', 'opportunity_stage')->firstOrFail();
    $presettable = Presettable::query()->where('entity_id', $entity->id)->firstOrFail();
    $stage = OpportunityStage::query()->forceCreate([
        'parent_id' => null,
        'presettable_id' => $presettable->id,
        'entity_id' => $entity->id,
    ]);
    $counterparty = Counterparty::factory()->create();
    $statuses = [OpportunityStatus::Open, OpportunityStatus::Won, OpportunityStatus::Lost];
    $edges = ['2026-02-28 23:59:59', '2026-03-01 00:00:00', '2026-03-15 12:30:00', '2026-03-31 23:59:59', '2026-04-01 00:00:00'];

    for ($i = 1; $i <= 40; $i++) {
        $status = $statuses[$i % 3];
        Opportunity::query()->create([
            'counterparty_id' => $counterparty->getKey(),
            'stage_taxonomy_id' => $stage->id,
            'name' => 'Deal ' . $i,
            'status' => $status,
            'expected_value_doc' => number_format($i * 1234.5678 / 7, 4, '.', ''),
            'expected_currency_doc' => 'USD',
            'expected_value_local' => number_format($i * 1111.1111 / 3, 4, '.', ''),
            'expected_currency_local' => 'EUR',
            'expected_fx_rate' => '0.9000',
            'won_at' => $status === OpportunityStatus::Won || $i % 5 === 0 ? $edges[$i % 5] : null,
            'lost_at' => $status === OpportunityStatus::Lost ? '2026-03-10 10:00:00' : null,
        ]);
    }
}

/**
 * @return array{0: array<string, mixed>, 1: int}
 */
function pipelineAggregatesRunCounting(array $filters): array
{
    $queries = 0;
    $aggregated = true;
    DB::listen(static function (QueryExecuted $query) use (&$queries, &$aggregated): void {
        $queries++;
        $aggregated = $aggregated && str_contains(mb_strtolower($query->sql), 'group by');
    });

    $report = app(SalesPipelineService::class)->generate($filters);

    expect($aggregated)->toBeTrue();

    return [$report, $queries];
}

it('returns the golden report for the whole pipeline in at most two queries', function (): void {
    pipelineAggregatesSeedFixture();

    [$report, $queries] = pipelineAggregatesRunCounting([]);

    expect($queries)->toBeLessThanOrEqual(2)
        ->and($report)->toBe(pipelineAggregatesGolden(false));
});

it('returns the golden report for a won range in at most two queries', function (): void {
    pipelineAggregatesSeedFixture();

    [$report, $queries] = pipelineAggregatesRunCounting(['won_from' => '2026-03-01', 'won_to' => '2026-03-31']);

    expect($queries)->toBeLessThanOrEqual(2)
        ->and($report)->toBe(pipelineAggregatesGolden(true));
});

it('gives the opportunity provider path the same report as the database path', function (): void {
    pipelineAggregatesSeedFixture();
    $rows = Opportunity::query()->orderBy('id')->get();
    $service = new SalesPipelineService(opportunityProvider: static fn () => $rows);

    expect($service->generate())->toBe(pipelineAggregatesGolden(false))
        ->and($service->generate(['won_from' => '2026-03-01', 'won_to' => '2026-03-31']))->toBe(pipelineAggregatesGolden(true));
});

it('returns zeroed buckets for an empty pipeline', function (): void {
    test()->seed(CRMDatabaseSeeder::class);

    $report = app(SalesPipelineService::class)->generate();

    expect($report['total_count'])->toBe(0)
        ->and($report['won_value_doc'])->toBe('0.0000')
        ->and(array_keys($report['by_status']))->toBe(['open', 'won', 'lost', 'cancelled'])
        ->and($report['by_status']['cancelled']['count'])->toBe(0);
});
