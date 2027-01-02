<?php

namespace App\Filament\Widgets;

use App\Application\Ai\AgentDesk;
use App\Filament\Pages\AgentReviewPage;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;

class AgentDirectory extends Widget
{
    protected string $view = 'filament.widgets.agent-directory';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return AgentReviewPage::canAccess();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canView(), 403);

        return [
            'roles' => array_keys(AgentDesk::TASKS),
            'counts' => DB::table('agent_runs')
                ->select('agent')
                ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending")
                ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failures")
                ->where(function ($query) {
                    $query->where('status', 'pending')
                        ->orWhere(fn ($q) => $q->where('status', 'failed')->where('created_at', '>=', now()->subDay()));
                })
                ->groupBy('agent')->get()->keyBy('agent'),
        ];
    }
}
