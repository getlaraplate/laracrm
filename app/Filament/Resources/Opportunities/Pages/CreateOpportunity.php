<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Opportunities\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\CRM\Filament\Resources\Opportunities\OpportunityResource;
use Override;

final class CreateOpportunity extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = OpportunityResource::class;
}
