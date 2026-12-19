<?php

namespace App\Filament\Resources\TravelZones;

use App\Filament\Resources\TravelZones\Pages\ManageTravelZones;
use App\Models\TravelZone;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class TravelZoneResource extends Resource
{
    protected static ?string $model = TravelZone::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Pricing';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Travel zones';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('areas')->placeholder('e.g. 5 to 15 km, or barangay names'),
            TextInput::make('fee')->prefix('₱')->numeric()->minValue(0)->required()->default(0),
            Toggle::make('is_active')->default(true),
            TextInput::make('sort')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium')->description(fn (TravelZone $r) => $r->areas),
                TextInputColumn::make('fee')->label('Fee (₱)')->type('number')->rules(['required', 'numeric', 'min:0'])->width('10rem'),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTravelZones::route('/')];
    }
}
