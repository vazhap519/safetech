<?php

namespace Tests\Feature;

use App\Application\Ai\AgentDesk;
use App\Application\Ai\AgentFacts;
use App\Filament\Pages\AgentReviewPage;
use App\Filament\Widgets\AgentDirectory;
use App\Models\AnalyticsEvent;
use App\Models\CameraPlan;
use App\Models\ContactLead;
use App\Models\Estimate;
use App\Models\QuoteCatalogItem;
use App\Models\SeoPage;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\Calculators\CctvEngineeringCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AgentDeskTest extends TestCase
{
    use RefreshDatabase;

    private function package(): ServicePackage
    {
        $service = Service::create(['name' => 'CCTV', 'slug' => 'agent-test', 'title' => 'CCTV',
            'description' => 'Camera', 'is_published' => true]);

        return ServicePackage::create(['service_id' => $service->id, 'title' => 'Camera kit', 'currency' => 'GEL']);
    }

    public function test_only_lead_roles_have_an_inbox(): void
    {
        $facts = app(AgentFacts::class);
        foreach (array_keys(AgentDesk::TASKS) as $role) {
            if (in_array($role, ['sales', 'support', 'crm'], true)) {
                $this->assertInstanceOf(Builder::class, $facts->inbox($role));

                continue;
            }

            try {
                $facts->inbox($role);
                $this->fail($role);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_catalog_facts_separate_unknown_stock_and_equal_gel_prices_without_returning_prices(): void
    {
        $id = $this->package()->service_id;
        foreach ([null, 0, 5, 6, null] as $i => $stock) {
            QuoteCatalogItem::create([
                'service_id' => $id, 'name' => 'Test', 'category' => 'camera', 'component_key' => 'sku-'.$i,
                'stock_quantity' => $stock, 'is_active' => $i !== 4, 'currency' => $i === 1 ? 'USD' : 'GEL',
                'exchange_rate' => 1, 'purchase_price' => 37, 'sale_price' => $i === 2 ? null : ($i === 3 ? 42 : 37),
            ]);
        }
        $facts = app(AgentFacts::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->assertSame(['depleted' => 1, 'low' => 1, 'unknown_stock' => 1], $facts->collect('inventory', 0, 7));
            $this->assertSame(['missing_cost' => 0, 'no_explicit_retail' => 1, 'equal_gel_prices' => 1], $facts->collect('pricing', 0, 7));
            $this->assertCount(2, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_twenty_scoped_fact_sets_exclude_raw_customer_and_supplier_fields(): void
    {
        $id = $this->package()->id;
        $this->assertSame(array_keys(AgentDesk::TASKS), array_keys(AgentDesk::LABELS));
        $fields = ['inventory' => 'depleted',
            'procurement' => 'shortages_without_offer',
            'supplier' => 'expired_offers',
            'pricing' => 'missing_cost',
            'catalog' => 'missing_sku',
            'warranty' => 'unspecified_months',
            'packages' => 'empty_packages',
            'planning' => 'consented_plans',
            'knowledge' => 'new_candidates',
            'quality' => 'rejected_runs',
            'sales' => 'new_leads', 'technical' => 'storage_tb', 'quotation' => 'incomplete',
            'finance' => 'non_profitable', 'marketing' => 'service_views', 'seo' => 'missing_title',
            'competitor' => 'observations', 'crm' => 'lost', 'support' => 'warranty_mentions', 'management' => 'failed_runs'];
        foreach ($fields as $role => $key) {
            $facts = app(AgentFacts::class)->collect($role, $role === 'technical' ? 4 : $id, 7);
            $this->assertArrayHasKey($key, $facts);
            foreach ($facts as $value) {
                $this->assertTrue(is_int($value) || is_float($value) || $value === null, $role);
            }
            if ($role === 'technical') {
                $this->assertGreaterThan(0, $facts['storage_tb']);
            }
        }
    }

    public function test_incomplete_or_mixed_model_output_never_enters_review(): void
    {
        $desk = $this->admin();
        $mixed = $this->answer('Partial');
        $mixed['output'][] = ['type' => 'function_call', 'name' => 'send'];
        $refusal = $this->answer('Partial');
        $refusal['output'][0]['content'][] = ['type' => 'refusal'];
        $partial = $this->answer('Partial');
        $partial['output'][0]['status'] = 'incomplete';
        Http::fakeSequence()->push($mixed)->push($refusal)->push($partial);
        foreach (['sales', 'support', 'management'] as $role) {
            $id = $desk->run($role, 1, 7, true);
            $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => 'failed', 'error_code' => 'invalid_output', 'draft' => null]);
        }
        Http::assertSentCount(3);
    }

    public function test_finance_separates_cancelled_and_credited_estimates_from_active_balances(): void
    {
        $record = ['client_name' => 'Private', 'cost_total' => 110, 'profit_total' => -10, 'final_total' => 100];
        $estimate = Estimate::create($record);
        $estimate->payments()->create(['amount' => 35, 'paid_at' => now()]);
        Estimate::create($record + ['payment_status' => 'cancelled']);
        Estimate::create($record + ['payment_status' => 'credited']);
        $facts = app(AgentFacts::class)->collect('finance', 1, 7);
        $this->assertSame(1, $facts['estimates']);
        $this->assertSame(2, $facts['excluded_cancelled_or_credited']);
        $this->assertEquals(65, $facts['outstanding']);
        $this->assertEquals(35, $facts['payments']);
        $this->assertEquals(-10, $facts['estimated_profit']);
        $this->assertSame(1, $facts['non_profitable']);
        $this->assertSame(1, $facts['unverified_invoices']);
    }

    public function test_quotation_flags_negative_margin_on_lower_fixed_price_without_changing_catalog(): void
    {
        $package = $this->package();
        $package->update(['price_status' => ServicePackage::PRICE_FIXED, 'display_price' => 120]);
        $item = QuoteCatalogItem::create(['name' => 'Kit', 'service_id' => $package->service_id,
            'category' => 'camera', 'component_key' => 'cam', 'sale_price' => 100, 'purchase_price' => 70, 'is_active' => true]);
        $package->items()->create(['quote_catalog_item_id' => $item->id, 'quantity' => 2]);
        $facts = app(AgentFacts::class)->collect('quotation', $package->id, 7);
        $this->assertEquals(200, $facts['component_total_gel']);
        $this->assertEquals(120, $facts['fixed_offer_gel']);
        $this->assertEquals(-16.67, $facts['gross_margin_percent']);
        $this->assertSame(1, $facts['loss_warning']);
        $this->assertEquals(120, $package->fresh()->display_price);
    }

    public function test_marketing_seo_and_competitor_use_periods_without_sending_identifiers(): void
    {
        $this->freezeTime();
        $desk = $this->admin();
        Http::fake(['*' => Http::response($this->answer('შემოწმება'))]);
        $package = $this->package();
        foreach ([0, 0, 8] as $days) {
            AnalyticsEvent::create(['event_type' => 'service_view', 'visitor_hash' => 'private-marker', 'created_at' => now()->subDays($days)]);
        }
        foreach ([0 => 120.25, 8 => 180.5, 16 => 10] as $days => $price) {
            DB::table('market_observations')->insert(['actor_id' => auth()->id(), 'service_package_id' => $package->id,
                'price_gel' => $price, 'source' => 'https://example.org/private-marker', 'promotion' => false, 'created_at' => now()->subDays($days)]);
        }
        $facts = app(AgentFacts::class);
        $before = $facts->collect('seo', 1, 7);
        SeoPage::create(['key' => 'agent-test', 'slug' => 'agent-test', 'title' => 'private-marker', 'description' => ' ', 'keywords' => []]);
        $seo = $facts->collect('seo', 1, 7);
        $this->assertSame($before['pages_with_issues'] + 1, $seo['pages_with_issues']);
        $this->assertSame($before['missing_description'] + 1, $seo['missing_description']);
        $stats = $facts->collect('marketing', 1, 7);
        $this->assertSame(2, $stats['service_views']);
        $this->assertSame(1, $stats['previous_service_views']);
        $this->assertSame(1, $stats['unique_viewers']);
        $this->assertEquals(-60.25, $facts->collect('competitor', $package->id, 7)['lowest_delta_gel']);
        foreach (['marketing', 'seo', 'competitor'] as $role) {
            $id = $desk->run($role, $package->id, 7, true);
            $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => 'pending']);
        }
        foreach (Http::recorded() as [$request]) {
            $this->assertStringNotContainsString('private-marker', $request->body());
        }
    }

    public function test_shared_lead_inbox_prepares_but_does_not_assign_until_confirmed(): void
    {
        $this->admin();
        Http::fake();
        $member = TeamMember::create(['first_name' => 'QA', 'last_name' => 'Tech', 'position' => 'Support', 'is_active' => true]);
        $lead = ContactLead::create(['source' => 'ai-assistant', 'message' => 'საგარანტიო მოთხოვნა private-marker',
            'priority' => 'high', 'lead_score' => 95]);
        $facts = app(AgentFacts::class);
        $this->assertSame(1, $facts->collect('sales', 1, 7)['priority_unassigned']);
        $this->assertSame(1, $facts->collect('support', 1, 7)['pending_support']);
        $this->assertSame(1, $facts->collect('crm', 1, 7)['unassigned_open_leads']);
        $panel = Livewire::test(AgentReviewPage::class)
            ->set('role', 'support')->assertSee('95 ქულა')->assertDontSee('private-marker')
            ->call('prepare', $lead->id)->assertSet('kind', 'warranty')->assertSet('lead', $lead->id);
        $this->assertDatabaseCount('agent_followups', 0);
        $panel->set('member', $member->id)->call('assign')->assertHasNoErrors()->assertDontSee('95 ქულა');
        $this->assertDatabaseHas('agent_followups', ['contact_lead_id' => $lead->id, 'kind' => 'warranty']);
        foreach (['crm', 'sales', 'support'] as $role) {
            $this->assertFalse($facts->inbox($role)->whereKey($lead)->exists());
        }
        Http::assertNothingSent();
    }

    public function test_large_plan_counts_every_camera_and_keeps_contact_and_layout_private(): void
    {
        $desk = $this->admin();
        $layout = ['recordingDays' => 21, 'cameras' => array_fill(0, 40, ['bitrateMbps' => 4, 'x' => 123.458])];
        $result = app(CctvEngineeringCalculator::class)->calculatePlan($layout);
        $this->assertSame(40, $result['camera_count']);
        $maximum = app(CctvEngineeringCalculator::class)->calculatePlan(['cameras' => array_fill(0, 128, [])]);
        $this->assertSame(128, $maximum['camera_count']);
        $this->assertEquals(160, $result['video_peak_mbps']);
        $plan = CameraPlan::create(['title' => 'Private title', 'contact_name' => 'private-marker',
            'contact_phone' => '+995555000000', 'status' => 'new', 'privacy_accepted_at' => now(), 'layout' => $layout]);
        Http::fake(['*' => Http::response($this->answer('ტექნიკური ანალიზი'))]);
        $id = $desk->run('technical', 1, 7, true, $plan->id);
        $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => 'pending']);
        Http::assertSent(function ($request) use ($result) {
            $data = json_decode($request['input'], true);

            return $data['cameras'] === 40 && $data['storage_days'] === 21 &&
                $data['storage_tb'] == $result['storage_required_tb'] && ! str_contains($request->body(), 'private-marker') &&
                ! str_contains($request->body(), '123.458') && ! isset($data['plan_id']);
        });
    }

    public function test_batch_waits_for_capacity_without_spending_the_remaining_slots(): void
    {
        $this->admin();
        Http::fake();
        $panel = Livewire::test(AgentReviewPage::class)->set('role', 'management')
            ->set('packageId', $this->package()->id)->assertSee('შეიქმნება 20 ანგარიში')
            ->call('generate', false)->call('coordinate')->assertHasErrors(['capacity'])
            ->assertSee('სცადეთ ხელახლა');
        $this->assertDatabaseCount('agent_runs', 1);
        $this->assertSame(0, AgentDesk::secondsUntilCapacity(19));
        $this->assertSame(1, Cache::store('database')->get('desk:actor:'.auth()->id()));
        $this->assertGreaterThan(0, AgentDesk::secondsUntilCapacity(20));
        $this->travel(61)->seconds();
        $panel->call('coordinate')->assertHasNoErrors()->call('generate', false)->assertHasErrors(['capacity']);
        $this->assertDatabaseCount('agent_runs', 21);
        Http::assertNothingSent();
    }

    public function test_management_coordinates_twenty_local_reports_with_no_paid_requests(): void
    {
        $this->admin();
        Http::fake();
        $package = $this->package();
        $panel = Livewire::test(AgentReviewPage::class)->set('role', 'management')
            ->call('coordinate')->assertHasErrors(['packageId']);
        $this->assertDatabaseCount('agent_runs', 0);
        $panel->set('packageId', $package->id)->set('cameraCount', 8)->call('coordinate')->assertHasNoErrors();
        $reports = DB::table('agent_runs')->where('status', 'local')->orderBy('id')->get();
        $this->assertSame(array_keys(AgentDesk::TASKS), $reports->pluck('agent')->all());
        $this->assertSame(8, json_decode($reports->firstWhere('agent', 'technical')->facts, true)['cameras']);
        $this->assertSame($package->id, json_decode($reports->firstWhere('agent', 'quotation')->facts, true)['package_id']);
        Http::assertNothingSent();
    }

    #[DataProvider('languages')]
    public function test_all_provider_routes_use_requested_language_and_role(string $locale, string $language, string $answer): void
    {
        $this->admin();
        $package = $this->package();
        $item = QuoteCatalogItem::create(['name' => 'Camera', 'service_id' => $package->service_id,
            'category' => 'camera', 'component_key' => 'cam', 'sale_price' => 90, 'purchase_price' => 70, 'is_active' => true]);
        $package->items()->create(['quote_catalog_item_id' => $item->id, 'quantity' => 1]);
        DB::table('market_observations')->insert(['actor_id' => auth()->id(), 'service_package_id' => $package->id, 'price_gel' => 110,
            'source' => 'https://example.org/kit', 'promotion' => false, 'created_at' => now()]);
        $expected = array_keys(AgentDesk::TASKS);
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/v1/responses' => function ($request) use (&$expected, $answer, $language) {
            $role = array_shift($expected);
            $this->assertStringStartsWith(AgentDesk::TASKS[$role], $request['instructions']);
            $this->assertStringContainsString("short $language internal draft", $request['instructions']);
            $this->assertSame(800, $request['max_output_tokens']);

            return Http::response($this->answer($answer.' '.$role));
        }]);
        $panel = Livewire::test(AgentReviewPage::class)->set('locale', $locale);
        foreach (array_keys(AgentDesk::TASKS) as $role) {
            $panel->set('role', $role)->set('selection', $role === 'technical' ? 4 : $package->id)
                ->call('generate', true)->assertHasNoErrors()->assertSee($answer.' '.$role);
            $this->assertDatabaseHas('agent_runs', ['agent' => $role, 'draft' => $answer.' '.$role, 'status' => 'pending']);
        }
        Http::assertSentCount(20);
        $this->assertSame([], $expected);
    }

    public static function languages(): array
    {
        return [['ka', 'Georgian', 'პროექტი'], ['en', 'English', 'Draft'], ['ru', 'Russian', 'Черновик']];
    }

    public function test_budget_survives_cache_loss_and_interruptions_do_not_retry_or_overwrite(): void
    {
        $desk = $this->admin();
        $this->freezeTime();
        config(['services.openai.desk_daily_requests' => 1]);
        Http::fake(['*' => function () {
            $this->travel(11)->minutes();
            $this->assertSame(1, AgentDesk::expireInterrupted());

            return Http::response($this->answer('Late answer'));
        }]);
        $id = $desk->run('management', 1, 1, true);
        $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => 'failed', 'error_code' => 'interrupted', 'draft' => null]);
        RateLimiter::clear('desk:day:'.now()->toDateString());
        $blocked = $desk->run('sales', 1, 7, true);
        $this->assertDatabaseHas('agent_runs', ['id' => $blocked, 'error_code' => 'daily_limit']);
        Http::assertSentCount(1);
        $this->assertSame(0, AgentDesk::expireInterrupted());
    }

    public function test_separate_local_caches_respect_the_shared_database_reservation(): void
    {
        $desk = $this->admin();
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/*' => Http::response($this->answer('Draft'))]);
        $lock = Cache::store('database')->lock('desk:shared-reserve', 10);
        $this->assertTrue($lock->get());

        try {
            $id = $desk->run('sales', 1, 7, true);
            Http::assertNothingSent();
            $this->assertDatabaseHas('agent_runs', ['id' => $id, 'error_code' => 'budget_busy', 'model' => null]);
        } finally {
            $lock->release();
        }
        $id = $desk->run('sales', 1, 7, true);
        $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => 'pending']);
        Http::assertSentCount(1);
    }

    public function test_busy_shared_budget_lock_never_dispatches_an_unreserved_call(): void
    {
        $desk = $this->admin();
        Http::fake();
        $lock = Cache::lock('desk:reserve', 10);
        $this->assertTrue($lock->get());
        try {
            $id = $desk->run('seo', 1, 7, true);
            $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => 'failed', 'model' => null]);
            Http::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_dashboard_links_to_each_role_and_scopes_run_history(): void
    {
        Http::fake();
        $this->assertFalse(AgentDirectory::canView());
        $desk = $this->admin();
        $this->assertTrue(AgentDirectory::canView());
        $sales = $desk->run('sales', 1, 7, false);
        $seo = $desk->run('seo', 1, 7, false);
        DB::table('agent_runs')->where('id', $seo)->update(['status' => 'pending']);
        $directory = Livewire::test(AgentDirectory::class)->assertSee('დასამტკიცებელი 1');
        foreach (array_keys(AgentDesk::TASKS) as $role) {
            $directory->assertSee(AgentReviewPage::getUrl(['agent' => $role]), false);
        }
        Livewire::withQueryParams(['agent' => 'seo'])->test(AgentReviewPage::class)
            ->assertSet('role', 'seo')->assertSet('roleOnly', true)
            ->assertSee("agent-run-{$seo}", false)->assertDontSee("agent-run-{$sales}", false)
            ->set('role', 'sales')->assertDontSee("agent-run-{$seo}", false)
            ->set('roleOnly', false)->assertSee("agent-run-{$seo}", false);
        Http::assertNothingSent();
    }

    public function test_external_team_is_read_only_and_rejects_unsafe_reports(): void
    {
        Http::fake();
        $this->admin();
        config(['cms.management_snapshot' => null]);
        Livewire::test(AgentReviewPage::class)->assertDontSee('გარე გუნდი');
        $path = tempnam(sys_get_temp_dir(), 'team');
        config(['cms.management_snapshot' => $path]);
        try {
            $agents = array_fill_keys(['ceo', 'cfo', 'coo', 'automation-security-engineer'], []);
            foreach (range(1, 16) as $id) {
                $agents['specialist-'.$id] = ['pending' => 3];
            }
            $report = [
                'version' => 1, 'generated_at' => '2025-01-01T12:30:00.123456+04:00',
                'scope' => 'READ_ONLY_MANAGEMENT; NO_AI; NO_TASK_EXECUTION',
                'ceo' => ['registry_verified' => true, 'registered_agents' => 20, 'specializations' => 187, 'orphan_tasks' => 2],
                'cfo' => ['paid_ai_disabled' => true],
                'coo' => ['execution_allowed_by_this_tool' => false, 'task_counts_by_agent' => $agents],
                'automation-security-engineer' => ['original_stop_flags' => array_fill_keys(['STOP', 'EMAIL_STOP', 'LOCAL_STOP', 'ADS_STOP'], true)],
                'ignored' => 'private-marker',
            ];
            file_put_contents($path, json_encode($report));
            Livewire::test(AgentReviewPage::class)->assertSee('specialist-16')->assertSee('pending — 3')
                ->assertSee('სპეციალიზაციები — 187')->assertSee('დაუკავშირებელი დავალებები — 2')
                ->assertSee('2025-01-01 12:30:00 +04:00')->assertSee('რეალურ დროში არ ახლდება')
                ->assertSee('automation-security-engineer')->assertDontSee('private-marker');
            $financial = $report;
            $financial['cfo'] += [
                'recorded_ai_usage_usd' => ['daily' => 0.120001, 'monthly' => 1.2],
                'reservation_exposure_usd' => ['daily' => 0.2, 'monthly' => 1.5],
                'unresolved_reservations' => 2,
            ];
            $financial['coo']['unread_internal_messages_for_roles'] = array_fill_keys(
                ['ceo', 'coo', 'cfo', 'automation-security-engineer'], 4
            );
            file_put_contents($path, json_encode($financial));
            Livewire::test(AgentReviewPage::class)->assertSee('0.120001')->assertSee('0.200000')
                ->assertDontSee('0.320001')->assertSee('1.500000')->assertSee('დაუხურავი რეზერვები — 2')
                ->assertSee('წაუკითხავი შიდა შეტყობინებები — 4');
            foreach (['cfo.recorded_ai_usage_usd.daily' => '0.2', 'cfo.reservation_exposure_usd.monthly' => -1,
                'cfo.unresolved_reservations' => null, 'coo.unread_internal_messages_for_roles.ceo' => false] as $key => $value) {
                $bad = $financial;
                data_set($bad, $key, $value);
                file_put_contents($path, json_encode($bad));
                Livewire::test(AgentReviewPage::class)->assertSee('გარე ანგარიში მიუწვდომელია');
            }
            $financial['cfo']['reservation_exposure_usd'] = null;
            $financial['cfo']['unresolved_reservations'] = null;
            $financial['coo']['unread_internal_messages_for_roles'] = null;
            file_put_contents($path, json_encode($financial));
            Livewire::test(AgentReviewPage::class)->assertSee('რეზერვების მონაცემები მიუწვდომელია')
                ->assertDontSee('დაუხურავი რეზერვები — 0')->assertDontSee('წაუკითხავი შიდა შეტყობინებები');
            $mapped = $report;
            foreach (range(1, 187) as $id) {
                $mapped['skill_owners']['skill-'.$id] = 'specialist-16';
            }
            file_put_contents($path, json_encode($mapped));
            Livewire::test(AgentReviewPage::class)->assertSee('skill-187 → specialist-16');
            $mapped['skill_owners']['skill-187'] = 'unregistered';
            file_put_contents($path, json_encode($mapped));
            Livewire::test(AgentReviewPage::class)->assertSee('გარე ანგარიში მიუწვდომელია')->assertDontSee('skill-1');
            unset($mapped['skill_owners']['skill-187']);
            file_put_contents($path, json_encode($mapped));
            Livewire::test(AgentReviewPage::class)->assertSee('გარე ანგარიში მიუწვდომელია');
            $report['ceo']['specializations'] = 0;
            $report['ceo']['orphan_tasks'] = 0;
            file_put_contents($path, json_encode($report));
            Livewire::test(AgentReviewPage::class)->assertSee('სპეციალიზაციები — 0')
                ->assertDontSee('დაუკავშირებელი დავალებები');
            foreach (['ceo.specializations' => '187', 'ceo.orphan_tasks' => -1,
                'cfo.paid_ai_disabled' => false, 'coo.execution_allowed_by_this_tool' => true,
                'automation-security-engineer.original_stop_flags.STOP' => false,
                'coo.task_counts_by_agent.ceo' => null, 'coo.task_counts_by_agent.extra' => [],
                'coo.task_counts_by_agent.cfo.pending' => -1, 'generated_at' => 'invalid'] as $key => $value) {
                $bad = $report;
                data_set($bad, $key, $value);
                file_put_contents($path, json_encode($bad));
                Livewire::test(AgentReviewPage::class)->assertSee('გარე ანგარიში მიუწვდომელია')
                    ->assertDontSee('specialist-16');
            }
            $this->assertDatabaseCount('agent_runs', 0);
            Http::assertNothingSent();
        } finally {
            unlink($path);
        }
    }

    private function admin(): AgentDesk
    {
        $admin = User::factory()->create(['is_admin' => true]);
        config(['cms.admin.email' => $admin->email, 'services.openai.desk_daily_requests' => 20,
            'services.openai.api_key' => 'test-only']);
        $this->actingAs($admin);

        return app(AgentDesk::class);
    }

    private function answer(string $text): array
    {
        return ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]],
            'usage' => ['input_tokens' => 101, 'output_tokens' => 42]];
    }

    public function test_all_twenty_roles_generate_reviewable_drafts_without_external_actions(): void
    {
        $desk = $this->admin();
        $package = $this->package();
        $item = QuoteCatalogItem::create(['name' => 'Private supplier', 'service_id' => $package->service_id,
            'category' => 'camera', 'component_key' => 'camera', 'sale_price' => 100, 'purchase_price' => 70, 'is_active' => true]);
        $package->items()->create(['quote_catalog_item_id' => $item->id, 'quantity' => 2]);
        DB::table('market_observations')->insert(['service_package_id' => $package->id, 'actor_id' => auth()->id(),
            'source' => 'https://example.org/test', 'price_gel' => 210, 'promotion' => true, 'created_at' => now()]);
        Http::fake(['api.openai.com/*' => Http::response($this->answer('გადაამოწმეთ მონაცემები.'))]);
        foreach (AgentDesk::TASKS as $role => $task) {
            $id = $desk->run($role, $role === 'technical' ? 4 : $package->id, 7, true);
            $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => 'pending', 'agent' => $role, 'input_tokens' => 101]);
            $desk->review($id, $role !== 'finance');
            $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => $role === 'finance' ? 'rejected' : 'approved']);
        }
        $this->assertCount(20, AgentDesk::TASKS);
        Http::assertSentCount(20);
        foreach (Http::recorded() as [$req]) {
            $this->assertFalse($req['store']);
            $this->assertFalse(isset($req['tools']));
            $this->assertStringNotContainsString('example.org', $req['input']);
            $this->assertStringNotContainsString('Private supplier', $req['input']);
        }
        $this->assertEquals(200, app(AgentFacts::class)->collect('quotation', $package->id, 7)['component_total_gel']);
        $this->assertEquals(100, $item->fresh()->sale_price);
        $this->expectException(HttpException::class);
        $desk->review($id, false);
    }

    public function test_transient_sqlite_contention_does_not_duplicate_agent_work(): void
    {
        $desk = $this->admin();
        Http::fake(['api.openai.com/*' => Http::response($this->answer('Local draft'))]);
        $busy = 0;
        DB::connection()->beforeExecuting(function ($sql, $bindings) use (&$busy) {
            if ($busy < 5 && str_starts_with($sql, 'insert or ignore into "cache"') && str_contains(implode(' ', $bindings), 'desk:actor:')) {
                $busy++;
                $cause = new \PDOException('database is locked');
                $cause->errorInfo = ['HY000', 5, 'database is locked'];
                throw new QueryException('sqlite', $sql, $bindings, $cause);
            }
        });

        $id = $desk->run('sales', 1, 1, true);
        $this->assertSame(5, $busy);
        $this->assertDatabaseCount('agent_runs', 1);
        $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => 'pending']);
        Http::assertSentCount(1);
    }

    public function test_failure_pause_survives_switching_local_caches_and_expires(): void
    {
        $desk = $this->admin();
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/*' => Http::sequence()->pushStatus(503)->pushStatus(503)->pushStatus(503)
            ->push($this->answer('Recovered'))]);
        for ($i = 0; $i < 3; $i++) {
            $desk->run('sales', 1, 1, true);
            Cache::store('array')->flush();
        }
        $blocked = $desk->run('finance', 1, 1, true);
        Http::assertSentCount(3);
        $this->assertDatabaseHas('agent_runs', ['id' => $blocked, 'error_code' => 'circuit_open', 'model' => null]);
        $local = $desk->run('inventory', 1, 1, false);
        $this->assertDatabaseHas('agent_runs', ['id' => $local, 'status' => 'local']);
        $this->travel(121)->seconds();
        $resumed = $desk->run('finance', 1, 1, true);
        Http::assertSentCount(4);
        $this->assertDatabaseHas('agent_runs', ['id' => $resumed, 'status' => 'pending']);
    }

    public function test_invalid_output_opens_circuit_and_does_not_store_content(): void
    {
        $desk = $this->admin();
        Http::fake(['*' => Http::response($this->answer('<script>untrusted</script>'))]);
        for ($i = 0; $i < 4; $i++) {
            $desk->run('finance', 1, 1, true);
        }
        Http::assertSentCount(3);
        $this->assertDatabaseHas('agent_runs', ['error_code' => 'circuit_open', 'draft' => null]);
        $this->assertDatabaseCount('agent_runs', 4);
        $this->assertSame(0, DB::table('agent_runs')->whereNotNull('draft')->count());
    }

    public function test_local_mode_and_disabled_or_exhausted_budget(): void
    {
        $desk = $this->admin();
        Http::fake(['*' => Http::response($this->answer('Draft'))]);
        config(['services.openai.desk_daily_requests' => 0]);
        $desk->run('crm', 1, 1, false);
        $desk->run('crm', 1, 1, true);
        Http::assertNothingSent();
        $this->assertDatabaseHas('agent_runs', ['status' => 'local']);
        $this->assertDatabaseHas('agent_runs', ['error_code' => 'disabled']);
        config(['services.openai.desk_daily_requests' => 1]);
        $desk->run('crm', 1, 1, true);
        $desk->run('crm', 1, 1, true);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('agent_runs', ['error_code' => 'daily_limit']);
    }

    public function test_other_admin_cannot_run_agents(): void
    {
        $desk = $this->admin();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->expectException(HttpException::class);
        $desk->run('sales', 1, 7, true);
    }

    public function test_admin_panel_generates_local_report_and_reviews_draft(): void
    {
        $this->admin();
        Http::fake(['*' => Http::response($this->answer('მართვის პროექტი'))]);
        $panel = Livewire::test(AgentReviewPage::class)
            ->assertSee('ლოკალური ანგარიში')
            ->set('role', 'technical')->set('selection', 0)->call('generate', false)
            ->assertHasErrors(['selection'])
            ->set('selection', 4)->call('generate', false)->assertSee('storage tb');
        Http::assertNothingSent();
        $panel->set('role', 'management')->call('generate', true)
            ->assertSee('მართვის პროექტი')->set('pendingOnly', true)->assertDontSee('storage tb');
        $id = DB::table('agent_runs')->where('status', 'pending')->value('id');
        $panel->call('decide', $id, true)->assertDontSee('მართვის პროექტი');
        $this->assertDatabaseHas('agent_runs', ['id' => $id, 'status' => 'approved', 'reviewer_id' => auth()->id()]);
        Http::assertSentCount(1);
    }

    public function test_panel_denies_unconfigured_user(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        Livewire::test(AgentReviewPage::class)->assertForbidden();
    }

    public function test_market_observations_are_manual_scoped_and_not_forwarded(): void
    {
        $this->admin();
        Http::fake();
        $package = $this->package();
        $panel = Livewire::test(AgentReviewPage::class)
            ->set('role', 'competitor')->set('selection', $package->id)
            ->set('source', 'https://example.org/?token=secret')->set('price', '-1')
            ->call('recordObservation')->assertHasErrors(['source', 'price']);
        $this->assertDatabaseCount('market_observations', 0);
        $panel->set('source', 'https://example.org/kit')->set('price', '199.95')
            ->set('promotion', true)->call('recordObservation')->assertHasNoErrors()
            ->assertSee('https://example.org/kit')->call('generate', false)->assertSee('199.95');
        $this->assertSame(1, app(AgentFacts::class)->collect('competitor', $package->id, 7)['promotions']);
        $this->travel(8)->days();
        $this->assertSame(0, app(AgentFacts::class)->collect('competitor', $package->id, 7)['observations']);
        $this->assertDatabaseCount('market_observations', 1);
        Http::assertNothingSent();
    }

    public function test_followup_requires_active_owner_and_tracks_overdue_work_without_disclosing_contact(): void
    {
        $this->admin();
        Http::fake();
        $person = TeamMember::create(['first_name' => 'Agent', 'last_name' => 'Test', 'position' => 'Support', 'is_active' => false]);
        $lead = ContactLead::create(['source' => 'test', 'message' => 'warranty case', 'phone' => '555123456']);
        $panel = Livewire::test(AgentReviewPage::class)
            ->set('role', 'support')->set('kind', 'warranty')->set('lead', $lead->id)
            ->set('member', $person->id)->call('assign')->assertHasErrors(['member']);
        $person->update(['is_active' => true]);
        $panel->call('assign')->assertHasNoErrors()->assertSee('Agent Test')->assertDontSee('555123456')
            ->set('lead', $lead->id)->call('assign')->assertHasErrors(['lead']);
        $this->assertDatabaseCount('agent_followups', 1);
        $this->travel(25)->hours();
        $this->assertSame(1, app(AgentFacts::class)->collect('crm', 1, 7)['overdue_followups']);
        $panel->call('complete', DB::table('agent_followups')->value('id'));
        $this->assertDatabaseHas('agent_followups', ['completed_by' => auth()->id(), 'open_key' => null]);
        $this->assertSame(0, app(AgentFacts::class)->collect('crm', 1, 7)['overdue_followups']);
        Http::assertNothingSent();
    }

    public function test_usage_estimates_remain_unknown_without_rates_and_survive_rate_changes(): void
    {
        $desk = $this->admin();
        Http::fake(['*' => Http::response($this->answer('Draft'))]);
        config(['services.openai.desk_input_rate' => null, 'services.openai.desk_output_rate' => null]);
        $first = $desk->run('finance', 1, 7, true);
        $this->assertDatabaseHas('agent_runs', ['id' => $first, 'estimated_usd' => null]);
        config(['services.openai.desk_input_rate' => 2, 'services.openai.desk_output_rate' => 5]);
        $second = $desk->run('management', 1, 1, true);
        config(['services.openai.desk_input_rate' => 0]);
        $this->assertEqualsWithDelta(0.000412, (float) DB::table('agent_runs')->where('id', $second)->value('estimated_usd'), 0.00000001);
    }

    public function test_scheduled_briefing_respects_shared_database_lock(): void
    {
        Http::fake();
        config(['cache.default' => 'array']);
        $lock = Cache::store('database')->lock('desk:briefing:daily', 90);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('agents:briefing')->assertFailed();
            $this->assertDatabaseCount('agent_runs', 0);
        } finally {
            $lock->release();
        }

        $this->artisan('agents:briefing')->assertSuccessful();
        $this->assertDatabaseCount('agent_runs', 1);
        Http::assertNothingSent();
    }

    public function test_expired_briefing_owner_cannot_release_successor_lock(): void
    {
        Http::fake();
        $this->freezeTime();
        $store = Cache::store('database');
        $first = $store->lock('desk:briefing:daily', 90);
        $this->assertTrue($first->get());
        $this->travel(91)->seconds();
        $second = $store->lock('desk:briefing:daily', 90);
        $this->assertTrue($second->get());

        try {
            $this->assertFalse($first->release());
            $this->artisan('agents:briefing')->assertFailed();
            $this->assertDatabaseCount('agent_runs', 0);
        } finally {
            $second->release();
        }

        $this->artisan('agents:briefing')->assertSuccessful();
        $this->artisan('agents:briefing')->assertSuccessful();
        $this->assertDatabaseCount('agent_runs', 1);
        Http::assertNothingSent();
    }

    public function test_abandoned_briefing_lock_recovers_after_lease_expiry(): void
    {
        Http::fake();
        $this->freezeTime();
        $lock = Cache::store('database')->lock('desk:briefing:weekly', 90);
        $this->assertTrue($lock->get());
        $this->artisan('agents:briefing --weekly')->assertFailed();
        $this->travel(91)->seconds();
        $this->artisan('agents:briefing --weekly')->assertSuccessful();
        $this->artisan('agents:briefing --weekly')->assertSuccessful();
        $this->assertDatabaseCount('agent_runs', 1);
        $this->assertDatabaseHas('agent_runs', ['status' => 'weekly']);
        Http::assertNothingSent();
    }

    public function test_briefing_period_key_rejects_duplicate_database_inserts(): void
    {
        Http::fake();
        $this->travelTo(Carbon::parse('2026-12-28 09:10:00', 'Asia/Tbilisi')->setTimezone(config('app.timezone')));
        $this->artisan('agents:briefing')->assertSuccessful();
        $this->artisan('agents:briefing --weekly')->assertSuccessful();
        $this->assertDatabaseHas('agent_runs', ['briefing_key' => 'daily:2026-12-28']);
        $this->assertDatabaseHas('agent_runs', ['briefing_key' => 'weekly:2026-12-28']);
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('agent_runs')->insert([
            'agent' => 'management', 'status' => 'daily', 'actor_id' => 0,
            'briefing_key' => 'daily:2026-12-28',
        ]);
    }

    public function test_scheduled_briefings_are_local_and_repeat_safe(): void
    {
        Http::fake();
        $this->travelTo(Carbon::parse('2026-12-28 09:10:00', 'Asia/Tbilisi')->setTimezone(config('app.timezone')));
        for ($i = 0; $i < 2; $i++) {
            $this->artisan('agents:briefing')->assertSuccessful();
            $this->artisan('agents:briefing --weekly')->assertSuccessful();
        }
        $this->assertDatabaseCount('agent_runs', 2);
        $this->travel(1)->day();
        $this->artisan('agents:briefing')->assertSuccessful();
        $this->artisan('agents:briefing --weekly')->assertSuccessful();
        $this->assertDatabaseCount('agent_runs', 3);
        $data = json_decode(DB::table('agent_runs')->where('status', 'weekly')->value('facts'), true);
        $this->assertArrayHasKey('management_failed_runs', $data);
        $this->assertSame(7, $data['days']);
        Http::assertNothingSent();
    }

    public function test_all_twenty_roles_reject_revoked_admin_without_reserving_budget(): void
    {
        $desk = $this->admin();
        $package = $this->package();
        config(['cms.admin.email' => 'revoked@example.test']);
        Http::preventStrayRequests();
        Http::fake();

        foreach (array_keys(AgentDesk::TASKS) as $role) {
            try {
                $desk->run($role, $role === 'technical' ? 4 : $package->id, 7, true);
                $this->fail($role);
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode(), $role);
            }
        }

        $this->assertDatabaseCount('agent_runs', 0);
        Http::assertNothingSent();
    }

    public function test_assignment_rechecks_role_scope_and_existing_open_task(): void
    {
        $this->admin();
        Http::fake();
        $member = TeamMember::create(['first_name' => 'QA', 'last_name' => 'Tech', 'position' => 'Support', 'is_active' => true]);
        $lead = ContactLead::create(['source' => 'test', 'message' => 'warranty case', 'status' => 'lost']);
        $panel = Livewire::test(AgentReviewPage::class)->set('role', 'support')
            ->set('lead', $lead->id)->set('member', $member->id)->set('kind', 'warranty');
        $panel->call('assign')->assertHasErrors(['lead']);
        $this->assertDatabaseCount('agent_followups', 0);

        $lead->update(['status' => 'new', 'message' => 'ordinary inquiry']);
        $panel->call('assign')->assertHasErrors(['lead']);
        $this->assertDatabaseCount('agent_followups', 0);

        $lead->update(['message' => 'warranty case']);
        $panel->call('assign')->assertHasNoErrors();
        $panel->set('role', 'crm')->set('lead', $lead->id)->set('kind', 'repair')
            ->call('assign')->assertHasErrors(['lead']);
        $this->assertDatabaseCount('agent_followups', 1);
        Http::assertNothingSent();
    }
}
