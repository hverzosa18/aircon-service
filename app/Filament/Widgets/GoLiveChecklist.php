<?php

namespace App\Filament\Widgets;

use App\Services\ReadinessCheck;
use Filament\Widgets\Widget;

/** Lists setup problems on the dashboard until everything is ready. */
class GoLiveChecklist extends Widget
{
    protected string $view = 'filament.widgets.go-live-checklist';

    protected static ?int $sort = 0;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->isAdmin() && app(ReadinessCheck::class)->problems() !== [];
    }

    protected function getViewData(): array
    {
        return ['problems' => app(ReadinessCheck::class)->problems()];
    }
}
