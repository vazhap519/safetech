<x-filament-panels::page>
    <style>
        .b2b-stack { display: flex; flex-direction: column; gap: 1.5rem; }
        .b2b-sub-stack { display: flex; flex-direction: column; gap: 1rem; }
        .b2b-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 155px), 1fr)); gap: 0.75rem; }
        .b2b-kpi-card { border: 1px solid rgba(148, 163, 184, 0.28); border-radius: 0.85rem; padding: 1rem 1.1rem; background: rgba(148, 163, 184, 0.04); }
        .b2b-kpi-label { font-size: 0.78rem; color: #64748b; }
        .dark .b2b-kpi-label { color: #94a3b8; }
        .b2b-kpi-value { margin-top: 0.35rem; font-size: 1.45rem; font-weight: 700; line-height: 1.2; }
        .b2b-kpi-primary { color: #2563eb; }
        .dark .b2b-kpi-primary { color: #60a5fa; }
        .b2b-kpi-success { color: #16a34a; }
        .dark .b2b-kpi-success { color: #4ade80; }
        .b2b-kpi-danger { color: #dc2626; }
        .dark .b2b-kpi-danger { color: #f87171; }
        .b2b-badges { display: flex; flex-wrap: wrap; gap: 0.5rem; }
        .b2b-alert-warning { border: 1px solid rgba(245, 158, 11, 0.45); background: rgba(245, 158, 11, 0.1); border-radius: 0.75rem; padding: 0.85rem 1rem; font-size: 0.84rem; line-height: 1.55; }
        .b2b-two-col { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: 1rem; }
        .b2b-three-col { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 1rem; }
        .b2b-card { border: 1px solid rgba(148, 163, 184, 0.28); border-radius: 0.85rem; padding: 1.15rem; background: rgba(148, 163, 184, 0.03); }
        .b2b-card-dashed { border: 1px dashed rgba(148, 163, 184, 0.4); border-radius: 0.85rem; padding: 1.15rem; background: rgba(148, 163, 184, 0.03); }
        .b2b-row-between { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; }
        .b2b-inline { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; }
        .b2b-title { font-size: 0.95rem; font-weight: 600; }
        .b2b-muted { font-size: 0.82rem; color: #64748b; line-height: 1.5; }
        .dark .b2b-muted { color: #94a3b8; }
        .b2b-meta { margin-top: 0.75rem; display: flex; flex-direction: column; gap: 0.4rem; font-size: 0.82rem; line-height: 1.5; }
        .b2b-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.8rem; word-break: break-word; }
        .b2b-code-pill { display: inline-block; padding: 0.15rem 0.45rem; border-radius: 0.35rem; background: rgba(148, 163, 184, 0.16); font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.76rem; word-break: break-all; user-select: all; }
        .b2b-table-wrap { margin-top: 0.9rem; overflow-x: auto; }
        .b2b-table { width: 100%; border-collapse: collapse; font-size: 0.82rem; text-align: left; }
        .b2b-table th, .b2b-table td { padding: 0.65rem 0.6rem; border-bottom: 1px solid rgba(148, 163, 184, 0.22); vertical-align: top; }
        .b2b-table th { font-weight: 600; color: #64748b; white-space: nowrap; }
        .dark .b2b-table th { color: #94a3b8; }
        .b2b-pre { margin-top: 0.5rem; padding: 0.85rem 1rem; border-radius: 0.65rem; border: 1px solid rgba(148, 163, 184, 0.25); background: #0f172a; color: #e2e8f0; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.78rem; line-height: 1.55; overflow-x: auto; white-space: pre; user-select: all; }
        .b2b-field { display: flex; flex-direction: column; gap: 0.4rem; width: 100%; }
        .b2b-field label { font-size: 0.82rem; font-weight: 600; color: #475569; }
        .dark .b2b-field label { color: #cbd5e1; }
        .b2b-input, .b2b-select, .b2b-textarea {
            display: block;
            width: 100%;
            box-sizing: border-box;
            padding: 0.62rem 0.8rem;
            border-radius: 0.6rem;
            border: 1px solid rgba(148, 163, 184, 0.42);
            background: rgba(255, 255, 255, 0.92);
            color: #0f172a;
            font-size: 0.88rem;
            line-height: 1.5;
        }
        .dark .b2b-input, .dark .b2b-select, .dark .b2b-textarea {
            background: rgba(15, 23, 42, 0.75);
            color: #f8fafc;
            border-color: rgba(148, 163, 184, 0.35);
        }
        .b2b-select option { color: #0f172a; background: #ffffff; }
        .dark .b2b-select option { color: #f8fafc; background: #0f172a; }
        .b2b-input-sm { max-width: 240px; padding: 0.42rem 0.65rem; font-size: 0.8rem; }
        .b2b-textarea { min-height: 175px; resize: vertical; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.84rem; line-height: 1.58; }
        .b2b-error { font-size: 0.78rem; color: #dc2626; }
        .dark .b2b-error { color: #f87171; }
        .b2b-preview-box { border: 1px solid rgba(148, 163, 184, 0.32); border-radius: 0.75rem; padding: 1.1rem; background: rgba(148, 163, 184, 0.06); }
        .b2b-preview-body { margin-top: 0.45rem; white-space: pre-wrap; word-break: break-word; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.84rem; line-height: 1.65; }
        .b2b-send-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 0.85rem; }
        .b2b-send-field { flex: 1 1 280px; }
    </style>

    @php
        $diagnostics = $this->diagnostics;
        $smtp = $diagnostics['smtp'];
        $dns = $diagnostics['dns'];
        $stats = $diagnostics['stats'];
        $preview = $this->preview;
        $stepLabels = $this->stepLabels;
        $customMap = $this->customStepMap;
        $guide = $diagnostics['selected_provider_guide'];
    @endphp

    <div class="b2b-stack">
        <div class="b2b-kpi-grid">
            <div class="b2b-kpi-card">
                <div class="b2b-kpi-label">სულ ლიდები</div>
                <div class="b2b-kpi-value">{{ $stats['total'] }}</div>
            </div>
            <div class="b2b-kpi-card">
                <div class="b2b-kpi-label">მონახაზი (Draft)</div>
                <div class="b2b-kpi-value">{{ $stats['draft'] }}</div>
            </div>
            <div class="b2b-kpi-card">
                <div class="b2b-kpi-label">გასაგზავნი ახლა</div>
                <div class="b2b-kpi-value b2b-kpi-primary">{{ $stats['due_now'] }}</div>
            </div>
            <div class="b2b-kpi-card">
                <div class="b2b-kpi-label">უპასუხა (Replied)</div>
                <div class="b2b-kpi-value b2b-kpi-success">{{ $stats['replied'] }}</div>
            </div>
            <div class="b2b-kpi-card">
                <div class="b2b-kpi-label">დასრულებული</div>
                <div class="b2b-kpi-value">{{ $stats['completed'] }}</div>
            </div>
            <div class="b2b-kpi-card">
                <div class="b2b-kpi-label">Bounced</div>
                <div class="b2b-kpi-value b2b-kpi-danger">{{ $stats['bounced'] }}</div>
            </div>
        </div>

        <x-filament::section>
            <x-slot name="heading">SMTP და დომენის DNS დიაგნოსტიკა ({{ $dns['domain'] }}) — {{ $diagnostics['readiness_score'] }}/{{ $diagnostics['readiness_total'] }}</x-slot>
            <x-slot name="description">ამოწმებს გამავალ SMTP კონფიგურაციას, MX, SPF, DMARC და DKIM ჩანაწერებს Inbox Deliverability-სთვის.</x-slot>

            <div class="b2b-sub-stack">
                <div class="b2b-badges">
                    @foreach ($diagnostics['readiness'] as $item)
                        <x-filament::badge :color="match ($item['status']) { 'ok' => 'success', 'warning' => 'warning', default => 'danger' }">
                            {{ $item['ok'] ? '✓' : '!' }} {{ $item['label'] }}
                        </x-filament::badge>
                    @endforeach
                </div>

                @if (! empty($smtp['is_freemail_sender']))
                    <div class="b2b-alert-warning">
                        <strong>ყურადღება — უფასო გამგზავნი ({{ $smtp['from_address'] }}):</strong>
                        სერვერის <code class="b2b-code-pill">back/.env</code>-ში ჯერ არ არის მითითებული კორპორატიული <code class="b2b-code-pill">OUTREACH_FROM_ADDRESS=info@{{ $dns['domain'] }}</code>, ამიტომ იყენებს საერთო მეილს (<code class="b2b-code-pill">{{ $smtp['from_address'] }}</code>).
                        ქვემოთ მოცემული DNS შემოწმება და Cloudflare ჩანაწერები ავტომატურად ეხება თქვენს დომენს — <strong>{{ $dns['domain'] }}</strong>.
                    </div>
                @endif

                <div class="b2b-two-col">
                    <div class="b2b-card">
                        <div class="b2b-row-between">
                            <span class="b2b-title">გამავალი SMTP (<code class="b2b-mono">{{ $smtp['effective_mailer'] }}</code>)</span>
                            <x-filament::badge :color="match ($smtp['status']) { 'ok' => 'success', 'warning' => 'warning', default => 'danger' }">
                                {{ $smtp['status'] === 'ok' ? 'მზადაა' : ($smtp['status'] === 'warning' ? 'ყურადღება' : 'გასამართია') }}
                            </x-filament::badge>
                        </div>
                        <p class="b2b-muted" style="margin-top: 0.55rem;">{{ $smtp['summary'] }}</p>
                        <div class="b2b-meta">
                            <div><span class="b2b-muted">გამგზავნი:</span> <span class="b2b-mono">{{ $smtp['from_name'] }} &lt;{{ $smtp['from_address'] }}&gt;</span></div>
                            <div><span class="b2b-muted">SMTP ჰოსტი:</span> <span class="b2b-mono">{{ $smtp['host'] ?: '—' }}:{{ $smtp['port'] ?: '—' }}</span></div>
                            <div><span class="b2b-muted">ავტორიზაცია:</span> {{ $smtp['has_credentials'] ? 'შევსებულია' : 'ცარიელია' }} · <span class="b2b-muted">სქემა:</span> {{ $smtp['scheme'] ?: 'default' }}</div>
                        </div>
                    </div>

                    <div class="b2b-card">
                        <div class="b2b-row-between">
                            <span class="b2b-title">DNS ჩანაწერები (<code class="b2b-mono">{{ $dns['domain'] }}</code>)</span>
                            <x-filament::button wire:click="refreshDiagnostics" color="gray" size="sm" icon="heroicon-o-arrow-path">
                                DNS-ის ხელახლა შემოწმება
                            </x-filament::button>
                        </div>

                        <div class="b2b-inline" style="margin-top: 0.75rem;">
                            <label for="dkim-selector-input" class="b2b-muted" style="font-weight: 600;">DKIM სელექტორი:</label>
                            <input
                                id="dkim-selector-input"
                                type="text"
                                wire:model.live.debounce.400ms="dkimSelector"
                                placeholder="მაგ. zmail, google, mail"
                                class="b2b-input b2b-input-sm b2b-mono"
                            />
                        </div>

                        @if ($dns['skipped'])
                            <p class="b2b-muted" style="margin-top: 0.75rem;">DNS ცოცხალი შემოწმება გამოტოვებულია სატესტო გარემოში.</p>
                        @elseif ($dns['error'])
                            <p class="b2b-error" style="margin-top: 0.75rem;">DNS შემოწმების შეცდომა: {{ $dns['error'] }}</p>
                        @else
                            <div class="b2b-meta">
                                <div class="b2b-inline">
                                    <strong>MX:</strong>
                                    @if ($dns['cloudflare_receive_only_mx'])
                                        <x-filament::badge color="warning">Cloudflare Email Routing (მხოლოდ მიღება)</x-filament::badge>
                                    @elseif ($dns['mx'])
                                        <x-filament::badge color="success">{{ count($dns['mx']) }} ჩანაწერი</x-filament::badge>
                                    @else
                                        <x-filament::badge color="danger">MX არ მოიძებნა</x-filament::badge>
                                    @endif
                                    <span class="b2b-mono b2b-muted">{{ $dns['mx'] ? implode(', ', $dns['mx']) : '—' }}</span>
                                </div>

                                <div class="b2b-inline">
                                    <strong>SPF:</strong>
                                    @if (! $dns['spf_present'])
                                        <x-filament::badge color="danger">SPF არ არსებობს</x-filament::badge>
                                    @elseif ($dns['spf_has_sender'])
                                        <x-filament::badge color="success">გამავალი სერვერი გაწერილია</x-filament::badge>
                                    @else
                                        <x-filament::badge color="warning">მხოლოდ Cloudflare SPF — დაამატეთ SMTP include</x-filament::badge>
                                    @endif
                                    <span class="b2b-mono b2b-muted">{{ $dns['spf'] ?: '—' }}</span>
                                </div>

                                <div class="b2b-inline">
                                    <strong>DMARC (<code class="b2b-mono">_dmarc</code>):</strong>
                                    <x-filament::badge :color="$dns['dmarc_ok'] ? 'success' : 'danger'">
                                        {{ $dns['dmarc_ok'] ? 'აქტიურია' : 'არ არსებობს' }}
                                    </x-filament::badge>
                                    <span class="b2b-mono b2b-muted">{{ $dns['dmarc'] ?: $diagnostics['dmarc_recommended'] }}</span>
                                </div>

                                <div class="b2b-inline">
                                    <strong>DKIM:</strong>
                                    @if ($dns['dkim_ok'])
                                        <x-filament::badge color="success">აქტიურია ({{ $dns['dkim_selector'] }}._domainkey)</x-filament::badge>
                                    @else
                                        <x-filament::badge color="warning">არ მოიძებნა ({{ implode(', ', $dns['dkim_checked_selectors'] ?? []) }})</x-filament::badge>
                                    @endif
                                    @if ($dns['dkim_record'])
                                        <span class="b2b-mono b2b-muted">{{ $dns['dkim_record'] }}</span>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="b2b-card-dashed">
                    <div class="b2b-row-between">
                        <div>
                            <div class="b2b-title">Cloudflare DNS და .env კონფიგურაცია ({{ $dns['domain'] }}) — {{ $guide['name'] }}</div>
                            <p class="b2b-muted" style="margin-top: 0.2rem;">{{ $guide['note'] }}</p>
                        </div>

                        <div class="b2b-inline">
                            <label for="provider-select" class="b2b-muted" style="font-weight: 600;">პროვაიდერი:</label>
                            <select id="provider-select" wire:model.live="selectedProvider" class="b2b-select" style="width: auto; min-width: 190px;">
                                @foreach ($diagnostics['providers'] as $providerOption)
                                    <option value="{{ $providerOption['key'] }}">{{ $providerOption['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="b2b-table-wrap">
                        <table class="b2b-table">
                            <thead>
                                <tr>
                                    <th>ტიპი</th>
                                    <th>სახელი (Name)</th>
                                    <th>მნიშვნელობა (Content)</th>
                                    <th>Proxy</th>
                                    <th>სტატუსი</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($diagnostics['cloudflare_records'] as $record)
                                    <tr>
                                        <td class="b2b-mono" style="font-weight: 700;">{{ $record['type'] }}</td>
                                        <td class="b2b-mono">{{ $record['name'] }}</td>
                                        <td>
                                            <code class="b2b-code-pill">{{ $record['content'] }}</code>
                                            <div class="b2b-muted" style="margin-top: 0.3rem; font-size: 0.76rem;">{{ $record['note'] }}</div>
                                        </td>
                                        <td style="white-space: nowrap;">{{ $record['proxy'] }}</td>
                                        <td style="white-space: nowrap;">
                                            <x-filament::badge :color="match ($record['status']) { 'ok' => 'success', 'update' => 'warning', default => 'info' }">
                                                {{ $record['status'] === 'ok' ? 'OK' : ($record['status'] === 'update' ? 'განახლება' : 'დამატება') }}
                                            </x-filament::badge>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="b2b-two-col" style="margin-top: 1rem;">
                        <div x-data="{ copied: false }">
                            <div class="b2b-row-between">
                                <div class="b2b-title" style="font-size: 0.84rem;">სერვერის <code class="b2b-mono">back/.env</code> პარამეტრები ({{ $guide['name'] }})</div>
                                <x-filament::button
                                    type="button"
                                    size="xs"
                                    color="gray"
                                    icon="heroicon-o-clipboard-document"
                                    x-on:click="navigator.clipboard?.writeText($refs.envSnippet.innerText); copied = true; setTimeout(() => copied = false, 2000)"
                                >
                                    <span x-text="copied ? 'დაკოპირდა ✓' : 'კოპირება'">კოპირება</span>
                                </x-filament::button>
                            </div>
                            <pre x-ref="envSnippet" class="b2b-pre">{{ $guide['env'] }}</pre>
                        </div>
                        <div x-data="{ copied: false }">
                            <div class="b2b-row-between">
                                <div class="b2b-title" style="font-size: 0.84rem;">Cloudflare TXT ზონის ბლოკი</div>
                                <x-filament::button
                                    type="button"
                                    size="xs"
                                    color="gray"
                                    icon="heroicon-o-clipboard-document"
                                    x-on:click="navigator.clipboard?.writeText($refs.dnsSnippet.innerText); copied = true; setTimeout(() => copied = false, 2000)"
                                >
                                    <span x-text="copied ? 'დაკოპირდა ✓' : 'კოპირება'">კოპირება</span>
                                </x-filament::button>
                            </div>
                            <pre x-ref="dnsSnippet" class="b2b-pre">{{ $diagnostics['cloudflare_bind_zone'] }}</pre>
                        </div>
                    </div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">4-ეტაპიანი Plain-Text წერილების შაბლონები</x-slot>
            <x-slot name="description">გამოიყენება მხოლოდ სუფთა ტექსტი (HTML-ის გარეშე). ხელმისაწვდომი ცვლადები: @{{company_name}} და @{{category}}.</x-slot>

            <form wire:submit="saveTemplates" class="b2b-sub-stack">
                @foreach ($stepLabels as $step => $label)
                    <div class="b2b-card">
                        <div class="b2b-row-between" style="margin-bottom: 0.85rem;">
                            <span class="b2b-title">{{ $label }}</span>
                            <x-filament::badge :color="$customMap[$step] ? 'info' : 'gray'">
                                {{ $customMap[$step] ? 'მორგებული ტექსტი' : 'სტანდარტული ტექსტი' }}
                            </x-filament::badge>
                        </div>

                        <div class="b2b-sub-stack">
                            <div class="b2b-field">
                                <label for="template-subject-{{ $step }}">წერილის სათაური (Subject)</label>
                                <input
                                    id="template-subject-{{ $step }}"
                                    type="text"
                                    wire:model="templates.{{ $step }}.subject"
                                    class="b2b-input"
                                />
                                @error("templates.{$step}.subject")
                                    <p class="b2b-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="b2b-field">
                                <label for="template-body-{{ $step }}">წერილის ტექსტი (Plain Text)</label>
                                <textarea
                                    id="template-body-{{ $step }}"
                                    rows="7"
                                    wire:model="templates.{{ $step }}.body"
                                    class="b2b-textarea"
                                ></textarea>
                                @error("templates.{$step}.body")
                                    <p class="b2b-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>
                @endforeach

                <div class="b2b-row-between">
                    <x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled">
                        შაბლონების შენახვა
                    </x-filament::button>

                    <x-filament::button
                        type="button"
                        color="gray"
                        icon="heroicon-o-arrow-uturn-left"
                        wire:click="resetTemplates"
                        wire:confirm="აღდგეს ოთხივე ეტაპის სტანდარტული ქართული ტექსტები?"
                    >
                        სტანდარტულზე დაბრუნება
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">ცოცხალი Preview და სატესტო წერილის გაგზავნა</x-slot>
            <x-slot name="description">შეამოწმეთ როგორ ჩაჯდება @{{company_name}} / @{{category}} და გააგზავნეთ სატესტო წერილი შენახული შაბლონით.</x-slot>

            <div class="b2b-sub-stack">
                <div class="b2b-three-col">
                    <div class="b2b-field">
                        <label for="preview-step">ეტაპი</label>
                        <select id="preview-step" wire:model.live="previewStep" class="b2b-select">
                            @foreach ($stepLabels as $step => $label)
                                <option value="{{ $step }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="b2b-field">
                        <label for="preview-company">კომპანია</label>
                        <input
                            id="preview-company"
                            type="text"
                            wire:model.live="previewCompany"
                            class="b2b-input"
                        />
                        @error('previewCompany') <p class="b2b-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="b2b-field">
                        <label for="preview-category">სფერო</label>
                        <input
                            id="preview-category"
                            type="text"
                            wire:model.live="previewCategory"
                            class="b2b-input"
                        />
                    </div>
                </div>

                <div class="b2b-preview-box">
                    <div class="b2b-muted" style="font-weight: 600;">Subject:</div>
                    <div class="b2b-title" style="margin-top: 0.2rem;">{{ $preview['subject'] }}</div>
                    <div class="b2b-muted" style="margin-top: 0.85rem; font-weight: 600;">Body (Plain Text):</div>
                    <pre class="b2b-preview-body">{{ $preview['body'] }}</pre>
                </div>

                <div class="b2b-send-row">
                    <div class="b2b-field b2b-send-field">
                        <label for="test-recipient">სატესტო მიმღები (Email)</label>
                        <input
                            id="test-recipient"
                            type="email"
                            wire:model="testRecipient"
                            placeholder="name@example.com"
                            class="b2b-input"
                        />
                        @error('testRecipient') <p class="b2b-error">{{ $message }}</p> @enderror
                    </div>

                    <x-filament::button wire:click="sendTestEmail" color="info" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled">
                        სატესტო წერილის გაგზავნა
                    </x-filament::button>
                </div>
                <p class="b2b-muted">სატესტო გაგზავნა იყენებს ბოლოს შენახულ შაბლონს. რედაქტირების შემდეგ ჯერ დააჭირეთ „შაბლონების შენახვა“.</p>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
