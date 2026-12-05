<?php

namespace Tests\Feature;

use App\Filament\Resources\B2bLeadResource;
use App\Filament\Resources\B2bLeadResource\Pages\ListB2bLeads;
use App\Mail\B2bOutreachMail;
use App\Models\B2bLead;
use App\Models\User;
use App\Support\Outreach\B2bLeadCsvImporter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class B2bOutreachTest extends TestCase
{
    use RefreshDatabase;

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
        Mail::assertSent(B2bOutreachMail::class, fn (B2bOutreachMail $mail): bool =>
            $mail->envelope()->subject === 'Reviewed subject' && $mail->content()->text === 'emails.outreach.draft');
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
}
