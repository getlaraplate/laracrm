<?php

declare(strict_types=1);

namespace Laraplate\CRM\Services;

use Illuminate\Validation\ValidationException;
use Laraplate\CRM\Casts\LeadStatus;
use Laraplate\CRM\Casts\OpportunityStatus;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\CRM\Models\Lead;
use Laraplate\CRM\Models\Opportunity;

/**
 * Turns a qualified lead into an open opportunity. The lead keeps its row, becomes `converted` and is
 * linked from the opportunity, so the pipeline report starts from the opportunity and the lead list still
 * shows where it went. Everything happens in one transaction: a failed opportunity leaves the lead as it was.
 */
final class LeadConversionService
{
    /**
     * The expected value is unknown at conversion; the currencies and the rate start from the column defaults
     * and are edited on the opportunity.
     */
    private const string DEFAULT_CURRENCY = 'EUR';

    /**
     * The passed lead is synced with the converted row once the transaction has returned, so a failed commit
     * leaves it as it was.
     *
     * @param  int  $stage_taxonomy_id  The pipeline stage the opportunity starts in.
     * @param  ?string  $name  Defaults to the lead title.
     * @param  ?Counterparty  $counterparty  Required only when the lead has none; it is then linked to the lead too.
     *
     * @throws ValidationException When the lead is already converted, disqualified, or has no counterparty to convert with.
     */
    public function convert(Lead $lead, int $stage_taxonomy_id, ?string $name = null, ?Counterparty $counterparty = null): Opportunity
    {
        $converted = null;

        $opportunity = $lead->getConnection()->transaction(function () use ($lead, $stage_taxonomy_id, $name, $counterparty, &$converted): Opportunity {
            $locked = $this->lockedLead($lead);

            if (in_array($locked->status, [LeadStatus::Converted, LeadStatus::Disqualified], true)) {
                throw ValidationException::withMessages([
                    'status' => ['A converted or disqualified lead cannot be converted.'],
                ]);
            }

            $counterparty_id = $locked->counterparty_id ?? $counterparty?->id;

            if ($counterparty_id === null) {
                throw ValidationException::withMessages([
                    'counterparty_id' => ['A lead needs a counterparty to become an opportunity.'],
                ]);
            }

            /** @var Opportunity $opportunity */
            $opportunity = $locked->opportunities()->create([
                'counterparty_id' => $counterparty_id,
                'stage_taxonomy_id' => $stage_taxonomy_id,
                'name' => $name !== null && mb_trim($name) !== '' ? mb_trim($name) : $locked->title,
                'status' => OpportunityStatus::Open,
                'expected_currency_doc' => self::DEFAULT_CURRENCY,
                'expected_currency_local' => self::DEFAULT_CURRENCY,
                'expected_fx_rate' => 1,
            ]);

            $locked->counterparty_id = $counterparty_id;
            $locked->status = LeadStatus::Converted;
            $locked->converted_at = now();
            $locked->save();
            $converted = $locked;

            return $opportunity;
        });

        if ($converted instanceof Lead) {
            $lead->setRawAttributes($converted->getAttributes(), true);
        }

        return $opportunity;
    }

    /**
     * The lead's row, read again under a write lock inside the transaction: the status guard must judge what
     * the database holds now, not what the caller loaded, so two conversions of one lead serialize and the
     * second one is refused.
     */
    private function lockedLead(Lead $lead): Lead
    {
        return Lead::query()->whereKey($lead->getKey())->lockForUpdate()->firstOrFail();
    }
}
