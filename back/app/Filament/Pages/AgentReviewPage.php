<?php

namespace App\Filament\Pages;

use App\Application\Ai\AgentDesk;
use App\Application\Ai\AgentFacts;
use App\Application\Ai\ManagementSnapshot;
use App\Filament\Support\NavigationGroup;
use App\Models\TeamMember;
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

    public bool $roleOnly = false;

    public function mount(): void
    {
        $agent = request()->query('agent');
        if (is_string($agent) && isset(AgentDesk::TASKS[$agent])) {
            $this->role = $agent;
            $this->roleOnly = true;
        }
    }

    public function updatedRole(): void
    {
        $this->resetPage();
    }

    public function updatedRoleOnly(): void
    {
        $this->resetPage();
    }

    public int $selection = 1;

    public int $days = 7;

    public string $locale = 'ka';

    public ?int $packageId = null;

    public int $cameraCount = 4;

    public function coordinate(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'role' => ['required', 'in:management'],
            'days' => ['required', 'in:1,7'],
            'packageId' => ['required', 'integer', 'exists:service_packages,id'],
            'cameraCount' => ['required', 'integer', 'between:1,256'],
        ]);
        if (! $this->hasCapacity(count(AgentDesk::TASKS))) {
            return;
        }
        $desk = app(AgentDesk::class);
        DB::transaction(function () use ($desk) {
            foreach (array_keys(AgentDesk::TASKS) as $role) {
                $selection = match ($role) {
                    'technical' => $this->cameraCount,
                    'competitor','quotation' => $this->packageId,
                    default => 0,
                };
                $desk->run($role, $selection, $this->days, false);
            }
        });
        $this->pendingOnly = false;
        $this->resetPage();
    }

    public ?int $planId = null;

    public bool $pendingOnly = false;

    public string $source = '';

    public string $price = '';

    public bool $promotion = false;

    public ?int $lead = null;

    public ?int $member = null;

    public string $kind = 'followup';

    public int $hours = 24;

    public function prepare(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(in_array($this->role, ['sales', 'crm', 'support'], true), 422);
        $facts = app(AgentFacts::class);
        $candidate = $facts->inbox($this->role)->findOrFail($id, ['id', 'message']);
        $this->lead = $candidate->id;
        $this->kind = $facts->suggestedKind($candidate);
        $this->reset('member');
    }

    public function assign(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'role' => ['in:sales,crm,support'],
            'lead' => ['required', 'integer', 'exists:contact_leads,id'],
            'member' => ['required', 'integer', 'exists:team_members,id,is_active,1'],
            'kind' => ['required', 'in:followup,warranty,repair,escalation'],
            'hours' => ['required', 'integer', 'between:1,720'],
        ]);
        $key = $this->lead.':'.$this->kind;
        $created = DB::transaction(function () use ($key) {
            DB::table('contact_leads')->where('id', $this->lead)->lockForUpdate()->firstOrFail();
            if (! app(AgentFacts::class)->inbox($this->role)->whereKey($this->lead)->exists()) {
                return false;
            }
            if (DB::table('agent_followups')->where('open_key', $key)->exists()) {
                return false;
            }

            return DB::table('agent_followups')->insert([
                'contact_lead_id' => $this->lead, 'team_member_id' => $this->member, 'kind' => $this->kind,
                'open_key' => $key, 'due_at' => now()->addHours($this->hours), 'created_by' => auth()->id(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        if (! $created) {
            $this->addError('lead', 'მოთხოვნა აღარ არის ხელმისაწვდომი ამ როლისთვის ან დავალება უკვე ღიაა.');

            return;
        }
        $this->reset('lead');
        $this->resetPage('tasks');
    }

    public function complete(int $task): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(DB::table('agent_followups')->where('id', $task)->whereNull('completed_at')->update([
            'completed_at' => now(), 'completed_by' => auth()->id(), 'updated_at' => now(), 'open_key' => null,
        ]) === 1, 409);
        $this->resetPage('tasks');
    }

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

    private function hasCapacity(int $runs): bool
    {
        abort_unless(static::canAccess(), 403);
        $this->resetErrorBag('capacity');
        $seconds = AgentDesk::secondsUntilCapacity($runs);
        if ($seconds > 0) {
            $this->addError('capacity', "წუთის ლიმიტი არასაკმარისია. სცადეთ ხელახლა {$seconds} წამში.");

            return false;
        }

        return true;
    }

    public function generate(bool $withModel = false): void
    {
        if (! $this->hasCapacity(1)) {
            return;
        }
        app(AgentDesk::class)->run($this->role, $this->selection, $this->days, $withModel, $this->role === 'technical' ? $this->planId : null, $this->locale);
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
        $usage = $today->selectRaw('SUM(input_tokens) as inputs, SUM(output_tokens) as outputs, SUM(estimated_usd) as estimated, COUNT(model) - COUNT(estimated_usd) as unknown')->first();

        return [
            'management' => ManagementSnapshot::read(),
            'candidates' => in_array($this->role, ['sales', 'crm', 'support'], true)
                ? app(AgentFacts::class)->inbox($this->role)
                    ->orderByDesc('lead_score')->oldest('id')->limit(10)->get(['id', 'lead_score', 'created_at']) : [],
            'members' => in_array($this->role, ['sales', 'crm', 'support'], true)
                ? TeamMember::active()->get(['id', 'first_name', 'last_name']) : [],
            'tasks' => in_array($this->role, ['sales', 'crm', 'support'], true)
                ? DB::table('agent_followups as f')->leftJoin('team_members as m', 'm.id', '=', 'f.team_member_id')
                    ->whereNull('f.completed_at')->orderBy('f.due_at')->orderBy('f.id')
                    ->paginate(10, ['f.*', 'm.first_name', 'm.last_name'], 'tasks') : null,
            'history' => $this->role === 'competitor' ? DB::table('market_observations')
                ->where('service_package_id', $this->selection)->latest('id')->limit(20)->get() : [],
            'roles' => array_keys(AgentDesk::TASKS),
            'limit' => (int) config('services.openai.desk_daily_requests'),
            'enabled' => filled(config('services.openai.api_key')) && (int) config('services.openai.desk_daily_requests') > 0,
            'usage' => $usage,
            'failures' => DB::table('agent_runs')->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
            'overdue' => DB::table('agent_followups')->whereNull('completed_at')->where('due_at', '<', now())->count(),
            'pending' => DB::table('agent_runs')->where('status', 'pending')->count(),
            'runs' => DB::table('agent_runs')
                ->when($this->roleOnly, fn ($q) => $q->where('agent', $this->role))
                ->when($this->pendingOnly, fn ($q) => $q->where('status', 'pending'))
                ->latest('id')->paginate(20),
        ];
    }
}
