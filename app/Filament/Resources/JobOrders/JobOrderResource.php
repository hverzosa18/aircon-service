<?php

namespace App\Filament\Resources\JobOrders;

use App\Filament\Resources\JobOrders\Pages\CreateJobOrder;
use App\Filament\Resources\JobOrders\Pages\EditJobOrder;
use App\Filament\Resources\JobOrders\Pages\ListJobOrders;
use App\Models\Inquiry;
use App\Models\JobOrder;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class JobOrderResource extends Resource
{
    protected static ?string $model = JobOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'number';

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'scheduled' => 'info',
            'in_progress' => 'warning',
            'completed' => 'success',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Schedule')->columnSpan(2)->columns(2)->schema([
                Select::make('customer_id')->relationship('customer', 'name')->searchable(['name', 'phone'])->preload()->required(),
                Select::make('technician_id')->relationship('technician', 'name', fn (Builder $query) => $query->where('is_active', true))->label('Technician'),
                DatePicker::make('scheduled_date')->required()->disabledOn('edit')
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'Use Reschedule to move the job. It texts the customer.' : null),
                Select::make('slot')->options(Inquiry::SLOTS)->required()->disabledOn('edit'),
                TextInput::make('address')->columnSpanFull(),
                Select::make('status')->options(JobOrder::STATUSES)->default('scheduled')->required()->disabledOn('edit'),
                Textarea::make('notes')->rows(2)->columnSpanFull(),
            ]),
            Section::make('Amount due')->columnSpan(1)->schema([
                TextEntry::make('quoted_total')->label('Quoted')->money('PHP'),
                TextEntry::make('extra_total')->label('Approved extras')->money('PHP'),
                TextEntry::make('deposit')->label('Deposit paid online')
                    ->state(fn (?JobOrder $record) => $record ? '₱'.number_format($record->depositPaid(), 2) : '—'),
                TextEntry::make('due')->label('Total due')->weight('bold')->size('lg')
                    ->state(fn (?JobOrder $record) => $record ? '₱'.number_format($record->amountDue(), 2) : '—'),
                TextEntry::make('cancelled_at')->label('Cancelled')->dateTime('M j, g:i A')
                    ->visible(fn (?JobOrder $record) => $record?->status === 'cancelled')
                    ->helperText(fn (?JobOrder $record) => $record ? trim(($record->cancelled_by === 'customer' ? 'By the customer online' : 'By the office').($record->cancel_reason ? ': '.$record->cancel_reason : '')) : null),
                TextEntry::make('confirmation_sent_at')->label('SMS confirmation')->since()->placeholder('Not sent'),
                TextEntry::make('booked_by')->label('Booked by')->badge()->formatStateUsing(fn ($state) => $state === 'customer' ? 'Customer (online)' : 'Office'),
                TextEntry::make('receipt_number')->label('Receipt')->placeholder('Not issued')
                    ->url(fn (?JobOrder $record) => $record?->receipt_number ? $record->receiptUrl() : null, shouldOpenInNewTab: true),
            ])->visibleOn('edit'),
            Section::make('Checklist')->columnSpan(2)->schema([
                Repeater::make('checklist')->hiddenLabel()
                    ->addActionLabel('Add task')
                    ->table([Repeater\TableColumn::make('Done')->hiddenHeaderLabel(), Repeater\TableColumn::make('Task')])
                    ->schema([
                        Checkbox::make('done'),
                        TextInput::make('task')->required(),
                    ]),
            ]),
            Section::make('Payment')->columnSpan(1)->schema([
                Select::make('payment_method')->options(JobOrder::PAYMENT_METHODS),
                TextInput::make('amount_paid')->numeric()->prefix('₱'),
                DateTimePicker::make('paid_at'),
            ]),
            Section::make('Photos')->columnSpanFull()->collapsible()->schema([
                FileUpload::make('photos')->hiddenLabel()->multiple()->image()->disk('public')->directory('jobs')
                    ->maxFiles(12)->maxSize(8192)->panelLayout('grid')->openable(),
            ]),
            Section::make('On-site charges')
                ->description('Repair parts and labor found on site. Only approved lines are added to the amount due. Get the customer\'s OK before starting repair work.')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('extras')->relationship()->hiddenLabel()
                        ->addActionLabel('Add part or labor')
                        ->defaultItems(0)
                        ->table([
                            Repeater\TableColumn::make('Description'),
                            Repeater\TableColumn::make('Qty'),
                            Repeater\TableColumn::make('Unit price'),
                            Repeater\TableColumn::make('Customer approved'),
                        ])
                        ->schema([
                            TextInput::make('description')->required()->placeholder('e.g. Run capacitor 35uF'),
                            TextInput::make('quantity')->numeric()->default(1)->minValue(0.01)->required(),
                            TextInput::make('unit_price')->numeric()->prefix('₱')->required(),
                            Toggle::make('approved'),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('scheduled_date')
            ->columns([
                TextColumn::make('number')->searchable()->fontFamily('mono')->weight('medium'),
                TextColumn::make('scheduled_date')->label('When')->date('D, M j')->sortable()
                    ->description(fn (JobOrder $r) => Inquiry::SLOTS[$r->slot] ?? $r->slot),
                TextColumn::make('customer.name')->searchable()->description(fn (JobOrder $r) => $r->address),
                TextColumn::make('technician.name')->placeholder('Unassigned'),
                TextColumn::make('due')->label('Due')->state(fn (JobOrder $r) => $r->amountDue())->money('PHP'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => JobOrder::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('booked_by')->label('Booked')->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => $state === 'customer' ? 'Online' : 'Office')->toggleable(),
                TextColumn::make('payment_method')->label('Paid via')->placeholder('Unpaid')
                    ->formatStateUsing(fn ($state) => JobOrder::PAYMENT_METHODS[$state] ?? $state),
            ])
            ->filters([
                SelectFilter::make('status')->options(JobOrder::STATUSES)->default('scheduled'),
                SelectFilter::make('technician_id')->relationship('technician', 'name')->label('Technician'),
                Filter::make('upcoming')->label('Today onwards')->default()
                    ->query(fn (Builder $query) => $query->whereDate('scheduled_date', '>=', today())),
            ])
            ->recordActions([EditAction::make()->label('Open')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJobOrders::route('/'),
            'create' => CreateJobOrder::route('/create'),
            'edit' => EditJobOrder::route('/{record}/edit'),
        ];
    }
}
