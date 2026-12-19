<?php

declare(strict_types=1);

namespace Laraplate\CRM\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Laraplate\CRM\Casts\OpportunityStatus;
use Laraplate\CRM\Models\Opportunity;

/**
 * Generates operational sales pipeline summaries from CRM opportunities.
 *
 * @phpstan-type PipelineReport array{
 *     by_status: array<string, array{status: string, count: int, expected_value_doc: string, expected_value_local: string}>,
 *     total_count: int,
 *     won_count: int,
 *     lost_count: int,
 *     won_value_doc: string,
 *     won_value_local: string,
 *     total_expected_value_doc: string,
 *     total_expected_value_local: string,
 * }
 * @phpstan-type PipelineRow object{status: object{value: string}, expected_value_doc: string|null, expected_value_local: string|null, won_at: CarbonInterface|null, lost_at: CarbonInterface|null}
 */
final class SalesPipelineService
{
    /**
     * @param  (Closure(): iterable<int, PipelineRow>)|null  $opportunityProvider
     *                                                                             Where the opportunities come from. Null means the database, which is the
     *                                                                             only caller in production. A test passes its own rows instead of reaching
     *                                                                             for a seam: the class stays final and its internals stay private.
     */
    public function __construct(
        private readonly ?Closure $opportunityProvider = null,
    ) {}

    /**
     * @param  array{won_from?: string|null, won_to?: string|null}  $filters
     * @return PipelineReport
     */
    public function generate(array $filters = []): array
    {
        /** @var array<string, array{status: string, count: int, expected_value_doc: numeric-string, expected_value_local: numeric-string}> $by_status */
        $by_status = [];

        foreach (OpportunityStatus::cases() as $status) {
            $by_status[$status->value] = $this->emptyStatusBucket($status->value);
        }

        if (! $this->opportunityProvider instanceof Closure) {
            return $this->generateFromDatabase($filters, $by_status);
        }

        $opportunities = ($this->opportunityProvider)();

        $total_count = 0;
        $won_count = 0;
        $lost_count = 0;
        $won_value_doc = 0.0;
        $won_value_local = 0.0;
        $total_expected_value_doc = 0.0;
        $total_expected_value_local = 0.0;

        foreach ($opportunities as $opportunity) {
            $status = $opportunity->status->value;
            $expected_value_doc = (float) ($opportunity->expected_value_doc ?? '0');
            $expected_value_local = (float) ($opportunity->expected_value_local ?? '0');

            if (! isset($by_status[$status])) {
                $by_status[$status] = $this->emptyStatusBucket($status);
            }

            $bucket = $by_status[$status];
            $bucket['count']++;
            $bucket['expected_value_doc'] = $this->formatAmount(
                (float) $bucket['expected_value_doc'] + $expected_value_doc,
            );
            $bucket['expected_value_local'] = $this->formatAmount(
                (float) $bucket['expected_value_local'] + $expected_value_local,
            );
            $by_status[$status] = $bucket;

            $total_count++;

            if ($opportunity->won_at !== null && $this->wonInRange($opportunity->won_at, $filters)) {
                $won_count++;
                $won_value_doc += $expected_value_doc;
                $won_value_local += $expected_value_local;
            }

            $lost_count += $opportunity->lost_at === null ? 0 : 1;
            $total_expected_value_doc += $expected_value_doc;
            $total_expected_value_local += $expected_value_local;
        }

        return [
            'by_status' => $by_status,
            'total_count' => $total_count,
            'won_count' => $won_count,
            'lost_count' => $lost_count,
            'won_value_doc' => $this->formatAmount($won_value_doc),
            'won_value_local' => $this->formatAmount($won_value_local),
            'total_expected_value_doc' => $this->formatAmount($total_expected_value_doc),
            'total_expected_value_local' => $this->formatAmount($total_expected_value_local),
        ];
    }

    /**
     * One grouped query: counts and sums per status, with the won range and the lost count as conditional
     * aggregates. Sums are formatted once, here.
     *
     * @param  array{won_from?: string|null, won_to?: string|null}  $filters
     * @param  array<string, array{status: string, count: int, expected_value_doc: numeric-string, expected_value_local: numeric-string}>  $by_status
     * @return PipelineReport
     */
    private function generateFromDatabase(array $filters, array $by_status): array
    {
        $query = Opportunity::query()->toBase();
        $date_format = $query->getGrammar()->getDateFormat();
        $won_from = $filters['won_from'] ?? null;
        $won_to = $filters['won_to'] ?? null;
        $won_condition = 'won_at IS NOT NULL';
        $bindings = [];

        if ($won_from !== null && $won_from !== '') {
            $won_condition .= ' AND won_at >= ?';
            $bindings[] = CarbonImmutable::parse($won_from)->startOfDay()->format($date_format);
        }

        if ($won_to !== null && $won_to !== '') {
            $won_condition .= ' AND won_at <= ?';
            $bindings[] = CarbonImmutable::parse($won_to)->endOfDay()->format($date_format);
        }

        $rows = $query
            ->selectRaw(
                'status, COUNT(*) AS aggregate_count, MIN(id) AS first_id, '
                . 'SUM(expected_value_doc) AS sum_doc, SUM(expected_value_local) AS sum_local, '
                . "SUM(CASE WHEN {$won_condition} THEN 1 ELSE 0 END) AS won_count, "
                . "SUM(CASE WHEN {$won_condition} THEN expected_value_doc ELSE 0 END) AS won_doc, "
                . "SUM(CASE WHEN {$won_condition} THEN expected_value_local ELSE 0 END) AS won_local, "
                . 'SUM(CASE WHEN lost_at IS NOT NULL THEN 1 ELSE 0 END) AS lost_count',
                [...$bindings, ...$bindings, ...$bindings],
            )
            ->groupBy('status')
            ->orderBy('first_id')
            ->get();

        $total_count = 0;
        $won_count = 0;
        $lost_count = 0;
        $won_value_doc = 0.0;
        $won_value_local = 0.0;
        $total_expected_value_doc = 0.0;
        $total_expected_value_local = 0.0;

        foreach ($rows as $row) {
            $status = (string) $row->status;
            $by_status[$status] = [
                'status' => $status,
                'count' => (int) $row->aggregate_count,
                'expected_value_doc' => $this->formatAmount((float) $row->sum_doc),
                'expected_value_local' => $this->formatAmount((float) $row->sum_local),
            ];

            $total_count += (int) $row->aggregate_count;
            $won_count += (int) $row->won_count;
            $lost_count += (int) $row->lost_count;
            $won_value_doc += (float) $row->won_doc;
            $won_value_local += (float) $row->won_local;
            $total_expected_value_doc += (float) $row->sum_doc;
            $total_expected_value_local += (float) $row->sum_local;
        }

        return [
            'by_status' => $by_status,
            'total_count' => $total_count,
            'won_count' => $won_count,
            'lost_count' => $lost_count,
            'won_value_doc' => $this->formatAmount($won_value_doc),
            'won_value_local' => $this->formatAmount($won_value_local),
            'total_expected_value_doc' => $this->formatAmount($total_expected_value_doc),
            'total_expected_value_local' => $this->formatAmount($total_expected_value_local),
        ];
    }

    /**
     * @return array{status: string, count: int, expected_value_doc: numeric-string, expected_value_local: numeric-string}
     */
    private function emptyStatusBucket(string $status): array
    {
        return [
            'status' => $status,
            'count' => 0,
            'expected_value_doc' => '0.0000',
            'expected_value_local' => '0.0000',
        ];
    }

    /**
     * @return numeric-string
     */
    private function formatAmount(float $amount): string
    {
        return number_format(round($amount, 4), 4, '.', '');
    }

    /**
     * @param  array{won_from?: string|null, won_to?: string|null}  $filters
     */
    private function wonInRange(CarbonInterface $won_at, array $filters): bool
    {
        $won_from = $filters['won_from'] ?? null;
        $won_to = $filters['won_to'] ?? null;

        if ($won_from !== null && $won_from !== '' && $won_at->lt(CarbonImmutable::parse($won_from)->startOfDay())) {
            return false;
        }

        return ! ($won_to !== null && $won_to !== '' && $won_at->gt(CarbonImmutable::parse($won_to)->endOfDay()));
    }
}
