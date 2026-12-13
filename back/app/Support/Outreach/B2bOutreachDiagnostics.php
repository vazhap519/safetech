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
    private const DEFAULT_DKIM_SELECTORS = ['zmail', 'google', 'mail', 'dkim', 'default'];

    private const FREEMAIL_DOMAINS = [
        'gmail.com',
        'googlemail.com',
        'yahoo.com',
        'ymail.com',
        'outlook.com',
        'hotmail.com',
        'live.com',
        'msn.com',
        'icloud.com',
        'me.com',
        'mail.ru',
        'bk.ru',
        'inbox.ru',
        'list.ru',
        'yandex.ru',
        'yandex.com',
        'proton.me',
        'protonmail.com',
    ];

    public function __construct(private readonly ?Closure $dnsResolver = null) {}

    /**
     * @return array{
     *     smtp: array<string, mixed>,
     *     dns: array<string, mixed>,
     *     providers: array<int, array<string, string>>,
     *     selected_provider: string,
     *     selected_provider_guide: array<string, string>,
     *     readiness: array<int, array<string, mixed>>,
     *     readiness_score: int,
     *     readiness_total: int,
     *     cloudflare_records: array<int, array<string, string>>,
     *     cloudflare_bind_zone: string,
     *     dmarc_recommended: string,
     *     stats: array<string, int>
     * }
     */
    public function inspect(
        bool $forceRefresh = false,
        ?string $provider = null,
        ?string $dkimSelector = null,
    ): array {
        $smtp = $this->inspectSmtp();
        $domain = (string) $smtp['corporate_domain'];
        $selectedProvider = $this->normalizeProvider($provider);
        $cleanSelector = $this->sanitizeSelector($dkimSelector, $domain);

        if ($this->dnsResolver === null && app()->runningUnitTests()) {
            $dns = $this->emptyDnsPayload($domain, true);
        } elseif ($this->dnsResolver !== null) {
            $dns = $this->resolveDns($domain, $cleanSelector);
        } else {
            $selectorCachePart = $cleanSelector !== '' ? $cleanSelector : 'auto';
            $cacheKey = "b2b_outreach_dns:{$domain}:{$selectorCachePart}";
            if ($forceRefresh) {
                Cache::forget($cacheKey);
            }

            $dns = Cache::remember(
                $cacheKey,
                60,
                fn (): array => $this->resolveDns($domain, $cleanSelector),
            );
        }

        $dns['sender_domain'] = (string) $smtp['sender_domain'];
        $dns['is_freemail_sender'] = (bool) $smtp['is_freemail_sender'];

        $providers = $this->providerGuides($domain);
        $selectedGuide = collect($providers)->firstWhere('key', $selectedProvider) ?? $providers[0];
        $dmarcRecommended = "v=DMARC1; p=quarantine; rua=mailto:info@{$domain}; adkim=r; aspf=r; pct=100";
        $readiness = $this->buildReadinessChecklist($smtp, $dns);
        $readinessScore = collect($readiness)->where('ok', true)->count();

        return [
            'smtp' => $smtp,
            'dns' => $dns,
            'providers' => $providers,
            'selected_provider' => $selectedProvider,
            'selected_provider_guide' => $selectedGuide,
            'readiness' => $readiness,
            'readiness_score' => $readinessScore,
            'readiness_total' => count($readiness),
            'cloudflare_records' => $this->buildCloudflareRecords($domain, $dns, $selectedGuide, $dmarcRecommended),
            'cloudflare_bind_zone' => $this->buildCloudflareBindZone($domain, $selectedGuide, $dmarcRecommended),
            'dmarc_recommended' => $dmarcRecommended,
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

        $senderDomain = $this->extractDomain($fromAddress);
        $isFreemailSender = $this->isFreemailDomain($senderDomain);
        $corporateDomain = $this->resolveCorporateDomain($senderDomain);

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
        } elseif ($isFreemailSender) {
            $status = 'warning';
            $summary = "SMTP მუშაობს ({$effectiveMailer}: {$host}:{$port}), მაგრამ გამგზავნად მითითებულია უფასო მეილი ({$fromAddress}). B2B კამპანიისთვის სასურველია კორპორატიული მისამართი info@{$corporateDomain} (.env: OUTREACH_FROM_ADDRESS=info@{$corporateDomain}).";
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
            'sender_domain' => $senderDomain,
            'corporate_domain' => $corporateDomain,
            'is_freemail_sender' => $isFreemailSender,
            'host' => $host,
            'port' => $port,
            'scheme' => $scheme,
            'has_credentials' => $hasCredentials,
            'is_local_host' => $isLocalHost,
            'is_failover' => $isFailover,
            'is_log_or_array' => $isLogOrArray,
            'ready' => $ready,
            'status' => $status,
            'summary' => $summary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveDns(string $domain, string $cleanSelector = ''): array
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

            $dkim = $this->resolveDkim($domain, $cleanSelector);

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
                'dkim_ok' => $dkim['dkim_ok'],
                'dkim_selector' => $dkim['dkim_selector'],
                'dkim_record' => $dkim['dkim_record'],
                'dkim_checked_selectors' => $dkim['dkim_checked_selectors'],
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
     * @return array{
     *     dkim_ok: bool,
     *     dkim_selector: ?string,
     *     dkim_record: ?string,
     *     dkim_checked_selectors: array<int, string>
     * }
     */
    private function resolveDkim(string $domain, string $cleanSelector): array
    {
        $selectors = $cleanSelector !== '' ? [$cleanSelector] : self::DEFAULT_DKIM_SELECTORS;

        foreach ($selectors as $selector) {
            $host = "{$selector}._domainkey.{$domain}";
            $txtRecords = $this->queryDns($host, DNS_TXT);

            foreach ($txtRecords as $record) {
                $txt = trim((string) ($record['txt'] ?? implode('', (array) ($record['entries'] ?? []))));
                if ($txt === '') {
                    continue;
                }
                if (stripos($txt, 'v=dkim1') !== false || (bool) preg_match('/(?:^|;\s*)p=/i', $txt)) {
                    return [
                        'dkim_ok' => true,
                        'dkim_selector' => $selector,
                        'dkim_record' => $txt,
                        'dkim_checked_selectors' => $selectors,
                    ];
                }
            }

            $cnameRecords = $this->queryDns($host, DNS_CNAME);
            foreach ($cnameRecords as $record) {
                $target = rtrim(trim((string) ($record['target'] ?? '')), '.');
                if ($target !== '') {
                    return [
                        'dkim_ok' => true,
                        'dkim_selector' => $selector,
                        'dkim_record' => "CNAME -> {$target}",
                        'dkim_checked_selectors' => $selectors,
                    ];
                }
            }
        }

        return [
            'dkim_ok' => false,
            'dkim_selector' => null,
            'dkim_record' => null,
            'dkim_checked_selectors' => $selectors,
        ];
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
            'dkim_ok' => false,
            'dkim_selector' => null,
            'dkim_record' => null,
            'dkim_checked_selectors' => [],
            'error' => null,
        ];
    }

    private function normalizeProvider(?string $provider): string
    {
        $normalized = strtolower(trim((string) $provider));

        return in_array($normalized, ['zoho', 'google', 'brevo'], true) ? $normalized : 'zoho';
    }

    private function sanitizeSelector(?string $selector, string $domain): string
    {
        $value = strtolower(trim((string) $selector));
        if ($value === '') {
            return '';
        }

        $domainSuffix = '._domainkey.'.strtolower($domain);
        if (str_ends_with($value, $domainSuffix)) {
            $value = substr($value, 0, -strlen($domainSuffix));
        } elseif (str_ends_with($value, '._domainkey')) {
            $value = substr($value, 0, -strlen('._domainkey'));
        }

        $sanitized = preg_replace('/[^a-zA-Z0-9._-]/', '', $value) ?? '';

        return substr(trim($sanitized, '.'), 0, 63);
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

    private function isFreemailDomain(string $domain): bool
    {
        return in_array(strtolower(trim($domain)), self::FREEMAIL_DOMAINS, true);
    }

    private function resolveCorporateDomain(string $senderDomain): string
    {
        if ($senderDomain !== '' && ! $this->isFreemailDomain($senderDomain)) {
            return $senderDomain;
        }

        $configuredDomain = strtolower(trim((string) config('outreach.domain', '')));
        if ($configuredDomain !== '' && ! $this->isFreemailDomain($configuredDomain)) {
            return $configuredDomain;
        }

        foreach ([(string) config('cms.frontend_url', ''), (string) config('app.url', '')] as $url) {
            $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST)));
            if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
                continue;
            }

            $normalized = preg_replace('/^(?:www|api|admin|cms)\./i', '', $host) ?? $host;
            if ($normalized !== '' && str_contains($normalized, '.') && ! $this->isFreemailDomain($normalized)) {
                return $normalized;
            }
        }

        return 'safetech.ge';
    }

    /**
     * @param  array<string, mixed>  $smtp
     * @param  array<string, mixed>  $dns
     * @return array<int, array<string, mixed>>
     */
    private function buildReadinessChecklist(array $smtp, array $dns): array
    {
        $smtpCredsOk = ! $smtp['is_local_host'] && $smtp['has_credentials'] && ! $smtp['is_log_or_array'];
        $isFreemail = (bool) ($smtp['is_freemail_sender'] ?? false);
        $mailerOk = ! $smtp['is_failover'] && ! $smtp['is_log_or_array'] && $smtp['enabled'] && ! $isFreemail;
        $dnsSkipped = (bool) $dns['skipped'];

        return [
            [
                'key' => 'smtp_credentials',
                'label' => 'SMTP ჰოსტი და ავტორიზაცია (.env)',
                'ok' => $smtpCredsOk,
                'status' => $smtpCredsOk ? 'ok' : 'error',
            ],
            [
                'key' => 'dedicated_mailer',
                'label' => $isFreemail
                    ? "კორპორატიული გამგზავნი (info@{$smtp['corporate_domain']})"
                    : 'OUTREACH_MAILER=smtp (Bounce დაცვა)',
                'ok' => $mailerOk,
                'status' => $mailerOk ? 'ok' : (($smtp['is_failover'] || $isFreemail) ? 'warning' : 'error'),
            ],
            [
                'key' => 'spf_sender',
                'label' => 'SPF გამავალი სერვერი (TXT)',
                'ok' => ! $dnsSkipped && (bool) $dns['spf_has_sender'],
                'status' => $dnsSkipped ? 'warning' : ($dns['spf_has_sender'] ? 'ok' : ($dns['spf_present'] ? 'warning' : 'error')),
            ],
            [
                'key' => 'dmarc',
                'label' => 'DMARC პოლიტიკა (_dmarc TXT)',
                'ok' => ! $dnsSkipped && (bool) $dns['dmarc_ok'],
                'status' => $dnsSkipped ? 'warning' : ($dns['dmarc_ok'] ? 'ok' : 'error'),
            ],
            [
                'key' => 'dkim',
                'label' => 'DKIM ხელმოწერა (_domainkey)',
                'ok' => ! $dnsSkipped && (bool) $dns['dkim_ok'],
                'status' => $dnsSkipped ? 'warning' : ($dns['dkim_ok'] ? 'ok' : 'warning'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $dns
     * @param  array<string, string>  $guide
     * @return array<int, array<string, string>>
     */
    private function buildCloudflareRecords(
        string $domain,
        array $dns,
        array $guide,
        string $dmarcRecommended,
    ): array {
        $spfMatchesProvider = (bool) $dns['spf_has_sender']
            && str_contains(strtolower((string) ($dns['spf'] ?? '')), strtolower($guide['spf_include']));

        return [
            [
                'label' => 'MX (მიღება / პასუხები)',
                'type' => 'MX',
                'name' => "@ ({$domain})",
                'content' => $dns['mx'] ? implode(', ', $dns['mx']) : $guide['mx_hint'],
                'proxy' => 'DNS only',
                'status' => $dns['cloudflare_receive_only_mx'] ? 'ok' : ($dns['mx'] ? 'ok' : 'add'),
                'note' => $dns['cloudflare_receive_only_mx']
                    ? 'Cloudflare Email Routing იღებს პასუხებს; გამავალ წერილებს სჭირდება ქვემოთ მოცემული SMTP + SPF/DKIM/DMARC.'
                    : 'შემომავალი ფოსტის ჩანაწერი.',
            ],
            [
                'label' => 'SPF (გამგზავნის ნებართვა)',
                'type' => 'TXT',
                'name' => '@',
                'content' => $guide['spf'],
                'proxy' => 'DNS only',
                'status' => $spfMatchesProvider ? 'ok' : ($dns['spf_present'] ? 'update' : 'add'),
                'note' => $spfMatchesProvider
                    ? 'გამავალი პროვაიდერის include გაწერილია.'
                    : ($dns['spf_present'] ? 'ჩაანაცვლეთ არსებული SPF TXT ჩანაწერი ამ გაერთიანებული მნიშვნელობით.' : 'დაამატეთ ახალი TXT ჩანაწერი root დომენზე.'),
            ],
            [
                'label' => 'DMARC (Inbox-ში მოხვედრა)',
                'type' => 'TXT',
                'name' => '_dmarc',
                'content' => $dmarcRecommended,
                'proxy' => 'DNS only',
                'status' => $dns['dmarc_ok'] ? 'ok' : 'add',
                'note' => $dns['dmarc_ok'] ? 'DMARC ჩანაწერი უკვე აქტიურია.' : 'დაამატეთ Cloudflare DNS-ში TXT ჩანაწერი სახელით _dmarc.',
            ],
            [
                'label' => 'DKIM (კრიპტოგრაფიული ხელმოწერა)',
                'type' => $guide['dkim_type'],
                'name' => $dns['dkim_ok'] && $dns['dkim_selector']
                    ? "{$dns['dkim_selector']}._domainkey"
                    : $guide['dkim_host'],
                'content' => $dns['dkim_ok'] && $dns['dkim_record']
                    ? (string) $dns['dkim_record']
                    : $guide['dkim_value_hint'],
                'proxy' => 'DNS only',
                'status' => $dns['dkim_ok'] ? 'ok' : 'add',
                'note' => $dns['dkim_ok']
                    ? "ნაპოვნია აქტიური DKIM სელექტორი: {$dns['dkim_selector']}."
                    : 'Cloudflare-ში Proxy აუცილებლად იყოს გამორთული (DNS only).',
            ],
        ];
    }

    /**
     * @param  array<string, string>  $guide
     */
    private function buildCloudflareBindZone(
        string $domain,
        array $guide,
        string $dmarcRecommended,
    ): string {
        return implode("\n", [
            ";; SafeTech ({$domain}) — {$guide['name']} (Cloudflare DNS TXT)",
            "@\t1\tIN\tTXT\t\"{$guide['spf']}\"",
            "_dmarc\t1\tIN\tTXT\t\"{$dmarcRecommended}\"",
            ";; DKIM ({$guide['dkim_type']} / DNS only): {$guide['dkim_host']}.{$domain} => {$guide['dkim_value_hint']}",
        ]);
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
                'key' => 'zoho',
                'name' => 'Zoho Mail',
                'note' => 'ბიზნეს საფოსტო ყუთი + გამავალი SMTP (smtp.zoho.com / smtp.zoho.eu).',
                'env' => "OUTREACH_MAILER=smtp\nMAIL_HOST=smtp.zoho.com\nMAIL_PORT=587\nMAIL_SCHEME=tls\nMAIL_USERNAME=info@{$domain}\nMAIL_PASSWORD=APP_PASSWORD\nOUTREACH_FROM_ADDRESS=info@{$domain}",
                'spf' => 'v=spf1 include:_spf.mx.cloudflare.net include:zoho.com ~all',
                'spf_include' => 'zoho.com',
                'mx_hint' => 'mx.zoho.com / route1.mx.cloudflare.net',
                'dkim_type' => 'TXT',
                'dkim_host' => 'zmail._domainkey',
                'dkim_value_hint' => 'Zoho Admin → Email Configuration → DKIM-ში დაგენერირებული v=DKIM1; k=rsa; p=... მნიშვნელობა',
                'dkim' => "Zoho Admin Panel → Email Configuration → DKIM (მაგ. zmail._domainkey.{$domain} TXT)",
            ],
            [
                'key' => 'google',
                'name' => 'Google Workspace',
                'note' => 'მაღალი Deliverability; საჭიროებს App Password-ს ან SMTP Relay-ს.',
                'env' => "OUTREACH_MAILER=smtp\nMAIL_HOST=smtp.gmail.com\nMAIL_PORT=587\nMAIL_SCHEME=tls\nMAIL_USERNAME=info@{$domain}\nMAIL_PASSWORD=GOOGLE_APP_PASSWORD\nOUTREACH_FROM_ADDRESS=info@{$domain}",
                'spf' => 'v=spf1 include:_spf.mx.cloudflare.net include:_spf.google.com ~all',
                'spf_include' => '_spf.google.com',
                'mx_hint' => 'smtp.google.com',
                'dkim_type' => 'TXT',
                'dkim_host' => 'google._domainkey',
                'dkim_value_hint' => 'Google Admin → Gmail → Authenticate email-ში გაცემული v=DKIM1; k=rsa; p=... გასაღები',
                'dkim' => "Google Admin → Apps → Google Workspace → Gmail → Authenticate email (google._domainkey.{$domain} TXT)",
            ],
            [
                'key' => 'brevo',
                'name' => 'Brevo (SMTP Relay)',
                'note' => 'სტაბილური API/SMTP გაგზავნა დომენის ვერიფიკაციით (უფასო 300/დღეში).',
                'env' => "OUTREACH_MAILER=smtp\nMAIL_HOST=smtp-relay.brevo.com\nMAIL_PORT=587\nMAIL_SCHEME=tls\nMAIL_USERNAME=BREVO_SMTP_LOGIN\nMAIL_PASSWORD=BREVO_SMTP_KEY\nOUTREACH_FROM_ADDRESS=info@{$domain}",
                'spf' => 'v=spf1 include:_spf.mx.cloudflare.net include:spf.brevo.com ~all',
                'spf_include' => 'spf.brevo.com',
                'mx_hint' => 'Cloudflare Email Routing (მიღებისთვის უცვლელი რჩება)',
                'dkim_type' => 'CNAME',
                'dkim_host' => 'brevo1._domainkey (და brevo2._domainkey / mail._domainkey)',
                'dkim_value_hint' => 'Brevo → Senders, Domains & Dedicated IPs-ის მიერ მოცემული CNAME მნიშვნელობა (Proxy: DNS only)',
                'dkim' => "Brevo → Senders & Domains-ის მიერ გაცემული _domainkey.{$domain} CNAME ჩანაწერები",
            ],
        ];
    }
}
