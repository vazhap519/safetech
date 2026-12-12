<?php

namespace App\Support\Outreach;

use App\Models\B2bLead;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class B2bOutreachDiagnostics
{
    public function __construct(private readonly ?Closure $dnsResolver = null) {}

    /**
     * @return array{
     *     smtp: array<string, mixed>,
     *     dns: array<string, mixed>,
     *     providers: array<int, array<string, mixed>>,
     *     dmarc_recommended: string,
     *     stats: array<string, int>
     * }
     */
    public function inspect(bool $forceRefresh = false): array
    {
        $smtp = $this->inspectSmtp();
        $domain = $this->extractDomain((string) $smtp['from_address']);

        if ($this->dnsResolver === null && app()->runningUnitTests()) {
            $dns = $this->emptyDnsPayload($domain, true);
        } elseif ($this->dnsResolver !== null) {
            $dns = $this->resolveDns($domain);
        } else {
            $cacheKey = "b2b_outreach_dns:{$domain}";
            if ($forceRefresh) {
                Cache::forget($cacheKey);
            }

            $dns = Cache::remember($cacheKey, 60, fn (): array => $this->resolveDns($domain));
        }

        return [
            'smtp' => $smtp,
            'dns' => $dns,
            'providers' => $this->providerGuides($domain),
            'dmarc_recommended' => "v=DMARC1; p=quarantine; rua=mailto:info@{$domain}; adkim=r; aspf=r; pct=100",
            'stats' => $this->leadStats(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function inspectSmtp(): array
    {
        $enabled = (bool) config('outreach.enabled', true);
        $configuredOutreachMailer = config('outreach.mailer');
        $outreachMailer = is_string($configuredOutreachMailer) && trim($configuredOutreachMailer) !== ''
            ? trim($configuredOutreachMailer)
            : null;
        $defaultMailer = (string) config('mail.default', 'failover');
        $effectiveMailer = $outreachMailer ?? $defaultMailer;

        $fromAddress = trim((string) config('outreach.from_address', 'info@safetech.ge'));
        $fromName = trim((string) config('outreach.from_name', 'SafeTech Georgia'));
        $replyTo = trim((string) config('outreach.reply_to', $fromAddress));

        $host = trim((string) config('mail.mailers.smtp.host', ''));
        $port = config('mail.mailers.smtp.port');
        $scheme = config('mail.mailers.smtp.scheme');
        $hasCredentials = filled(config('mail.mailers.smtp.username')) && filled(config('mail.mailers.smtp.password'));
        $isLocalHost = in_array(strtolower($host), ['', '127.0.0.1', 'localhost', 'mailpit', 'mailhog'], true);
        $isFailover = $effectiveMailer === 'failover';
        $isLogOrArray = in_array($effectiveMailer, ['log', 'array'], true);

        if (! $enabled) {
            $status = 'warning';
            $summary = 'Outreach დაგზავნა დროებით გამორთულია (OUTREACH_ENABLED=false).';
            $ready = false;
        } elseif ($isLogOrArray) {
            $status = 'error';
            $summary = "აქტიური Mailer არის '{$effectiveMailer}' — რეალური წერილები კლიენტებთან არ იგზავნება.";
            $ready = false;
        } elseif (in_array($effectiveMailer, ['smtp', 'failover'], true) && ($isLocalHost || ! $hasCredentials)) {
            $status = 'error';
            $summary = 'SMTP ჰოსტი ან ავტორიზაცია (.env: MAIL_HOST, MAIL_USERNAME, MAIL_PASSWORD) არასრულია.';
            $ready = false;
        } elseif ($isFailover) {
            $status = 'warning';
            $summary = 'SMTP მონაცემები შევსებულია, მაგრამ გამოიყენება failover — შეცდომაზე Bounce-ის ნაცვლად log-ში ჩაიწერება. ჩაწერეთ OUTREACH_MAILER=smtp.';
            $ready = true;
        } else {
            $status = 'ok';
            $summary = "გამავალი მეილერი მზადაა ({$effectiveMailer}: {$host}:{$port}).";
            $ready = true;
        }

        return [
            'enabled' => $enabled,
            'outreach_mailer' => $outreachMailer,
            'default_mailer' => $defaultMailer,
            'effective_mailer' => $effectiveMailer,
            'from_address' => $fromAddress,
            'from_name' => $fromName,
            'reply_to' => $replyTo,
            'host' => $host,
            'port' => $port,
            'scheme' => $scheme,
            'has_credentials' => $hasCredentials,
            'is_local_host' => $isLocalHost,
            'is_failover' => $isFailover,
            'ready' => $ready,
            'status' => $status,
            'summary' => $summary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveDns(string $domain): array
    {
        try {
            $mxRecords = $this->queryDns($domain, DNS_MX);
            usort(
                $mxRecords,
                fn (array $a, array $b): int => ((int) ($a['pri'] ?? 0)) <=> ((int) ($b['pri'] ?? 0)),
            );

            $mxHosts = [];
            $mxLabels = [];
            foreach ($mxRecords as $record) {
                $target = rtrim(trim((string) ($record['target'] ?? '')), '.');
                if ($target === '') {
                    continue;
                }
                $mxHosts[] = $target;
                $pri = isset($record['pri']) ? (string) $record['pri'].' ' : '';
                $mxLabels[] = $pri.$target;
            }

            $cloudflareOnlyMx = $mxHosts !== []
                && collect($mxHosts)->every(
                    fn (string $host): bool => str_ends_with(strtolower($host), '.mx.cloudflare.net'),
                );

            $txtRecords = $this->queryDns($domain, DNS_TXT);
            $spf = $this->findFirstTxt($txtRecords, 'v=spf1');
            $spfIncludes = [];
            if ($spf !== null && preg_match_all('/include:([^\s]+)/i', $spf, $matches)) {
                $spfIncludes = array_values(array_unique($matches[1]));
            }

            $hasNonCloudflareSender = false;
            if ($spf !== null) {
                $nonCloudflareInclude = collect($spfIncludes)->contains(
                    fn (string $inc): bool => strtolower($inc) !== '_spf.mx.cloudflare.net',
                );
                $hasExplicitMechanism = (bool) preg_match('/(?:^|\s)[+\-~?]?(?:ip4:|ip6:|a(?::|\s|$)|mx(?::|\s|$))/i', $spf);
                $hasNonCloudflareSender = $nonCloudflareInclude || $hasExplicitMechanism;
            }

            $dmarcRecords = $this->queryDns("_dmarc.{$domain}", DNS_TXT);
            $dmarc = $this->findFirstTxt($dmarcRecords, 'v=DMARC1');

            return [
                'skipped' => false,
                'domain' => $domain,
                'mx' => $mxLabels,
                'mx_hosts' => $mxHosts,
                'cloudflare_receive_only_mx' => $cloudflareOnlyMx,
                'spf' => $spf,
                'spf_includes' => $spfIncludes,
                'spf_present' => $spf !== null,
                'spf_has_sender' => $hasNonCloudflareSender,
                'dmarc' => $dmarc,
                'dmarc_ok' => $dmarc !== null,
                'error' => null,
            ];
        } catch (Throwable $exception) {
            return array_merge(
                $this->emptyDnsPayload($domain, false),
                ['error' => $exception->getMessage()],
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function queryDns(string $hostname, int $type): array
    {
        if ($this->dnsResolver !== null) {
            $result = ($this->dnsResolver)($hostname, $type);

            return is_array($result) ? $result : [];
        }

        $result = @dns_get_record($hostname, $type);

        return is_array($result) ? $result : [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     */
    private function findFirstTxt(array $records, string $needle): ?string
    {
        foreach ($records as $record) {
            $txt = trim((string) ($record['txt'] ?? implode('', (array) ($record['entries'] ?? []))));
            if ($txt !== '' && stripos($txt, $needle) !== false) {
                return $txt;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyDnsPayload(string $domain, bool $skipped): array
    {
        return [
            'skipped' => $skipped,
            'domain' => $domain,
            'mx' => [],
            'mx_hosts' => [],
            'cloudflare_receive_only_mx' => false,
            'spf' => null,
            'spf_includes' => [],
            'spf_present' => false,
            'spf_has_sender' => false,
            'dmarc' => null,
            'dmarc_ok' => false,
            'error' => null,
        ];
    }

    private function extractDomain(string $email): string
    {
        if (str_contains($email, '@')) {
            $domain = trim(Str::after($email, '@'));
            if ($domain !== '') {
                return strtolower($domain);
            }
        }

        return 'safetech.ge';
    }

    /**
     * @return array<string, int>
     */
    private function leadStats(): array
    {
        try {
            if (! Schema::hasTable('b2b_leads')) {
                return [
                    'total' => 0,
                    'draft' => 0,
                    'active' => 0,
                    'due_now' => 0,
                    'replied' => 0,
                    'completed' => 0,
                    'bounced' => 0,
                ];
            }

            return [
                'total' => B2bLead::query()->count(),
                'draft' => B2bLead::query()->where('status', B2bLead::STATUS_DRAFT)->count(),
                'active' => B2bLead::query()->where('status', B2bLead::STATUS_ACTIVE)->count(),
                'due_now' => B2bLead::query()->dueForOutreach()->count(),
                'replied' => B2bLead::query()->where('status', B2bLead::STATUS_REPLIED)->count(),
                'completed' => B2bLead::query()->where('status', B2bLead::STATUS_COMPLETED)->count(),
                'bounced' => B2bLead::query()->where('status', B2bLead::STATUS_BOUNCED)->count(),
            ];
        } catch (Throwable) {
            return [
                'total' => 0,
                'draft' => 0,
                'active' => 0,
                'due_now' => 0,
                'replied' => 0,
                'completed' => 0,
                'bounced' => 0,
            ];
        }
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function providerGuides(string $domain): array
    {
        return [
            [
                'name' => 'Zoho Mail',
                'note' => 'უფასო / ბიზნეს საფოსტო ყუთი + გამავალი SMTP.',
                'env' => "OUTREACH_MAILER=smtp\nMAIL_HOST=smtp.zoho.com\nMAIL_PORT=587\nMAIL_SCHEME=tls\nMAIL_USERNAME=info@{$domain}\nMAIL_PASSWORD=APP_PASSWORD\nOUTREACH_FROM_ADDRESS=info@{$domain}",
                'spf' => 'v=spf1 include:_spf.mx.cloudflare.net include:zoho.com ~all',
                'dkim' => "Zoho Admin Panel → Email Configuration → DKIM-ში შექმნილი სელექტორი (მაგ. zmail._domainkey.{$domain} TXT)",
            ],
            [
                'name' => 'Google Workspace',
                'note' => 'მაღალი Deliverability; საჭიროებს App Password-ს ან SMTP Relay-ს.',
                'env' => "OUTREACH_MAILER=smtp\nMAIL_HOST=smtp.gmail.com\nMAIL_PORT=587\nMAIL_SCHEME=tls\nMAIL_USERNAME=info@{$domain}\nMAIL_PASSWORD=GOOGLE_APP_PASSWORD\nOUTREACH_FROM_ADDRESS=info@{$domain}",
                'spf' => 'v=spf1 include:_spf.mx.cloudflare.net include:_spf.google.com ~all',
                'dkim' => "Google Admin → Apps → Google Workspace → Gmail → Authenticate email (google._domainkey.{$domain} TXT)",
            ],
            [
                'name' => 'Brevo (SMTP Relay)',
                'note' => 'სტაბილური API/SMTP გაგზავნა დომენის ვერიფიკაციით (უფასო 300/დღეში).',
                'env' => "OUTREACH_MAILER=smtp\nMAIL_HOST=smtp-relay.brevo.com\nMAIL_PORT=587\nMAIL_SCHEME=tls\nMAIL_USERNAME=BREVO_SMTP_LOGIN\nMAIL_PASSWORD=BREVO_SMTP_KEY\nOUTREACH_FROM_ADDRESS=info@{$domain}",
                'spf' => 'v=spf1 include:_spf.mx.cloudflare.net include:spf.brevo.com ~all',
                'dkim' => "Brevo → Senders & Domains-ის მიერ გაცემული mail._domainkey.{$domain} CNAME ჩანაწერები",
            ],
        ];
    }
}
