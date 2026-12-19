<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Counterparties\Pages;

use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\CRM\Filament\Resources\Counterparties\CounterpartyResource;
use Override;

final class EditCounterparty extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = CounterpartyResource::class;
}
