<?php

namespace App\Filament\Resources\Inquiries;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Inquiries\Pages\CreateInquiry;
use App\Filament\Resources\Inquiries\Pages\EditInquiry;
use App\Filament\Resources\Inquiries\Pages\ListInquiries;
use App\Models\Inquiry;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class InquiryResource extends Resource
{
    protected static ?string $model = Inquiry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getNavigationBadge(): ?string
    {
        $count = Inquiry::where('status', 'new')->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'New inquiries waiting for a quote';
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'new' => 'info',
            'quoted' => 'warning',
            'booked' => 'success',
            default => 'gray',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Customer')->columnSpan(2)->columns(2)->schema([
                Select::make('customer_id')->relationship('customer', 'name')
                    ->searchable(['name', 'phone'])->preload()->required()
                    ->createOptionForm(CustomerResource::formFields()),
                Select::make('channel')->options(Inquiry::CHANNELS)->default('web')->required(),
                TextInput::make('address')->columnSpanFull(),
                Select::make('travel_zone_id')->relationship('travelZone', 'name')->label('Travel zone'),
                TextInput::make('promo_code'),
                Textarea::make('problem')->label('Problem / notes')->rows(3)->columnSpanFull(),
            ]),
            Section::make('Status')->columnSpan(1)->schema([
                Select::make('status')->options(Inquiry::STATUSES)->default('new')->required(),
                DatePicker::make('preferred_date'),
                Select::make('preferred_slot')->options(Inquiry::SLOTS),
                TextInput::make('estimate_total')->label('Instant estimate')->prefix('₱')->disabled()->dehydrated(false),
            ]),
            Section::make('Units')->columnSpanFull()->schema([
                Repeater::make('items')->relationship()->hiddenLabel()
                    ->addActionLabel('Add unit')
                    ->defaultItems(1)
                    ->table([
                        Repeater\TableColumn::make('Service'),
                        Repeater\TableColumn::make('Unit type'),
                        Repeater\TableColumn::make('HP'),
                        Repeater\TableColumn::make('Qty'),
                        Repeater\TableColumn::make('Brand'),
                    ])
                    ->schema([
                        Select::make('service_type_id')->relationship('serviceType', 'name')->required(),
                        Select::make('unit_type_id')->relationship('unitType', 'name')->required(),
                        TextInput::make('horsepower')->numeric()->step(0.25)->minValue(0.25)->required(),
                        TextInput::make('quantity')->numeric()->minValue(1)->default(1)->required(),
                        TextInput::make('brand'),
                    ]),
            ]),
            Section::make('Photos')->columnSpanFull()->collapsible()->schema([
                FileUpload::make('photos')->hiddenLabel()->multiple()->image()->disk('public')->directory('inquiries')
                    ->maxFiles(6)->maxSize(5120)->panelLayout('grid')->openable(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->fontFamily('mono')->weight('medium'),
                TextColumn::make('customer.name')->searchable()->description(fn (Inquiry $r) => $r->customer?->phone),
                TextColumn::make('units')->label('Units')->state(fn (Inquiry $r) => $r->items->map(
                    fn ($i) => "{$i->quantity}× {$i->serviceType?->name} ({$i->unitType?->name} ".rtrim(rtrim((string) $i->horsepower, '0'), '.').'HP)'
                )->implode(', '))->wrap()->color('gray'),
                TextColumn::make('estimate_total')->label('Estimate')->money('PHP')->sortable(),
                TextColumn::make('channel')->formatStateUsing(fn ($state) => Inquiry::CHANNELS[$state] ?? $state)->toggleable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Inquiry::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('created_at')->label('Received')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(Inquiry::STATUSES),
                SelectFilter::make('channel')->options(Inquiry::CHANNELS),
            ])
            ->recordActions([EditAction::make()->label('Open')]);
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->with(['customer', 'items.serviceType', 'items.unitType']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInquiries::route('/'),
            'create' => CreateInquiry::route('/create'),
            'edit' => EditInquiry::route('/{record}/edit'),
        ];
    }
}
