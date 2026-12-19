<?php

namespace App\Filament\Resources\Discounts;

use App\Filament\Resources\Discounts\Pages\ManageDiscounts;
use App\Models\Discount;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class DiscountResource extends Resource
{
    protected static ?string $model = Discount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Pricing';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            Select::make('kind')->options(Discount::KINDS)->required()->live(),
            TextInput::make('code')->label('Promo code')->unique(ignoreRecord: true)
                ->visible(fn (Get $get) => $get('kind') === 'promo')
                ->required(fn (Get $get) => $get('kind') === 'promo'),
            TextInput::make('min_units')->label('Minimum units')->numeric()->minValue(2)
                ->visible(fn (Get $get) => $get('kind') === 'multi_unit')
                ->required(fn (Get $get) => $get('kind') === 'multi_unit'),
            Select::make('value_type')->options(['percent' => 'Percent off', 'fixed' => 'Fixed amount (₱)'])->default('percent')->required(),
            TextInput::make('value')->numeric()->minValue(0)->required(),
            DatePicker::make('starts_on'),
            DatePicker::make('ends_on')->afterOrEqual('starts_on'),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium'),
                TextColumn::make('kind')->badge()->formatStateUsing(fn ($state) => Discount::KINDS[$state] ?? $state),
                TextColumn::make('code')->placeholder('—')->fontFamily('mono'),
                TextColumn::make('value')->formatStateUsing(fn (Discount $r) => $r->value_type === 'percent' ? rtrim(rtrim((string) $r->value, '0'), '.').'%' : '₱'.number_format((float) $r->value, 2)),
                TextColumn::make('min_units')->label('Min units')->placeholder('—'),
                TextColumn::make('ends_on')->label('Ends')->date()->placeholder('No end'),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDiscounts::route('/')];
    }
}
