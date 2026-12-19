<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Leads\Pages;

use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\CRM\Filament\Resources\Leads\LeadResource;
use Override;

final class EditLead extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = LeadResource::class;
}
