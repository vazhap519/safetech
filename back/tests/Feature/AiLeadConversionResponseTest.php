<?php

namespace Tests\Feature;

use App\Models\ContactLead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AiLeadConversionResponseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openai.enabled' => true,
            'services.openai.api_key' => 'test-key',
            'services.openai.model' => 'gpt-5.6',
        ]);
    }

    public function test_chat_lead_crosses_database_queue_and_reaches_mock_crm_once(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.queue' => 'agent-test',
            'leads.notification_email' => 'qa@example.org',
            'leads.telegram.bot_token' => '',
            'leads.crm_webhook_url' => 'https://crm.example.test/leads',
            'leads.crm_webhook_token' => 'test-token',
        ]);
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake([
            'api.openai.com/*' => Http::sequence()
                ->push($this->toolCallResponse('create_lead', ['phone' => '+995555123456', 'message' => 'Warranty']))
                ->push($this->textResponse('Received')),
            'crm.example.test/*' => Http::response([], 201),
        ]);
        $this->postJson('/api/ai/chat', [
            'message' => 'Call +995 555 12 34 56 for warranty service.',
            'privacy' => true, 'locale' => 'en',
        ])->assertOk()->assertJsonPath('data.lead_created', true);
        $lead = ContactLead::sole();
        $this->assertSame('ai-assistant', $lead->source);
        $this->assertDatabaseHas('jobs', ['queue' => 'agent-test']);
        Http::assertSentCount(2);

        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => 'agent-test', '--stop-when-empty' => true,
            // This in-process worker shares the PHPUnit suite's allocated memory.
            '--memory' => 512, '--sleep' => 0, '--max-jobs' => 10, '--tries' => 1,
        ])->assertSuccessful();
        $this->assertDatabaseMissing('jobs', ['queue' => 'agent-test']);
        $this->assertDatabaseCount('failed_jobs', 0);
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => $request->url() === 'https://crm.example.test/leads'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['id'] === $lead->id && $request['phone'] === $lead->phone
            && ! isset($request['ip_hash']) && ! isset($request['user_agent']));
    }

    public function test_lead_created_is_true_only_on_the_turn_that_creates_the_lead(): void
    {
        Http::fakeSequence()
            ->push($this->toolCallResponse('create_lead', [
                'name' => 'ვაჟა',
                'phone' => '+995555123456',
                'service_slug' => null,
                'city' => 'თბილისი',
                'message' => 'მინდა კონსულტაცია.',
            ]))
            ->push($this->textResponse('მოთხოვნა მიღებულია.'))
            ->push($this->textResponse('გმადლობთ. კიდევ რამით დაგეხმაროთ?'));

        $first = $this->postJson('/api/ai/chat', [
            'message' => 'დამიკავშირდით +995 555 12 34 56 ნომერზე.',
            'locale' => 'ka',
            'privacy' => true,
        ])->assertOk()
            ->assertJsonPath('data.lead_created', true)
            ->assertJsonPath('data.lead_exists', true);

        $this->postJson('/api/ai/chat', [
            'conversation_id' => $first->json('data.conversation_id'),
            'message' => 'მადლობა.',
            'locale' => 'ka',
            'privacy' => true,
        ])->assertOk()
            ->assertJsonPath('data.lead_created', false)
            ->assertJsonPath('data.lead_exists', true);
    }

    /** @return array<string, mixed> */
    private function textResponse(string $text): array
    {
        return [
            'id' => 'resp_text',
            'model' => 'gpt-5.6',
            'output' => [[
                'id' => 'msg_text',
                'type' => 'message',
                'role' => 'assistant',
                'content' => [[
                    'type' => 'output_text',
                    'text' => $text,
                    'annotations' => [],
                ]],
            ]],
            'usage' => [
                'input_tokens' => 20,
                'output_tokens' => 10,
                'total_tokens' => 30,
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function toolCallResponse(string $name, array $arguments): array
    {
        return [
            'id' => 'resp_tool',
            'model' => 'gpt-5.6',
            'output' => [[
                'id' => 'fc_test',
                'type' => 'function_call',
                'call_id' => 'call_test',
                'name' => $name,
                'arguments' => json_encode($arguments, JSON_UNESCAPED_UNICODE),
                'status' => 'completed',
            ]],
            'usage' => [
                'input_tokens' => 20,
                'output_tokens' => 5,
                'total_tokens' => 25,
            ],
        ];
    }
}
