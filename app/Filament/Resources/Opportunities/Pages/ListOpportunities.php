<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Opportunities\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\Core\Filament\Utils\HasRecords;
use Laraplate\CRM\Filament\Resources\Opportunities\OpportunityResource;
use Override;

final class ListOpportunities extends ListRecords
{
    use HasRecords;

    #[Override]
    protected static string $resource = OpportunityResource::class;
}
