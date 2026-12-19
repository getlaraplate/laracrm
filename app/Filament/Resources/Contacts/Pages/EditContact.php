<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Contacts\Pages;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\CRM\Filament\Resources\Contacts\ContactResource;
use Laraplate\CRM\Models\Contact;
use Override;

final class EditContact extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = ContactResource::class;

    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Contact $contact */
        $contact = $this->record;
        $data['counterparty_ids'] = $contact->counterparties()->pluck('id')->all();

        return $data;
    }

    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $counterparty_ids = is_array($data['counterparty_ids'] ?? null) ? $data['counterparty_ids'] : [];
        unset($data['counterparty_ids']);

        /** @var Contact $record */
        $record->update($data);
        $record->counterparties()->sync($counterparty_ids);

        return $record;
    }
}
