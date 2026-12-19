<?php

namespace App\Filament\Resources\Quotes;

use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Filament\Resources\Quotes\Pages\EditQuote;
use App\Filament\Resources\Quotes\Pages\ListQuotes;
use App\Models\AddOn;
use App\Models\Quote;
use App\Models\QuoteLine;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class QuoteResource extends Resource
{
    protected static ?string $model = Quote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'number';

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'draft' => 'gray',
            'sent' => 'info',
            'accepted' => 'success',
            'declined' => 'danger',
            default => 'gray',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Quote')->columnSpan(2)->columns(2)->schema([
                Select::make('customer_id')->relationship('customer', 'name')->searchable(['name', 'phone'])->preload()->required(),
                Select::make('travel_zone_id')->relationship('travelZone', 'name')->label('Travel zone'),
                Select::make('status')->options(Quote::STATUSES)->default('draft')->required(),
                TextInput::make('promo_code'),
                Textarea::make('notes')->label('Notes shown to customer')->rows(2)->columnSpanFull(),
            ]),
            Section::make('Totals')->columnSpan(1)->schema([
                TextEntry::make('subtotal')->money('PHP'),
                TextEntry::make('travel_fee')->money('PHP'),
                TextEntry::make('discount_total')->label('Discounts')->money('PHP')->prefix('− '),
                TextEntry::make('total')->money('PHP')->weight('bold')->size('lg'),
                TextEntry::make('customer_link')->label('Customer link')
                    ->state(fn (?Quote $record) => $record?->publicUrl())
                    ->url(fn (?Quote $record) => $record?->publicUrl(), shouldOpenInNewTab: true)
                    ->copyable()->color('primary')->size('sm')
                    ->helperText('Sent with the SMS. The customer views the quote and picks a slot here.'),
                TextEntry::make('totals_hint')->hiddenLabel()->color('gray')
                    ->state('Totals update when you save. Prices here are a snapshot and do not change when the price tables change.'),
            ])->visibleOn('edit'),
            Section::make('Line items')->columnSpanFull()->schema([
                Repeater::make('lines')->relationship()->hiddenLabel()
                    ->orderColumn('sort')
                    ->addActionLabel('Add line')
                    ->table([
                        Repeater\TableColumn::make('Type'),
                        Repeater\TableColumn::make('Add-on'),
                        Repeater\TableColumn::make('Description'),
                        Repeater\TableColumn::make('Qty'),
                        Repeater\TableColumn::make('Unit price'),
                    ])
                    ->schema([
                        Select::make('type')->options(QuoteLine::TYPES)->default('add_on')->required()->live(),
                        Select::make('add_on_pick')->placeholder('Pick an add-on')
                            ->options(fn () => AddOn::where('is_active', true)->pluck('name', 'id'))
                            ->dehydrated(false)->live()
                            ->disabled(fn (Get $get) => $get('type') !== 'add_on')
                            ->afterStateUpdated(function ($state, Set $set) {
                                if ($addOn = AddOn::find($state)) {
                                    $set('description', "{$addOn->name} ({$addOn->unit_label})");
                                    $set('unit_price', $addOn->unit_price);
                                }
                            }),
                        TextInput::make('description')->required(),
                        TextInput::make('quantity')->numeric()->default(1)->minValue(0.01)->required(),
                        TextInput::make('unit_price')->numeric()->prefix('₱')->required()
                            ->helperText(fn (Get $get) => $get('type') === 'discount' ? 'Entered as a positive amount; it is subtracted.' : null),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')->searchable()->fontFamily('mono')->weight('medium'),
                TextColumn::make('customer.name')->searchable(),
                TextColumn::make('total')->money('PHP')->sortable()
                    ->description(fn (Quote $r) => $r->has_diagnostic ? '+ repair quoted on site' : null),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Quote::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('sent_at')->label('Sent')->since()->placeholder('Not sent'),
                TextColumn::make('created_at')->label('Created')->date()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(Quote::STATUSES)])
            ->recordActions([EditAction::make()->label('Open')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuotes::route('/'),
            'create' => CreateQuote::route('/create'),
            'edit' => EditQuote::route('/{record}/edit'),
        ];
    }
}
