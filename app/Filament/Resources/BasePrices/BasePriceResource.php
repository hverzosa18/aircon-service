<?php

namespace App\Filament\Resources\BasePrices;

use App\Filament\Resources\BasePrices\Pages\ManageBasePrices;
use App\Models\BasePrice;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use UnitEnum;

class BasePriceResource extends Resource
{
    protected static ?string $model = BasePrice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = 'Pricing';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Base prices';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('service_type_id')->relationship('serviceType', 'name')->required(),
            Select::make('unit_type_id')->relationship('unitType', 'name')->required(),
            TextInput::make('horsepower')->label('HP')->numeric()->step(0.25)->minValue(0.25)->required(),
            TextInput::make('amount')->prefix('₱')->numeric()->minValue(0)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Base price = service × unit type × HP. Edit amounts directly in the table; existing quotes keep their saved prices.')
            ->defaultGroup(Group::make('serviceType.name')->label('Service')->collapsible())
            ->defaultSort('horsepower')
            ->columns([
                TextColumn::make('unitType.name')->label('Unit type')->sortable(),
                TextColumn::make('horsepower')->label('HP')->sortable()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim((string) $state, '0'), '.').' HP'),
                TextInputColumn::make('amount')->label('Price (₱)')->type('number')->rules(['required', 'numeric', 'min:0'])->width('10rem'),
                TextColumn::make('updated_at')->label('Last changed')->since()->color('gray'),
            ])
            ->filters([
                SelectFilter::make('service_type_id')->relationship('serviceType', 'name')->label('Service'),
                SelectFilter::make('unit_type_id')->relationship('unitType', 'name')->label('Unit type'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBasePrices::route('/')];
    }
}
