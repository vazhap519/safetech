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
            <x-slot name="heading">SMTP და დომენის DNS დიაგნოსტიკა ({{ $dns['domain'] }})</x-slot>
            <x-slot name="description">ამოწმებს გამავალ SMTP კონფიგურაციას, MX, SPF და _dmarc ჩანაწერებს Inbox Deliverability-სთვის.</x-slot>

            <div class="space-y-4">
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
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium">DNS ჩანაწერები (<code class="font-mono">{{ $dns['domain'] }}</code>)</span>
                            <x-filament::button wire:click="refreshDiagnostics" color="gray" size="sm" icon="heroicon-o-arrow-path">
                                DNS-ის ხელახლა შემოწმება
                            </x-filament::button>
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

                                <p class="text-gray-500">
                                    DKIM დამოკიდებულია არჩეული პროვაიდერის სელექტორზე (<code class="font-mono">selector._domainkey.{{ $dns['domain'] }}</code>) — დაამატეთ Cloudflare DNS-ში SMTP პროვაიდერის ინსტრუქციით.
                                </p>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="rounded-lg border border-dashed border-gray-300 p-4 text-xs dark:border-gray-700">
                    <div class="font-semibold text-gray-700 dark:text-gray-200">სწრაფი დაყენების შაბლონები (.env + Cloudflare DNS)</div>
                    <p class="mt-1 text-gray-500">
                        რეკომენდებული DMARC TXT (<code class="font-mono">_dmarc</code>): <code class="select-all rounded bg-gray-100 px-1.5 py-0.5 dark:bg-gray-800">{{ $diagnostics['dmarc_recommended'] }}</code>
                    </p>
                    <div class="mt-3 grid gap-3 lg:grid-cols-3">
                        @foreach ($diagnostics['providers'] as $provider)
                            <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900">
                                <div class="font-semibold">{{ $provider['name'] }}</div>
                                <p class="mt-0.5 text-gray-500">{{ $provider['note'] }}</p>
                                <pre class="mt-2 overflow-x-auto rounded bg-gray-900 p-2 text-[11px] text-gray-100">{{ $provider['env'] }}</pre>
                                <div class="mt-2">
                                    <span class="font-semibold">SPF:</span>
                                    <code class="block break-all rounded bg-gray-100 p-1 text-[11px] dark:bg-gray-800">{{ $provider['spf'] }}</code>
                                </div>
                                <div class="mt-1 text-gray-500"><strong>DKIM:</strong> {{ $provider['dkim'] }}</div>
                            </div>
                        @endforeach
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
