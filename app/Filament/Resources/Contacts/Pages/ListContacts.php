<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Contacts\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\CRM\Filament\Resources\Contacts\ContactResource;
use Override;

final class ListContacts extends ListRecords
{
    #[Override]
    protected static string $resource = ContactResource::class;
}
