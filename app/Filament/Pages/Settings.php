<?php

namespace App\Filament\Pages;

use App\Support\ShopSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Shop settings';

    protected static ?string $navigationLabel = 'Shop settings';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(ShopSettings::current());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(2)
            ->components([
                Section::make('Shop details')
                    ->description('Shown on the public site, in SMS messages and on receipts.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')->label('Shop name')->required()->maxLength(60),
                        TextInput::make('phone')->label('Phone customers call')->required()->tel()->maxLength(30),
                        TextInput::make('messenger_url')->label('Messenger link')->url()->maxLength(200)
                            ->placeholder('https://m.me/yourpage'),
                        TextInput::make('hours')->label('Opening hours')->required()->maxLength(60),
                        TextInput::make('service_area')->label('Service area')->required()->maxLength(120)->columnSpanFull(),
                    ]),
                Section::make('Online booking')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('jobs_per_slot')->label('Jobs per half-day slot')->integer()->minValue(1)->maxValue(50)
                            ->placeholder('Same as active technicians'),
                        TextInput::make('booking_lead_days')->label('First bookable day')->integer()->minValue(0)->maxValue(14)->required()
                            ->suffix('days from today'),
                        CheckboxList::make('closed_days')->label('Closed on')
                            ->options([0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'])
                            ->columns(['default' => 2, 'sm' => 4])->columnSpanFull(),
                        TextInput::make('change_cutoff_hours')->label('Customers can change or cancel until')->integer()->minValue(0)->maxValue(168)->required()
                            ->suffix('hours before'),
                    ]),
                Section::make('Payments and reminders')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('deposit_percent')->label('Online deposit when customers book themselves')->numeric()->minValue(0)->maxValue(100)->required()
                            ->suffix('% of the quote')->helperText('0 turns it off. Needs PayMongo set up to take real payments.'),
                        TextInput::make('cleaning_reminder_months')->label('Cleaning reminder after')->integer()->minValue(1)->maxValue(12)->required()
                            ->suffix('months')->helperText('Customers can choose their own interval in their account.'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->label('Save settings')->submit('save')]),
                ]),
        ]);
    }

    public function save(): void
    {
        ShopSettings::save($this->form->getState());

        Notification::make()->title('Settings saved')->success()->send();
    }
}
