<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Leads\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\Core\Filament\Utils\HasRecords;
use Laraplate\CRM\Filament\Resources\Leads\LeadResource;
use Override;

final class ListLeads extends ListRecords
{
    use HasRecords;

    #[Override]
    protected static string $resource = LeadResource::class;
}
