<?php

namespace App\Filament\Resources\SmsMessages;

use App\Filament\Resources\SmsMessages\Pages\ListSmsMessages;
use App\Models\SmsMessage;
use App\Services\Sms\SmsSender;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Every SMS the app sent or tried to send. Sign-in codes are hidden. */
class SmsMessageResource extends Resource
{
    protected static ?string $model = SmsMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'SMS log';

    protected static ?string $modelLabel = 'SMS message';

    protected static ?string $pluralModelLabel = 'SMS log';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $failed = SmsMessage::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();

        return $failed ? (string) $failed : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Failed in the last 7 days';
    }

    /** Sign-in codes must not be readable by staff. */
    public static function maskedBody(SmsMessage $message): string
    {
        return preg_replace('/(sign-in code is )\d{6}/', '$1••••••', $message->body);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Created')->dateTime('M j, g:i A')->sortable(),
                TextColumn::make('to')->searchable()->fontFamily('mono'),
                TextColumn::make('body')->label('Message')->wrap()->limit(120)
                    ->formatStateUsing(fn ($state, SmsMessage $record) => static::maskedBody($record)),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => SmsMessage::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'sent' => 'success', 'failed' => 'danger', default => 'warning' })
                    ->description(fn (SmsMessage $record) => $record->error ? mb_substr($record->error, 0, 80) : null),
                TextColumn::make('attempts')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('driver')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('status')->options(SmsMessage::STATUSES)])
            ->recordActions([
                Action::make('retry')->label('Send again')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (SmsMessage $record) => $record->status === 'failed')
                    ->requiresConfirmation()
                    ->action(function (SmsMessage $record, SmsSender $sms) {
                        $sms->retry($record);
                        Notification::make()->title('Queued again')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSmsMessages::route('/')];
    }
}
