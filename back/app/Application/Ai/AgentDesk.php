<?php

namespace App\Application\Ai;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

final class AgentDesk
{
    public const LABELS = [
        'inventory' => 'მარაგი',
        'procurement' => 'შესყიდვები',
        'supplier' => 'მომწოდებლები',
        'pricing' => 'ფასები',
        'catalog' => 'კატალოგი',
        'warranty' => 'გარანტია',
        'packages' => 'პაკეტები',
        'planning' => 'კამერების გეგმები',
        'knowledge' => 'ცოდნის ბაზა',
        'quality' => 'AI ხარისხი',
        'sales' => 'გაყიდვები',
        'technical' => 'ინჟინერია',
        'quotation' => 'ხარჯთაღრიცხვა',
        'finance' => 'ფინანსები',
        'marketing' => 'მარკეტინგი',
        'seo' => 'SEO',
        'competitor' => 'კონკურენტები',
        'crm' => 'CRM',
        'support' => 'მხარდაჭერა',
        'management' => 'მართვა',
    ];

    public const TASKS = [
        'inventory' => 'Prioritize stock counts. Separate unknown stock from confirmed shortages.',
        'procurement' => 'Plan replenishment checks for shortages without available offers. Never place orders.',
        'supplier' => 'Identify supplier renewal urgency and request lead time verification.',
        'pricing' => 'Prioritize checks for missing costs and explicit retail prices. Markup may supply a fallback.',
        'catalog' => 'Propose a catalog data cleanup sequence for missing SKUs and uncounted items.',
        'warranty' => 'Draft documentation checks for warranty gaps. Do not infer entitlement.',
        'packages' => 'Plan bundle completeness checks before quoting. Empty bundles may be services.',
        'planning' => 'Plan engineering review capacity for recent consented camera plans.',
        'knowledge' => 'Plan editorial review of incoming knowledge candidates. Never auto-approve.',
        'quality' => 'Recommend manual sampling of rejected drafts and review queue delays. Do not infer accuracy.',
        'sales' => 'Prioritize sales qualification, service discovery, consent and specialist handoff.',
        'technical' => 'Draft an IP CCTV proposal using calculator defaults. Flag recorder, storage and network checks. Ask about coverage and site constraints.',
        'quotation' => 'Draft a component estimate, separate installation, flag unknown costs and negative margin. Never promise a price or discount.',
        'finance' => 'Review estimated costs and profit, flag non-profitable estimates. These are not realized earnings.',
        'marketing' => 'Suggest an audience hypothesis and one ad draft. Events are not unique users or ad ROI.',
        'seo' => 'Prioritize missing metadata and propose keyword research steps. Noindex can be intentional. Do not infer search engine index status.',
        'competitor' => 'Compare manually sourced prices and promotions. State comparability limitations and missing evidence.',
        'crm' => 'Draft follow-up priorities and proposed staff responsibilities. No assignments or contacts have occurred.',
        'support' => 'Draft warranty intake questions and safe first-line triage. Escalate complex cases. Never request passwords or device access.',
        'management' => 'Prepare a KPI briefing with failed jobs, pending reviews and proposed next steps for each relevant team.',
    ];

    public const LANGUAGES = ['ka' => 'Georgian', 'en' => 'English', 'ru' => 'Russian'];

    private const RUNS_PER_MINUTE = 20;

    private static function sharedLimiter(): RateLimiter
    {
        return new RateLimiter(Cache::store('database'));
    }

    private static function recordAttempt(string $key, int $seconds): int
    {
        // SQLite can be busy upgrading a read transaction to a write. Only
        // retry the counter, never report creation or provider dispatch.
        // Stagger workers so simultaneous retries do not collide at fixed intervals.
        return retry(8, fn () => self::sharedLimiter()->hit($key, $seconds),
            fn (int $attempt): int => random_int(10, min(160, 20 * $attempt)),
            fn (Throwable $error) => $error instanceof QueryException
                && ($error->errorInfo[1] ?? null) === 5
                && str_contains($error->getMessage(), 'database is locked'));
    }

    public static function secondsUntilCapacity(int $runs): int
    {
        $key = 'desk:actor:'.auth()->id();

        $limiter = self::sharedLimiter();

        return $limiter->remaining($key, self::RUNS_PER_MINUTE) >= $runs
            ? 0 : max(1, $limiter->availableIn($key));
    }

    public static function allowed(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canAccessPanel(Filament::getPanel('admin'));
    }

    public function run(string $role, int $selection, int $days, bool $withModel, ?int $planId = null, string $locale = 'ka'): int
    {
        abort_unless(self::allowed(), 403);
        validator(compact('role', 'days', 'selection', 'planId', 'locale'), [
            'locale' => ['required', Rule::in(array_keys(self::LANGUAGES))],
            'planId' => ['nullable', Rule::prohibitedIf($role !== 'technical'), 'integer', Rule::exists('camera_plans', 'id')->whereNotNull('privacy_accepted_at')],
            'role' => ['required', Rule::in(array_keys(self::TASKS))],
            'days' => ['required', Rule::in([1, 7])],
            'selection' => match ($role) {
                'technical' => ['integer', 'between:1,256'],
                'quotation', 'competitor' => ['integer', 'min:1', 'exists:service_packages,id'],
                default => ['integer'],
            },
        ])->validate();

        self::expireInterrupted();
        $actor = auth()->id();
        abort_if(self::recordAttempt("desk:actor:$actor", 60) > self::RUNS_PER_MINUTE, 429);
        $id = DB::table('agent_runs')->insertGetId([
            'agent' => $role, 'actor_id' => $actor, 'status' => 'running',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $result = [];
        $stage = 'data';
        try {
            $facts = app(AgentFacts::class)->collect($role, $selection, $days, $planId);
            $result['facts'] = json_encode(['days' => $days] + $facts, JSON_THROW_ON_ERROR);
            $result['status'] = 'local';
            if (in_array($role, ['quotation', 'competitor'], true)) {
                $result['facts'] = json_encode(['package_id' => $selection, 'days' => $days] + $facts, JSON_THROW_ON_ERROR);
            }
            if ($withModel) {
                $stage = 'disabled';
                $limit = (int) config('services.openai.desk_daily_requests');
                $key = config('services.openai.api_key');
                if ($limit < 1 || blank($key)) {
                    throw new RuntimeException;
                }
                $stage = 'insufficient_data';
                if (isset($facts['incomplete']) || ($facts['observations'] ?? 1) === 0) {
                    throw new RuntimeException;
                }
                $stage = 'circuit_open';
                if (Cache::store('database')->has('desk:paused') || Cache::has('desk:paused')) {
                    throw new RuntimeException;
                }
                $stage = 'budget_busy';
                $model = config('services.openai.model');
                $reserve = function () use ($id, $limit, $model, &$stage) {
                    $stage = 'daily_limit';
                    $used = DB::table('agent_runs')->where('created_at', '>=', today())->whereNotNull('model')->count();
                    if ($used >= $limit || blank($model)) {
                        return false;
                    }

                    return DB::table('agent_runs')->where('id', $id)->where('status', 'running')
                        ->where('created_at', '>=', today())->whereNull('model')
                        ->update(['model' => $model, 'updated_at' => now()]) === 1;
                };
                // Nodes may have independent local caches. Serialize the count and
                // reservation in the shared database before any model request.
                $reserved = Cache::lock('desk:reserve', 10)->get(
                    fn () => Cache::store('database')->lock('desk:shared-reserve', 10)->get($reserve)
                );
                if (! $reserved) {
                    throw new RuntimeException;
                }
                $stage = 'provider';
                $result['model'] = $model;
                $response = Http::withToken($key)->acceptJson()->connectTimeout(4)->timeout(25)
                    ->post('https://api.openai.com/v1/responses', [
                        'store' => false, 'model' => $result['model'], 'max_output_tokens' => 800,
                        'instructions' => self::TASKS[$role].' Write a short '.self::LANGUAGES[$locale].' internal draft for human review. Use only supplied facts. No links, personal data, invented numbers, credentials or claims of completed actions.',
                        'input' => json_encode(['period_days' => $days] + $facts, JSON_THROW_ON_ERROR),
                    ]);
                if (! $response->successful()) {
                    throw new RuntimeException;
                }
                $stage = 'invalid_output';
                foreach (['input_tokens', 'output_tokens'] as $field) {
                    $count = $response->json("usage.$field");
                    if (is_int($count) && $count >= 0 && $count < 1000000) {
                        $result[$field] = $count;
                    }
                }
                $inputRate = config('services.openai.desk_input_rate');
                $outputRate = config('services.openai.desk_output_rate');
                if (isset($result['input_tokens'], $result['output_tokens']) &&
                    is_numeric($inputRate) && is_numeric($outputRate) &&
                    min($inputRate, $outputRate) >= 0 && max($inputRate, $outputRate) < 1000000) {
                    $result['estimated_usd'] = round(($result['input_tokens'] * $inputRate
                        + $result['output_tokens'] * $outputRate) / 1000000, 8);
                }
                $output = $response->json('output');
                if (! is_array($output) || ! array_is_list($output)) {
                    throw new RuntimeException;
                }
                $messages = collect($output)->reject(fn ($entry) => data_get($entry, 'type') === 'reasoning');
                $message = $messages->first();
                $parts = $message['content'] ?? null;
                if (($message['type'] ?? '') !== 'message' || ($message['status'] ?? 'completed') !== 'completed'
                    || ($message['role'] ?? 'assistant') !== 'assistant'
                    || ! is_array($parts) || count($parts) !== 1 || ! isset($parts[0])) {
                    throw new RuntimeException;
                }
                $part = $parts[0];
                $draft = $part['text'] ?? null;
                if ($response->json('status') !== 'completed' || $messages->count() !== 1 ||
                    ($part['type'] ?? '') !== 'output_text' || ! is_string($draft) || trim($draft) === '' ||
                    mb_strlen($draft) > 4000 || preg_match('~https?://|www\.|[<>@]|\d{9,}|[\x00-\x08]~iu', $draft)) {
                    throw new RuntimeException;
                }
                self::sharedLimiter()->clear('desk:failures');
                $result['draft'] = trim($draft);
                $result['status'] = 'pending';
            }
        } catch (Throwable $e) {
            if (in_array($stage, ['provider', 'invalid_output'], true) && self::recordAttempt('desk:failures', 120) >= 3) {
                Cache::store('database')->put('desk:paused', true, 120);
            }
            $result['status'] = 'failed';
            $result['error_code'] = $stage;
        }
        DB::table('agent_runs')->where('id', $id)->where('status', 'running')->update($result + ['updated_at' => now()]);

        return $id;
    }

    // Do not retry paid calls or overwrite an already reviewed draft.
    public static function expireInterrupted(): int
    {
        return DB::table('agent_runs')->where('status', 'running')
            ->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'error_code' => 'interrupted', 'updated_at' => now()]);
    }

    public function review(int $id, bool $approve): void
    {
        abort_unless(self::allowed(), 403);
        $changed = DB::table('agent_runs')->where('id', $id)->where('status', 'pending')->update([
            'status' => $approve ? 'approved' : 'rejected', 'reviewer_id' => auth()->id(),
            'reviewed_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($changed === 1, 409);
    }
}
