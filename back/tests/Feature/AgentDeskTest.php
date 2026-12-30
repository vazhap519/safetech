<?php

namespace Tests\Feature;

use App\Application\Ai\AgentFacts;
use App\Models\Service;
use App\Models\ServicePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_ten_scoped_fact_sets_exclude_raw_customer_and_supplier_fields(): void
    {
        $id = $this->package()->id;
        $fields = ['sales' => 'new_leads', 'technical' => 'storage_tb', 'quotation' => 'incomplete',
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
}
