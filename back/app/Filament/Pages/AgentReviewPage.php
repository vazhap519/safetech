<?php

namespace App\Filament\Pages;

use App\Application\Ai\AgentDesk;
use App\Filament\Support\NavigationGroup;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

class AgentReviewPage extends Page
{
    use WithPagination;

    protected static ?string $title = 'AI აგენტების მართვა';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected string $view = 'filament.pages.agent-review';

    public string $role = 'sales';

    public int $selection = 1;

    public int $days = 7;

    public bool $pendingOnly = false;

    public string $source = '';

    public string $price = '';

    public bool $promotion = false;

    public function recordObservation(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'role' => ['in:competitor'],
            'selection' => ['required', 'integer', 'exists:service_packages,id'],
            'source' => ['required', 'url:https', 'max:512', 'not_regex:/[?#@]/'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,9999999999.99'],
        ]);
        DB::table('market_observations')->insert([
            'actor_id' => auth()->id(), 'service_package_id' => $this->selection,
            'source' => $this->source, 'price_gel' => $this->price, 'promotion' => $this->promotion,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->reset('price', 'source', 'promotion');
    }

    public static function canAccess(): bool
    {
        return AgentDesk::allowed();
    }

    public function generate(bool $withModel = false): void
    {
        app(AgentDesk::class)->run($this->role, $this->selection, $this->days, $withModel);
        $this->pendingOnly = false;
        $this->resetPage();
    }

    public function decide(int $id, bool $approve): void
    {
        app(AgentDesk::class)->review($id, $approve);
        $this->resetPage();
    }

    public function updatedPendingOnly(): void
    {
        $this->resetPage();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $today = DB::table('agent_runs')->where('created_at', '>=', today());
        $usage = $today->selectRaw('SUM(input_tokens) as inputs, SUM(output_tokens) as outputs')->first();

        return [
            'history' => $this->role === 'competitor' ? DB::table('market_observations')
                ->where('service_package_id', $this->selection)->latest('id')->limit(20)->get() : [],
            'roles' => array_keys(AgentDesk::TASKS),
            'limit' => (int) config('services.openai.desk_daily_requests'),
            'enabled' => filled(config('services.openai.api_key')) && (int) config('services.openai.desk_daily_requests') > 0,
            'usage' => $usage,
            'pending' => DB::table('agent_runs')->where('status', 'pending')->count(),
            'runs' => DB::table('agent_runs')->when($this->pendingOnly, fn ($q) => $q->where('status', 'pending'))
                ->latest('id')->paginate(10),
        ];
    }
}
