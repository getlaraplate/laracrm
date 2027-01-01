<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Leads\Tables;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Laraplate\Core\Casts\ActionEnum;
use Laraplate\Core\Filament\Support\PanelAbilities;
use Laraplate\Core\Filament\Utils\HasTable;
use Laraplate\CRM\Casts\LeadStatus;
use Laraplate\CRM\Filament\Support\CounterpartyOptions;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\CRM\Models\Lead;
use Laraplate\CRM\Models\Opportunity;
use Laraplate\CRM\Models\OpportunityStage;
use Laraplate\CRM\Services\LeadConversionService;

final class LeadsTable
{
    use HasTable;

    public static function configure(Table $table): Table
    {
        return self::configureTable(
            table: $table,
            columns: static function (Collection $default_columns): void {
                $default_columns->unshift(...[
                    TextColumn::make('title')
                        ->searchable()
                        ->sortable(),
                    TextColumn::make('status')
                        ->badge()
                        ->sortable(),
                    TextColumn::make('counterparty.name')
                        ->toggleable(),
                    TextColumn::make('source')
                        ->toggleable(isToggledHiddenByDefault: true),
                ]);
            },
            actions: static function (Collection $default_actions): void {
                $default_actions->prepend(self::convertAction());
            },
        );
    }

    public static function convertAction(): Action
    {
        return Action::make('convert')
            ->label(__('crm.actions.convert'))
            ->icon(Heroicon::OutlinedArrowRightCircle)
            ->visible(static fn (Lead $record): bool => ! in_array($record->status, [LeadStatus::Converted, LeadStatus::Disqualified], true))
            ->authorize(static fn (Lead $record): bool => PanelAbilities::may(ActionEnum::Update, $record)
                && PanelAbilities::may(ActionEnum::Insert, Opportunity::class))
            ->schema(static fn (Lead $record): array => [
                Select::make('stage_taxonomy_id')
                    ->label(__('crm.fields.stage_taxonomy_id'))
                    ->options(static fn (): array => OpportunityStage::query()
                        ->get()
                        ->mapWithKeys(static fn (OpportunityStage $stage): array => [$stage->id => (string) $stage->name])
                        ->all())
                    ->searchable()
                    ->required(),
                TextInput::make('name')
                    ->label(__('crm.fields.name'))
                    ->default($record->title)
                    ->maxLength(255),
                Select::make('counterparty_id')
                    ->label(__('crm.fields.counterparty_id'))
                    ->searchable()
                    ->getSearchResultsUsing(static fn (string $search): array => CounterpartyOptions::search($search))
                    ->getOptionLabelUsing(static fn (mixed $value): ?string => is_int($value) || is_string($value) ? CounterpartyOptions::label($value) : null)
                    ->required()
                    ->visible($record->counterparty_id === null),
            ])
            ->action(static function (Lead $record, array $data): void {
                $counterparty_id = $data['counterparty_id'] ?? null;
                $counterparty = is_numeric($counterparty_id) ? Counterparty::query()->find((int) $counterparty_id) : null;

                resolve(LeadConversionService::class)->convert($record, (int) $data['stage_taxonomy_id'], $data['name'] ?? null, $counterparty);

                Notification::make()->title(__('crm.messages.leadConverted'))->success()->send();
            });
    }
}
