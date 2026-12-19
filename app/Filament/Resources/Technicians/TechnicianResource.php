<?php

namespace App\Filament\Resources\Technicians;

use App\Filament\Resources\Technicians\Pages\ManageTechnicians;
use App\Models\Technician;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class TechnicianResource extends Resource
{
    protected static ?string $model = Technician::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('phone')->tel(),
            Toggle::make('is_active')->default(true),
            Select::make('user_id')->label('Login for the technician app')
                ->relationship('user', 'email', fn ($query) => $query->where('role', 'technician'))
                ->unique(ignoreRecord: true)
                ->helperText('Technicians sign in at /tech to see their jobs.')
                ->createOptionForm([
                    TextInput::make('name')->required(),
                    TextInput::make('email')->email()->required()->unique('users', 'email'),
                    TextInput::make('password')->password()->revealable()->required()->minLength(8),
                    Hidden::make('role')->default('technician'),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium'),
                TextColumn::make('phone')->placeholder('—'),
                TextColumn::make('user.email')->label('App login')->placeholder('No login'),
                TextColumn::make('upcoming')->label('Upcoming jobs')
                    ->state(fn (Technician $r) => $r->jobOrders()->where('status', 'scheduled')->whereDate('scheduled_date', '>=', today())->count()),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTechnicians::route('/')];
    }
}
