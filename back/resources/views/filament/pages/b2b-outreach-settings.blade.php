<x-filament-panels::page>
    @php
        $diagnostics = $this->diagnostics;
        $smtp = $diagnostics['smtp'];
        $dns = $diagnostics['dns'];
        $stats = $diagnostics['stats'];
        $preview = $this->preview;
        $stepLabels = $this->stepLabels;
        $customMap = $this->customStepMap;
    @endphp

    <div class="space-y-6">
        <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <x-filament::section>
                <div class="text-xs text-gray-500">სულ ლიდები</div>
                <div class="mt-1 text-xl font-semibold">{{ $stats['total'] }}</div>
            </x-filament::section>
            <x-filament::section>
                <div class="text-xs text-gray-500">მონახაზი (Draft)</div>
                <div class="mt-1 text-xl font-semibold">{{ $stats['draft'] }}</div>
            </x-filament::section>
            <x-filament::section>
                <div class="text-xs text-gray-500">გასაგზავნი ახლა</div>
                <div class="mt-1 text-xl font-semibold text-primary-600">{{ $stats['due_now'] }}</div>
            </x-filament::section>
            <x-filament::section>
                <div class="text-xs text-gray-500">უპასუხა (Replied)</div>
                <div class="mt-1 text-xl font-semibold text-success-600">{{ $stats['replied'] }}</div>
            </x-filament::section>
            <x-filament::section>
                <div class="text-xs text-gray-500">დასრულებული</div>
                <div class="mt-1 text-xl font-semibold">{{ $stats['completed'] }}</div>
            </x-filament::section>
            <x-filament::section>
                <div class="text-xs text-gray-500">Bounced</div>
                <div class="mt-1 text-xl font-semibold text-danger-600">{{ $stats['bounced'] }}</div>
            </x-filament::section>
        </div>

        <x-filament::section>
            <x-slot name="heading">SMTP და დომენის DNS დიაგნოსტიკა ({{ $dns['domain'] }}) — {{ $diagnostics['readiness_score'] }}/{{ $diagnostics['readiness_total'] }}</x-slot>
            <x-slot name="description">ამოწმებს გამავალ SMTP კონფიგურაციას, MX, SPF, DMARC და DKIM ჩანაწერებს Inbox Deliverability-სთვის.</x-slot>

            <div class="space-y-4">
                <div class="flex flex-wrap gap-2">
                    @foreach ($diagnostics['readiness'] as $item)
                        <x-filament::badge :color="match ($item['status']) { 'ok' => 'success', 'warning' => 'warning', default => 'danger' }">
                            {{ $item['ok'] ? '✓' : '!' }} {{ $item['label'] }}
                        </x-filament::badge>
                    @endforeach
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium">გამავალი SMTP (<code class="font-mono">{{ $smtp['effective_mailer'] }}</code>)</span>
                            <x-filament::badge :color="match ($smtp['status']) { 'ok' => 'success', 'warning' => 'warning', default => 'danger' }">
                                {{ $smtp['status'] === 'ok' ? 'მზადაა' : ($smtp['status'] === 'warning' ? 'ყურადღება' : 'გასამართია') }}
                            </x-filament::badge>
                        </div>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $smtp['summary'] }}</p>
                        <dl class="mt-3 space-y-1 text-xs text-gray-500">
                            <div>გამგზავნი: <span class="font-mono text-gray-900 dark:text-gray-100">{{ $smtp['from_name'] }} &lt;{{ $smtp['from_address'] }}&gt;</span></div>
                            <div>SMTP ჰოსტი: <span class="font-mono text-gray-900 dark:text-gray-100">{{ $smtp['host'] ?: '—' }}:{{ $smtp['port'] ?: '—' }}</span></div>
                            <div>ავტორიზაცია: {{ $smtp['has_credentials'] ? 'შევსებულია' : 'ცარიელია' }} · სქემა: {{ $smtp['scheme'] ?: 'default' }}</div>
                        </dl>
                    </div>

                    <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-medium">DNS ჩანაწერები (<code class="font-mono">{{ $dns['domain'] }}</code>)</span>
                            <x-filament::button wire:click="refreshDiagnostics" color="gray" size="sm" icon="heroicon-o-arrow-path">
                                DNS-ის ხელახლა შემოწმება
                            </x-filament::button>
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                            <label for="dkim-selector-input" class="font-medium text-gray-600 dark:text-gray-300">DKIM სელექტორი:</label>
                            <input
                                id="dkim-selector-input"
                                type="text"
                                wire:model.live.debounce.400ms="dkimSelector"
                                placeholder="მაგ. zmail, google, mail"
                                class="w-48 rounded-md border border-gray-300 bg-white px-2.5 py-1 font-mono text-xs dark:border-gray-700 dark:bg-gray-900"
                            />
                        </div>

                        @if ($dns['skipped'])
                            <p class="mt-2 text-sm text-gray-500">DNS ცოცხალი შემოწმება გამოტოვებულია სატესტო გარემოში.</p>
                        @elseif ($dns['error'])
                            <p class="mt-2 text-sm text-danger-600">DNS შემოწმების შეცდომა: {{ $dns['error'] }}</p>
                        @else
                            <div class="mt-3 space-y-2 text-xs">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold">MX:</span>
                                    @if ($dns['cloudflare_receive_only_mx'])
                                        <x-filament::badge color="warning">Cloudflare Email Routing (მხოლოდ მიღება)</x-filament::badge>
                                    @elseif ($dns['mx'])
                                        <x-filament::badge color="success">{{ count($dns['mx']) }} ჩანაწერი</x-filament::badge>
                                    @else
                                        <x-filament::badge color="danger">MX არ მოიძებნა</x-filament::badge>
                                    @endif
                                    <span class="font-mono text-gray-600 dark:text-gray-300">{{ $dns['mx'] ? implode(', ', $dns['mx']) : '—' }}</span>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold">SPF:</span>
                                    @if (! $dns['spf_present'])
                                        <x-filament::badge color="danger">SPF არ არსებობს</x-filament::badge>
                                    @elseif ($dns['spf_has_sender'])
                                        <x-filament::badge color="success">გამავალი სერვერი გაწერილია</x-filament::badge>
                                    @else
                                        <x-filament::badge color="warning">მხოლოდ Cloudflare SPF — დაამატეთ SMTP include</x-filament::badge>
                                    @endif
                                    <span class="break-all font-mono text-gray-600 dark:text-gray-300">{{ $dns['spf'] ?: '—' }}</span>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold">DMARC (<code class="font-mono">_dmarc</code>):</span>
                                    <x-filament::badge :color="$dns['dmarc_ok'] ? 'success' : 'danger'">
                                        {{ $dns['dmarc_ok'] ? 'აქტიურია' : 'არ არსებობს' }}
                                    </x-filament::badge>
                                    <span class="break-all font-mono text-gray-600 dark:text-gray-300">{{ $dns['dmarc'] ?: $diagnostics['dmarc_recommended'] }}</span>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold">DKIM:</span>
                                    @if ($dns['dkim_ok'])
                                        <x-filament::badge color="success">აქტიურია ({{ $dns['dkim_selector'] }}._domainkey)</x-filament::badge>
                                    @else
                                        <x-filament::badge color="warning">არ მოიძებნა ({{ implode(', ', $dns['dkim_checked_selectors'] ?? []) }})</x-filament::badge>
                                    @endif
                                    @if ($dns['dkim_record'])
                                        <span class="max-w-full truncate font-mono text-gray-600 dark:text-gray-300">{{ $dns['dkim_record'] }}</span>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                @php
                    $guide = $diagnostics['selected_provider_guide'];
                @endphp

                <div class="rounded-lg border border-dashed border-gray-300 p-4 text-xs dark:border-gray-700">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div class="font-semibold text-gray-700 dark:text-gray-200">Cloudflare DNS და .env კონფიგურაცია — {{ $guide['name'] }}</div>
                            <p class="mt-0.5 text-gray-500">{{ $guide['note'] }}</p>
                        </div>

                        <div class="flex items-center gap-2">
                            <label for="provider-select" class="font-medium text-gray-600 dark:text-gray-300">პროვაიდერი:</label>
                            <x-filament::input.wrapper>
                                <x-filament::input.select id="provider-select" wire:model.live="selectedProvider">
                                    @foreach ($diagnostics['providers'] as $providerOption)
                                        <option value="{{ $providerOption['key'] }}">{{ $providerOption['name'] }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </div>
                    </div>

                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b dark:border-gray-700">
                                    <th class="p-2">ტიპი</th>
                                    <th class="p-2">სახელი (Name)</th>
                                    <th class="p-2">მნიშვნელობა (Content)</th>
                                    <th class="p-2">Proxy</th>
                                    <th class="p-2">სტატუსი</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($diagnostics['cloudflare_records'] as $record)
                                    <tr class="border-b align-top dark:border-gray-800">
                                        <td class="p-2 font-mono font-semibold">{{ $record['type'] }}</td>
                                        <td class="p-2 font-mono">{{ $record['name'] }}</td>
                                        <td class="p-2">
                                            <code class="select-all break-all rounded bg-gray-100 px-1.5 py-0.5 font-mono text-[11px] dark:bg-gray-800">{{ $record['content'] }}</code>
                                            <div class="mt-1 text-[11px] text-gray-500">{{ $record['note'] }}</div>
                                        </td>
                                        <td class="p-2 whitespace-nowrap">{{ $record['proxy'] }}</td>
                                        <td class="p-2 whitespace-nowrap">
                                            <x-filament::badge :color="match ($record['status']) { 'ok' => 'success', 'update' => 'warning', default => 'info' }">
                                                {{ $record['status'] === 'ok' ? 'OK' : ($record['status'] === 'update' ? 'განახლება' : 'დამატება') }}
                                            </x-filament::badge>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4 grid gap-3 md:grid-cols-2">
                        <div>
                            <div class="font-semibold text-gray-700 dark:text-gray-200">სერვერის <code class="font-mono">back/.env</code> პარამეტრები ({{ $guide['name'] }})</div>
                            <pre class="mt-1.5 select-all overflow-x-auto rounded bg-gray-900 p-2.5 text-[11px] text-gray-100">{{ $guide['env'] }}</pre>
                        </div>
                        <div>
                            <div class="font-semibold text-gray-700 dark:text-gray-200">Cloudflare TXT ზონის ბლოკი</div>
                            <pre class="mt-1.5 select-all overflow-x-auto rounded bg-gray-900 p-2.5 text-[11px] text-gray-100">{{ $diagnostics['cloudflare_bind_zone'] }}</pre>
                        </div>
                    </div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">4-ეტაპიანი Plain-Text წერილების შაბლონები</x-slot>
            <x-slot name="description">გამოიყენება მხოლოდ სუფთა ტექსტი (HTML-ის გარეშე). ხელმისაწვდომი ცვლადები: @{{company_name}} და @{{category}}.</x-slot>

            <form wire:submit="saveTemplates" class="space-y-6">
                @foreach ($stepLabels as $step => $label)
                    <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold">{{ $label }}</span>
                            <x-filament::badge :color="$customMap[$step] ? 'info' : 'gray'">
                                {{ $customMap[$step] ? 'მორგებული ტექსტი' : 'სტანდარტული ტექსტი' }}
                            </x-filament::badge>
                        </div>

                        <div class="space-y-3">
                            <div>
                                <label for="template-subject-{{ $step }}" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">
                                    წერილის სათაური (Subject)
                                </label>
                                <input
                                    id="template-subject-{{ $step }}"
                                    type="text"
                                    wire:model="templates.{{ $step }}.subject"
                                    class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900"
                                />
                                @error("templates.{$step}.subject")
                                    <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="template-body-{{ $step }}" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">
                                    წერილის ტექსტი (Plain Text)
                                </label>
                                <textarea
                                    id="template-body-{{ $step }}"
                                    rows="7"
                                    wire:model="templates.{{ $step }}.body"
                                    class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 font-mono text-sm dark:border-gray-700 dark:bg-gray-900"
                                ></textarea>
                                @error("templates.{$step}.body")
                                    <p class="mt-1 text-xs text-danger-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>
                @endforeach

                <div class="flex flex-wrap items-center justify-between gap-3">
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

            <div class="space-y-4">
                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="preview-step" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">ეტაპი</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="preview-step" wire:model.live="previewStep">
                                @foreach ($stepLabels as $step => $label)
                                    <option value="{{ $step }}">{{ $label }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                    <div>
                        <label for="preview-company" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">კომპანია</label>
                        <input
                            id="preview-company"
                            type="text"
                            wire:model.live="previewCompany"
                            class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900"
                        />
                        @error('previewCompany') <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="preview-category" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">სფერო</label>
                        <input
                            id="preview-category"
                            type="text"
                            wire:model.live="previewCategory"
                            class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900"
                        />
                    </div>
                </div>

                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs font-semibold text-gray-500">Subject:</div>
                    <div class="mt-0.5 text-sm font-semibold">{{ $preview['subject'] }}</div>
                    <div class="mt-3 text-xs font-semibold text-gray-500">Body (Plain Text):</div>
                    <pre class="mt-1 whitespace-pre-wrap font-mono text-xs text-gray-800 dark:text-gray-200">{{ $preview['body'] }}</pre>
                </div>

                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-[260px] flex-1">
                        <label for="test-recipient" class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">სატესტო მიმღები (Email)</label>
                        <input
                            id="test-recipient"
                            type="email"
                            wire:model="testRecipient"
                            placeholder="name@example.com"
                            class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900"
                        />
                        @error('testRecipient') <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
                    </div>

                    <x-filament::button wire:click="sendTestEmail" color="info" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled">
                        სატესტო წერილის გაგზავნა
                    </x-filament::button>
                </div>
                <p class="text-xs text-gray-500">სატესტო გაგზავნა იყენებს ბოლოს შენახულ შაბლონს. რედაქტირების შემდეგ ჯერ დააჭირეთ „შაბლონების შენახვა“.</p>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
