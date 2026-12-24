<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Contacts\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Laraplate\Core\Filament\Utils\HasForm;
use Laraplate\CRM\Filament\Support\CounterpartyOptions;

final class ContactForm
{
    use HasForm;

    public static function configure(Schema $schema): Schema
    {
        self::configureForm($schema);

        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->email()
                    ->maxLength(255)
                    ->nullable(),
                TextInput::make('phone')
                    ->maxLength(255)
                    ->nullable(),
                Select::make('counterparty_ids')
                    ->multiple()
                    ->searchable()
                    ->getSearchResultsUsing(static fn (string $search): array => CounterpartyOptions::search($search))
                    ->getOptionLabelsUsing(static fn (array $values): array => CounterpartyOptions::labels($values)),
            ]);
    }
}
