<?php

namespace App\Filament\Resources\Reminders\Pages;

use App\Filament\Resources\Reminders\ReminderResource;
use App\Services\ReminderService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListReminders extends ListRecords
{
    protected static string $resource = ReminderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendDue')
                ->label('Send due reminders now')
                ->requiresConfirmation()
                ->modalDescription('Reminders also go out automatically every day at 9am.')
                ->action(function (ReminderService $reminders) {
                    $count = $reminders->sendDue();
                    Notification::make()->title("{$count} reminder(s) sent")->success()->send();
                }),
        ];
    }
}
