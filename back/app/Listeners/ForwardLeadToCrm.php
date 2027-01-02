<?php

namespace App\Listeners;

use App\Events\LeadCreated;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class ForwardLeadToCrm implements ShouldQueue
{
    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 180];

    public function handle(LeadCreated $event): void
    {
        $url = config('leads.crm_webhook_url');

        if (! $url) {
            return;
        }

        $request = Http::acceptJson()
            ->withoutRedirecting()
            ->withHeaders(['Idempotency-Key' => 'safetech-lead-created-'.$event->lead->getKey()])
            ->connectTimeout((int) config('leads.crm_connect_timeout', 3))
            ->timeout((int) config('leads.crm_timeout', 10))
            ->retry(2, 250, throw: false);

        if ($token = config('leads.crm_webhook_token')) {
            $request = $request->withToken($token);
        }

        try {
            $response = $request->post($url, $event->lead->only([
                'id',
                'name',
                'first_name',
                'last_name',
                'company',
                'phone',
                'email',
                'service',
                'service_slug',
                'project_size',
                'property_type',
                'details',
                'message',
                'source',
                'created_at',
            ]));
        } catch (ConnectionException) {
            // Transport exceptions can contain the private webhook URL.
            throw new \RuntimeException('CRM connection failed');
        }

        if (! $response->successful()) {
            throw new \RuntimeException('CRM delivery failed (HTTP '.$response->status().')');
        }
    }
}
