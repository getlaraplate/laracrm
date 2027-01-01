<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Resources\Opportunities;

use BackedEnum;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Laraplate\Core\Filament\Resource;
use Laraplate\Core\Filament\Utils\HasTranslatedResourceLabels;
use Laraplate\CRM\Filament\Resources\Opportunities\Pages\CreateOpportunity;
use Laraplate\CRM\Filament\Resources\Opportunities\Pages\EditOpportunity;
use Laraplate\CRM\Filament\Resources\Opportunities\Pages\ListOpportunities;
use Laraplate\CRM\Filament\Resources\Opportunities\Schemas\OpportunityForm;
use Laraplate\CRM\Filament\Resources\Opportunities\Tables\OpportunitiesTable;
use Laraplate\CRM\Models\Opportunity;
use Override;
use UnitEnum;

final class OpportunityResource extends Resource
{
    use HasTranslatedResourceLabels;

    #[Override]
    protected static ?string $model = Opportunity::class;

    #[Override]
    protected static ?string $recordTitleAttribute = 'name';

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'crm.navigation.pipeline';

    #[Override]
    protected static ?int $navigationSort = 30;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'crm/opportunities';
    }

    public static function form(Schema $schema): Schema
    {
        return OpportunityForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OpportunitiesTable::configure($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['counterparty', 'lead', 'stage']))
            ->defaultSort('id', direction: 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOpportunities::route('/'),
            'create' => CreateOpportunity::route('/create'),
            'edit' => EditOpportunity::route('/{record}/edit'),
        ];
    }
}
