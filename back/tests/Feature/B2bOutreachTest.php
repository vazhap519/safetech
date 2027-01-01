<?php

namespace Tests\Feature;

use App\Filament\Pages\B2bOutreachSettingsPage;
use App\Filament\Resources\B2bLeadResource;
use App\Filament\Resources\B2bLeadResource\Pages\ListB2bLeads;
use App\Mail\B2bOutreachMail;
use App\Models\B2bLead;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Outreach\B2bLeadCsvImporter;
use App\Support\Outreach\B2bOutreachDiagnostics;
use App\Support\Outreach\B2bOutreachTemplateStore;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class B2bOutreachTest extends TestCase
{
    use RefreshDatabase;

    public function test_outreach_rechecks_replies_between_batch_recipients(): void
    {
        Mail::fake();
        $first = B2bLead::create(['company_name' => 'First', 'email' => 'first@example.test', 'status' => B2bLead::STATUS_ACTIVE]);
        $next = B2bLead::create(['company_name' => 'Next', 'email' => 'next@example.test', 'status' => B2bLead::STATUS_ACTIVE]);
        B2bLead::updated(function (B2bLead $lead) use ($first, $next): void {
            if ($lead->is($first)) {
                $next->markReplied();
            }
        });

        $this->artisan('outreach:send', ['--no-sleep' => true])->assertSuccessful();
        Mail::assertSentCount(1);
        $this->assertSame(B2bLead::STATUS_REPLIED, $next->refresh()->status);
        $this->assertSame(0, $next->step);
    }

    public function test_outreach_skips_in_flight_recipient_and_retries_after_release(): void
    {
        Mail::fake();
        $lead = B2bLead::create(['company_name' => 'Busy', 'email' => 'busy@example.test', 'status' => B2bLead::STATUS_ACTIVE]);
        $lock = Cache::lock('outreach:lead:'.$lead->id, 300);
        $this->assertTrue($lock->get());
        $this->artisan('outreach:send', ['--no-sleep' => true])->assertSuccessful();
        Mail::assertNothingSent();
        $lock->release();
        $this->artisan('outreach:send', ['--no-sleep' => true])->assertSuccessful();
        Mail::assertSentCount(1);
    }

    public function test_reply_during_transport_failure_is_not_overwritten(): void
    {
        $lead = B2bLead::create(['company_name' => 'Reply', 'email' => 'reply@example.test', 'status' => B2bLead::STATUS_ACTIVE]);
        Mail::shouldReceive('to')->once()->andReturnUsing(function () use ($lead): void {
            $lead->markReplied();
            throw new RuntimeException('Synthetic failure');
        });
        $this->artisan('outreach:send', ['--no-sleep' => true])->assertSuccessful();
        $this->assertSame(B2bLead::STATUS_REPLIED, $lead->refresh()->status);
    }

    public function test_personalized_draft_only_sends_after_activation(): void
    {
        Mail::fake();
        $lead = B2bLead::query()->create([
            'company_name' => 'Review example',
            'email' => 'review@example.ge',
            'draft_subject' => 'Reviewed subject',
            'draft_body' => 'Reviewed message body.',
        ]);

        $this->assertSame(B2bLead::STATUS_DRAFT, $lead->status);
        $this->artisan('outreach:send', ['--no-sleep' => true])->assertSuccessful();
        Mail::assertNothingSent();

        $lead->update(['status' => B2bLead::STATUS_ACTIVE]);
        $this->artisan('outreach:send', ['--dry-run' => true])->assertSuccessful();
        Mail::assertNothingSent();
        $this->artisan('outreach:send', ['--no-sleep' => true])->assertSuccessful();
        Mail::assertSent(B2bOutreachMail::class, fn (B2bOutreachMail $mail): bool => $mail->envelope()->subject === 'Reviewed subject' && $mail->content()->text === 'emails.outreach.draft');
        $this->assertSame(B2bLead::STATUS_COMPLETED, $lead->refresh()->status);
    }

    public function test_outreach_send_follows_exact_step_intervals_and_completes_after_step_three(): void
    {
        Mail::fake();

        $start = Carbon::parse('2026-12-08 10:30:00', 'Asia/Tbilisi');
        Carbon::setTestNow($start);

        $lead = B2bLead::query()->create([
            'company_name' => 'შპს "ალფა ლოჯისტიკსი"',
            'email' => 'Sales@Alpha.ge',
            'category' => 'საწყობი',
            'status' => B2bLead::STATUS_ACTIVE,
        ]);

        // Step 0 -> 1 (initial email)
        $this->artisan('outreach:send', ['--limit' => 15, '--no-sleep' => true])
            ->assertExitCode(0);

        $lead->refresh();
        $this->assertSame('sales@alpha.ge', $lead->email);
        $this->assertSame(1, $lead->step);
        $this->assertSame(B2bLead::STATUS_ACTIVE, $lead->status);
        $this->assertNotNull($lead->last_sent_at);

        Mail::assertSent(B2bOutreachMail::class, function (B2bOutreachMail $mail) use ($lead): bool {
            return $mail->hasTo($lead->email) && $mail->step === 0;
        });

        // 1 day later: NOT due yet for Follow-up #1 (needs 2 days)
        Carbon::setTestNow($start->copy()->addDay());
        $this->artisan('outreach:send', ['--limit' => 15, '--no-sleep' => true])
            ->assertExitCode(0);
        $this->assertSame(1, $lead->refresh()->step);
        Mail::assertSentCount(1);

        // 2 days later: Follow-up #1 (step 1 -> 2)
        Carbon::setTestNow($start->copy()->addDays(2));
        $this->artisan('outreach:send', ['--limit' => 15, '--no-sleep' => true])
            ->assertExitCode(0);
        $this->assertSame(2, $lead->refresh()->step);
        Mail::assertSentCount(2);

        // 2 days after Follow-up #1: NOT due yet for Follow-up #2 (needs 3 days)
        Carbon::setTestNow($start->copy()->addDays(4));
        $this->artisan('outreach:send', ['--limit' => 15, '--no-sleep' => true])
            ->assertExitCode(0);
        $this->assertSame(2, $lead->refresh()->step);
        Mail::assertSentCount(2);

        // 3 days after Follow-up #1: Follow-up #2 (step 2 -> 3)
        Carbon::setTestNow($start->copy()->addDays(5));
        $this->artisan('outreach:send', ['--limit' => 15, '--no-sleep' => true])
            ->assertExitCode(0);
        $this->assertSame(3, $lead->refresh()->step);
        Mail::assertSentCount(3);

        // 3 days after Follow-up #2: NOT due yet for Follow-up #3 (needs 4 days)
        Carbon::setTestNow($start->copy()->addDays(8));
        $this->artisan('outreach:send', ['--limit' => 15, '--no-sleep' => true])
            ->assertExitCode(0);
        $this->assertSame(3, $lead->refresh()->step);
        Mail::assertSentCount(3);

        // 4 days after Follow-up #2: Follow-up #3 (step 3 -> 4, status -> completed)
        Carbon::setTestNow($start->copy()->addDays(9));
        $this->artisan('outreach:send', ['--limit' => 15, '--no-sleep' => true])
            ->assertExitCode(0);

        $lead->refresh();
        $this->assertSame(4, $lead->step);
        $this->assertSame(B2bLead::STATUS_COMPLETED, $lead->status);
        Mail::assertSentCount(4);

        // Further runs never email completed leads again
        Carbon::setTestNow($start->copy()->addDays(20));
        $this->artisan('outreach:send', ['--limit' => 15, '--no-sleep' => true])
            ->assertExitCode(0);
        Mail::assertSentCount(4);

        Carbon::setTestNow();
    }

    public function test_outreach_skips_replied_completed_and_bounced_leads_and_respects_limit_and_dry_run(): void
    {
        Mail::fake();

        B2bLead::query()->create(['company_name' => 'Active 1', 'email' => 'a1@example.ge', 'status' => B2bLead::STATUS_ACTIVE]);
        B2bLead::query()->create(['company_name' => 'Active 2', 'email' => 'a2@example.ge', 'status' => B2bLead::STATUS_ACTIVE]);
        B2bLead::query()->create(['company_name' => 'Active 3', 'email' => 'a3@example.ge', 'status' => B2bLead::STATUS_ACTIVE]);
        B2bLead::query()->create(['company_name' => 'Replied Co', 'email' => 'replied@example.ge', 'status' => B2bLead::STATUS_REPLIED]);
        B2bLead::query()->create(['company_name' => 'Bounced Co', 'email' => 'bounced@example.ge', 'status' => B2bLead::STATUS_BOUNCED]);
        B2bLead::query()->create(['company_name' => 'Completed Co', 'email' => 'done@example.ge', 'status' => B2bLead::STATUS_COMPLETED, 'step' => 4]);

        // Dry run sends nothing
        $this->artisan('outreach:send', ['--limit' => 2, '--dry-run' => true])
            ->assertExitCode(0);
        Mail::assertNothingSent();

        // Limit=2 sends only 2 active leads
        $this->artisan('outreach:send', ['--limit' => 2, '--no-sleep' => true])
            ->assertExitCode(0);

        Mail::assertSentCount(2);
        Mail::assertNotSent(B2bOutreachMail::class, fn (B2bOutreachMail $mail): bool => $mail->hasTo('replied@example.ge'));
        Mail::assertNotSent(B2bOutreachMail::class, fn (B2bOutreachMail $mail): bool => $mail->hasTo('bounced@example.ge'));
        Mail::assertNotSent(B2bOutreachMail::class, fn (B2bOutreachMail $mail): bool => $mail->hasTo('done@example.ge'));
    }

    public function test_b2b_outreach_mail_is_pure_plain_text_from_info_safetech_with_distinct_step_copy(): void
    {
        $lead = B2bLead::query()->create([
            'company_name' => 'შპს "ბეტა სერვისი"',
            'email' => 'beta@example.ge',
            'category' => 'ავტოსერვისი',
        ]);

        $subjects = [];
        $bodies = [];

        foreach ([0, 1, 2, 3] as $step) {
            $mail = new B2bOutreachMail($lead, $step);
            $envelope = $mail->envelope();
            $content = $mail->content();

            $this->assertSame('info@safetech.ge', $envelope->from?->address);
            $this->assertNull($content->view);
            $this->assertNull($content->html);
            $this->assertSame("emails.outreach.step-{$step}", $content->text);

            $rendered = trim($mail->render());
            $this->assertStringContainsString('შპს "ბეტა სერვისი"', $rendered);
            $this->assertStringNotContainsString('&quot;', $rendered);
            $this->assertStringNotContainsString('<html', strtolower($rendered));

            $subjects[] = $envelope->subject;
            $bodies[] = $rendered;
        }

        $this->assertCount(4, array_unique($subjects));
        $this->assertCount(4, array_unique($bodies));
    }

    public function test_transport_failure_marks_lead_as_bounced_and_records_error(): void
    {
        $lead = B2bLead::query()->create([
            'company_name' => 'Bad Mailbox LLC',
            'email' => 'missing@invalid-domain.ge',
            'step' => 0,
            'status' => B2bLead::STATUS_ACTIVE,
        ]);

        Mail::shouldReceive('to')
            ->once()
            ->with('missing@invalid-domain.ge')
            ->andThrow(new RuntimeException('550 5.1.1 User unknown'));

        $this->artisan('outreach:send', ['--limit' => 5, '--no-sleep' => true])
            ->assertExitCode(0);

        $lead->refresh();
        $this->assertSame(B2bLead::STATUS_BOUNCED, $lead->status);
        $this->assertSame(0, $lead->step);
        $this->assertStringContainsString('550 5.1.1 User unknown', (string) $lead->last_error);
    }

    public function test_csv_importer_imports_valid_rows_and_skips_duplicates_and_invalid_emails(): void
    {
        B2bLead::query()->create([
            'company_name' => 'Existing Co',
            'email' => 'existing@example.ge',
            'category' => 'ოფისი',
        ]);

        $csv = "\xEF\xBB\xBFcompany_name;email;category\n"
            ."შპს საწყობი 1;warehouse@example.ge;საწყობი\n"
            ."Existing Duplicate;EXISTING@example.ge;ოფისი\n"
            ."Intra-File Dup;warehouse@example.ge;საწყობი\n"
            ."Invalid Email Co;not-an-email;მაღაზია\n"
            ."კაფე გალერი;cafe@example.ge;კაფე\n";

        $tmpFile = tempnam(sys_get_temp_dir(), 'b2b_csv_');
        $this->assertNotFalse($tmpFile);
        file_put_contents($tmpFile, $csv);

        try {
            $result = app(B2bLeadCsvImporter::class)->importFromPath($tmpFile);
        } finally {
            @unlink($tmpFile);
        }

        $this->assertSame([
            'imported' => 2,
            'skipped_duplicates' => 2,
            'invalid' => 1,
        ], $result);

        $this->assertDatabaseHas('b2b_leads', [
            'company_name' => 'შპს საწყობი 1',
            'email' => 'warehouse@example.ge',
            'category' => 'საწყობი',
            'step' => 0,
            'status' => B2bLead::STATUS_DRAFT,
        ]);
        $this->assertDatabaseHas('b2b_leads', [
            'company_name' => 'კაფე გალერი',
            'email' => 'cafe@example.ge',
            'category' => 'კაფე',
        ]);
    }

    public function test_filament_b2b_lead_resource_renders_and_one_click_mark_replied_works(): void
    {
        $admin = User::factory()->create([
            'is_admin' => true,
            'email' => 'b2b-admin@safetech.ge',
        ]);
        config()->set('cms.admin.email', $admin->email);

        $lead = B2bLead::query()->create([
            'company_name' => 'შპს გამა',
            'email' => 'gamma@example.ge',
            'category' => 'მაღაზია',
            'step' => 1,
            'status' => B2bLead::STATUS_ACTIVE,
            'last_sent_at' => now()->subDays(3),
        ]);

        $this->actingAs($admin)
            ->get(B2bLeadResource::getUrl('index'))
            ->assertOk()
            ->assertSee('შპს გამა');

        $this->actingAs($admin);

        Livewire::test(ListB2bLeads::class)
            ->callTableAction('markReplied', $lead);

        $this->assertSame(B2bLead::STATUS_REPLIED, $lead->refresh()->status);
    }

    public function test_outreach_command_is_scheduled_tue_wed_thu_at_10_30_tbilisi(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'outreach:send'));

        $this->assertCount(1, $events);
        $event = $events->first();

        $this->assertSame('30 10 * * 2,3,4', $event->expression);
        $this->assertSame('Asia/Tbilisi', $event->timezone);
    }

    public function test_b2b_outreach_template_store_keeps_settings_private_and_excluded_from_public_api(): void
    {
        SiteSetting::query()->create([
            'key' => B2bOutreachTemplateStore::SETTING_KEY,
            'value' => [
                'steps' => [
                    'step_0' => [
                        'subject' => 'საიდუმლო შეთავაზება — {{company_name}}',
                        'body' => 'კონფიდენციალური B2B წერილი {{company_name}} ({{category}})',
                    ],
                ],
            ],
            'is_public' => true,
        ]);

        $setting = SiteSetting::query()->where('key', B2bOutreachTemplateStore::SETTING_KEY)->firstOrFail();
        $this->assertFalse($setting->is_public);

        $contentResponse = $this->getJson('/api/content');
        $contentResponse->assertOk();
        $this->assertArrayNotHasKey(B2bOutreachTemplateStore::SETTING_KEY, (array) $contentResponse->json('settings'));
        $this->assertStringNotContainsString('კონფიდენციალური B2B წერილი', $contentResponse->getContent());

        $settingsResponse = $this->getJson('/api/settings');
        $settingsResponse->assertOk();
        $this->assertStringNotContainsString('კონფიდენციალური B2B წერილი', $settingsResponse->getContent());
    }

    public function test_b2b_outreach_mail_uses_custom_template_with_interpolation_reset_and_per_lead_draft_precedence(): void
    {
        $store = app(B2bOutreachTemplateStore::class);
        $defaults = B2bOutreachTemplateStore::defaults();

        $defaults[0] = [
            'subject' => 'შეთავაზება & "ტესტი" — {{company_name}}',
            'body' => "გამარჯობა {{company_name}},\nსფერო: {{category}}\nტექსტი 'ბრჭყალებით' & სიმბოლოებით.",
        ];
        $store->saveAll($defaults);

        $lead = B2bLead::query()->create([
            'company_name' => 'შპს ალფა',
            'email' => 'alpha@example.ge',
            'category' => 'ლოგისტიკა',
            'step' => 0,
            'status' => B2bLead::STATUS_ACTIVE,
        ]);

        $customMail = new B2bOutreachMail($lead, 0);
        $this->assertSame('შეთავაზება & "ტესტი" — შპს ალფა', $customMail->envelope()->subject);
        $this->assertSame('emails.outreach.custom', $customMail->content()->text);
        $renderedCustom = $customMail->render();
        $this->assertStringContainsString('გამარჯობა შპს ალფა,', $renderedCustom);
        $this->assertStringContainsString('სფერო: ლოგისტიკა', $renderedCustom);
        $this->assertStringContainsString("ტექსტი 'ბრჭყალებით' & სიმბოლოებით.", $renderedCustom);

        $stepOneMail = new B2bOutreachMail($lead, 1);
        $this->assertSame('emails.outreach.step-1', $stepOneMail->content()->text);

        $lead->forceFill([
            'draft_subject' => 'ინდივიდუალური Draft სათაური',
            'draft_body' => 'ინდივიდუალური Draft ტექსტი უფრო პრიორიტეტულია.',
        ])->save();

        $draftMail = new B2bOutreachMail($lead->refresh(), 0);
        $this->assertSame('ინდივიდუალური Draft სათაური', $draftMail->envelope()->subject);
        $this->assertSame('emails.outreach.draft', $draftMail->content()->text);

        $store->resetAll();
        $this->assertNull($store->customForStep(0));

        $lead->forceFill(['draft_subject' => null, 'draft_body' => null])->save();
        $restoredMail = new B2bOutreachMail($lead->refresh(), 0);
        $this->assertSame('emails.outreach.step-0', $restoredMail->content()->text);
    }

    public function test_b2b_outreach_diagnostics_inspects_smtp_and_dns_records_safely(): void
    {
        $skippedReport = app(B2bOutreachDiagnostics::class)->inspect();
        $this->assertTrue($skippedReport['dns']['skipped']);

        $cloudflareOnly = new B2bOutreachDiagnostics(function (string $host, int $type): array {
            if ($type === DNS_MX) {
                return [
                    ['pri' => 32, 'target' => 'route1.mx.cloudflare.net.'],
                    ['pri' => 18, 'target' => 'route3.mx.cloudflare.net.'],
                ];
            }

            if ($host === 'safetech.ge' && $type === DNS_TXT) {
                return [
                    ['txt' => 'v=spf1 include:_spf.mx.cloudflare.net ~all'],
                ];
            }

            return [];
        });

        config([
            'outreach.enabled' => true,
            'outreach.mailer' => null,
            'mail.default' => 'failover',
            'mail.mailers.smtp.host' => 'smtp.zoho.com',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'info@safetech.ge',
            'mail.mailers.smtp.password' => 'secret-pass',
        ]);

        $cfReport = $cloudflareOnly->inspect();
        $this->assertFalse($cfReport['dns']['skipped']);
        $this->assertTrue($cfReport['dns']['cloudflare_receive_only_mx']);
        $this->assertTrue($cfReport['dns']['spf_present']);
        $this->assertFalse($cfReport['dns']['spf_has_sender']);
        $this->assertFalse($cfReport['dns']['dmarc_ok']);
        $this->assertSame('warning', $cfReport['smtp']['status']);
        $this->assertTrue($cfReport['smtp']['is_failover']);

        $healthyDiagnostics = new B2bOutreachDiagnostics(function (string $host, int $type): array {
            if ($type === DNS_MX) {
                return [['pri' => 10, 'target' => 'mx.zoho.com.']];
            }
            if ($host === 'safetech.ge' && $type === DNS_TXT) {
                return [['txt' => 'v=spf1 include:_spf.mx.cloudflare.net include:zoho.com ~all']];
            }
            if ($host === '_dmarc.safetech.ge' && $type === DNS_TXT) {
                return [['txt' => 'v=DMARC1; p=quarantine; rua=mailto:info@safetech.ge']];
            }

            return [];
        });

        config([
            'outreach.mailer' => 'smtp',
        ]);

        $healthyReport = $healthyDiagnostics->inspect();
        $this->assertSame('ok', $healthyReport['smtp']['status']);
        $this->assertFalse($healthyReport['dns']['cloudflare_receive_only_mx']);
        $this->assertTrue($healthyReport['dns']['spf_has_sender']);
        $this->assertTrue($healthyReport['dns']['dmarc_ok']);
    }

    public function test_b2b_outreach_settings_page_auth_save_reset_preview_and_send_test_email(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'email' => 'admin@safetech.ge']);
        config()->set('cms.admin.email', $admin->email);

        $nonAdmin = User::factory()->create(['is_admin' => false, 'email' => 'viewer@safetech.ge']);
        $this->actingAs($nonAdmin)
            ->get(B2bOutreachSettingsPage::getUrl())
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(B2bOutreachSettingsPage::getUrl())
            ->assertOk();

        Mail::fake();
        config(['outreach.mailer' => 'array']);

        Livewire::test(B2bOutreachSettingsPage::class)
            ->assertSee('უსაფრთხოების და IT ინფრასტრუქტურა')
            ->assertSee('DMARC')
            ->set('templates.0.subject', 'მორგებული სათაური — {{company_name}}')
            ->set('templates.0.body', "გამარჯობა {{company_name}},\nსფერო: {{category}}")
            ->set('previewCompany', 'შპს ბეტა')
            ->set('previewCategory', 'მაღაზია')
            ->assertSee('მორგებული სათაური — შპს ბეტა')
            ->assertSee('სფერო: მაღაზია')
            ->call('saveTemplates')
            ->assertHasNoErrors()
            ->set('testRecipient', 'qa-test@safetech.ge')
            ->call('sendTestEmail')
            ->assertHasNoErrors();

        $this->assertNotNull(app(B2bOutreachTemplateStore::class)->customForStep(0));

        Mail::assertSent(B2bOutreachMail::class, function (B2bOutreachMail $mail): bool {
            return $mail->hasTo('qa-test@safetech.ge')
                && $mail->envelope()->subject === 'მორგებული სათაური — შპს ბეტა';
        });

        Livewire::test(B2bOutreachSettingsPage::class)
            ->call('resetTemplates');

        $this->assertNull(app(B2bOutreachTemplateStore::class)->customForStep(0));
    }

    public function test_b2b_lead_resource_one_click_activate_and_bulk_activate_draft_leads(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'email' => 'admin@safetech.ge']);
        config()->set('cms.admin.email', $admin->email);
        $this->actingAs($admin);

        $draftOne = B2bLead::query()->create([
            'company_name' => 'მონახაზი 1',
            'email' => 'draft1@example.ge',
            'step' => 0,
            'status' => B2bLead::STATUS_DRAFT,
        ]);

        $draftTwo = B2bLead::query()->create([
            'company_name' => 'მონახაზი 2',
            'email' => 'draft2@example.ge',
            'step' => 0,
            'status' => B2bLead::STATUS_DRAFT,
        ]);

        $replied = B2bLead::query()->create([
            'company_name' => 'უკვე უპასუხა',
            'email' => 'replied@example.ge',
            'step' => 1,
            'status' => B2bLead::STATUS_REPLIED,
        ]);

        Livewire::test(ListB2bLeads::class)
            ->assertSee(B2bOutreachSettingsPage::getUrl())
            ->callTableAction('activate', $draftOne)
            ->callTableBulkAction('activateSelected', [$draftTwo, $replied]);

        $this->assertSame(B2bLead::STATUS_ACTIVE, $draftOne->refresh()->status);
        $this->assertSame(B2bLead::STATUS_ACTIVE, $draftTwo->refresh()->status);
        $this->assertSame(B2bLead::STATUS_REPLIED, $replied->refresh()->status);
    }

    public function test_b2b_outreach_diagnostics_detects_dkim_and_provider_cloudflare_records(): void
    {
        config([
            'outreach.enabled' => true,
            'outreach.mailer' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.zoho.com',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'info@safetech.ge',
            'mail.mailers.smtp.password' => 'secret-pass',
        ]);

        $zohoReady = new B2bOutreachDiagnostics(function (string $host, int $type): array {
            if ($host === 'safetech.ge' && $type === DNS_MX) {
                return [['pri' => 10, 'target' => 'mx.zoho.com.']];
            }
            if ($host === 'safetech.ge' && $type === DNS_TXT) {
                return [['txt' => 'v=spf1 include:_spf.mx.cloudflare.net include:zoho.com ~all']];
            }
            if ($host === '_dmarc.safetech.ge' && $type === DNS_TXT) {
                return [['txt' => 'v=DMARC1; p=quarantine; rua=mailto:info@safetech.ge']];
            }
            if ($host === 'zmail._domainkey.safetech.ge' && $type === DNS_TXT) {
                return [['txt' => 'v=DKIM1; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8A']];
            }

            return [];
        });

        $report = $zohoReady->inspect(false, 'zoho');
        $this->assertTrue($report['dns']['dkim_ok']);
        $this->assertSame('zmail', $report['dns']['dkim_selector']);
        $this->assertSame(5, $report['readiness_score']);
        $this->assertSame(5, $report['readiness_total']);
        $this->assertSame('zoho', $report['selected_provider']);
        $this->assertStringContainsString('include:zoho.com', $report['cloudflare_bind_zone']);

        $brevoCname = new B2bOutreachDiagnostics(function (string $host, int $type): array {
            if ($host === 'custom1._domainkey.safetech.ge' && $type === DNS_CNAME) {
                return [['target' => 'custom1.brevo.example.']];
            }
            if ($host === 'mail._domainkey.safetech.ge' && $type === DNS_CNAME) {
                return [['target' => 'mail.brevo.com.']];
            }

            return [];
        });

        $brevoDefault = $brevoCname->inspect(false, 'brevo');
        $this->assertTrue($brevoDefault['dns']['dkim_ok']);
        $this->assertSame('mail', $brevoDefault['dns']['dkim_selector']);
        $this->assertSame('CNAME -> mail.brevo.com', $brevoDefault['dns']['dkim_record']);

        $sanitizedCustom = $brevoCname->inspect(false, 'brevo', 'custom1._domainkey.safetech.ge');
        $this->assertTrue($sanitizedCustom['dns']['dkim_ok']);
        $this->assertSame('custom1', $sanitizedCustom['dns']['dkim_selector']);

        $admin = User::factory()->create(['is_admin' => true, 'email' => 'admin@safetech.ge']);
        config()->set('cms.admin.email', $admin->email);
        $this->actingAs($admin);

        Livewire::test(B2bOutreachSettingsPage::class)
            ->set('selectedProvider', 'google')
            ->set('dkimSelector', 'google')
            ->assertSee('smtp.gmail.com')
            ->assertSee('include:_spf.google.com')
            ->assertSee('google._domainkey');
    }

    public function test_b2b_outreach_diagnostics_uses_corporate_domain_when_sender_is_freemail(): void
    {
        config([
            'app.url' => 'https://api.safetech.ge',
            'outreach.enabled' => true,
            'outreach.mailer' => 'smtp',
            'outreach.from_address' => 'safetechgeorgia@gmail.com',
            'mail.mailers.smtp.host' => 'smtp.gmail.com',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'safetechgeorgia@gmail.com',
            'mail.mailers.smtp.password' => 'secret-pass',
        ]);

        $queriedHosts = [];
        $diagnostics = new B2bOutreachDiagnostics(function (string $host, int $type) use (&$queriedHosts): array {
            $queriedHosts[] = $host;

            if ($host === 'safetech.ge' && $type === DNS_MX) {
                return [['pri' => 10, 'target' => 'route1.mx.cloudflare.net.']];
            }
            if ($host === 'safetech.ge' && $type === DNS_TXT) {
                return [['txt' => 'v=spf1 include:_spf.mx.cloudflare.net ~all']];
            }

            return [];
        });

        $report = $diagnostics->inspect(false, 'zoho');

        $this->assertTrue($report['smtp']['is_freemail_sender']);
        $this->assertSame('gmail.com', $report['smtp']['sender_domain']);
        $this->assertSame('safetech.ge', $report['smtp']['corporate_domain']);
        $this->assertSame('warning', $report['smtp']['status']);
        $this->assertSame('safetech.ge', $report['dns']['domain']);
        $this->assertContains('safetech.ge', $queriedHosts);
        $this->assertNotContains('gmail.com', $queriedHosts);
        $this->assertStringContainsString('OUTREACH_FROM_ADDRESS=info@safetech.ge', $report['selected_provider_guide']['env']);
        $this->assertStringNotContainsString('info@gmail.com', $report['selected_provider_guide']['env']);
        $this->assertStringNotContainsString('gmail.com', $report['cloudflare_bind_zone']);

        $admin = User::factory()->create(['is_admin' => true, 'email' => 'admin@safetech.ge']);
        config()->set('cms.admin.email', $admin->email);
        $this->actingAs($admin);

        Livewire::test(B2bOutreachSettingsPage::class)
            ->assertSee('safetechgeorgia@gmail.com')
            ->assertSee('OUTREACH_FROM_ADDRESS=info@safetech.ge')
            ->assertDontSee('info@gmail.com');
    }
}
