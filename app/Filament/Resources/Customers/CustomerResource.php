<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Customers\Pages\ManageCustomers;
use App\Models\Customer;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    public static function formFields(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('phone')->tel()->required()
                ->dehydrateStateUsing(fn ($state) => Customer::normalizePhone($state)),
            TextInput::make('email')->email(),
            Select::make('travel_zone_id')->relationship('travelZone', 'name')->label('Travel zone'),
            TextInput::make('address')->columnSpanFull(),
            Textarea::make('notes')->columnSpanFull(),
            Select::make('reminder_interval_months')->label('Cleaning reminder every')
                ->options([3 => '3 months', 4 => '4 months', 5 => '5 months', 6 => '6 months'])
                ->placeholder('Shop default ('.config('business.cleaning_reminder_months').' months)'),
            Toggle::make('reminders_opt_out')->label('No cleaning reminders')->inline(false),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formFields());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium')->description(fn (Customer $r) => $r->address),
                TextColumn::make('phone')->searchable()->copyable(),
                TextColumn::make('travelZone.name')->label('Zone')->placeholder('—'),
                TextColumn::make('job_orders_count')->counts('jobOrders')->label('Jobs'),
                TextColumn::make('created_at')->label('Since')->date(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCustomers::route('/')];
    }
}
