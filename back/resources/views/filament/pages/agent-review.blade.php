<x-filament-panels::page>
    @if ($management !== null)
        <x-filament::section heading="გარე გუნდი · 16+4" collapsible>
            @if (isset($management['error']))
                <p role="alert">გარე ანგარიში მიუწვდომელია ან უსაფრთხოების შემოწმება ვერ გაიარა.</p>
            @else
                <p>მხოლოდ წაკითხვა · ანგარიში შედგენილია {{ $management['date'] }}. მონაცემები რეალურ დროში არ ახლდება.</p>
                <p>რეგისტრირებული აგენტები — {{ count($management['agents']) }} · სპეციალიზაციები — {{ $management['skills'] }}</p>
                <p>ანგარიშის შედგენისას ფასიანი AI გამორთული იყო და ოთხივე STOP ნიშანი ჩართული იყო.</p>
                @if ($management['orphans'] > 0)
                    <p role="alert">რეესტრის აგენტთან დაუკავშირებელი დავალებები — {{ $management['orphans'] }}. ისინი ქვემოთ მოცემულ სიაში არ შედის.</p>
                @endif
                @if ($management['metrics'] !== null)
                    <details class="py-2">
                        <summary class="cursor-pointer font-semibold">გარე გუნდის AI ხარჯები · USD</summary>
                        <p>რეზერვების აღრიცხვა შეიძლება მოიცავდეს უკვე დაფიქსირებულ ხარჯს. ეს თანხები ერთმანეთს არ ემატება.</p>
                        @foreach (['daily' => 'ანგარიშის დღე', 'monthly' => 'ანგარიშის თვე'] as $period => $title)
                            <p><strong>{{ $title }}</strong> · ხარჯი {{ number_format($management['metrics'][$period]['usage'], 6) }}
                                @if ($management['metrics'][$period]['exposure'] !== null)
                                    · რეზერვების რეესტრი {{ number_format($management['metrics'][$period]['exposure'], 6) }}
                                @endif
                            </p>
                        @endforeach
                        @if ($management['metrics']['unresolved'] === null)
                            <p>რეზერვების მონაცემები მიუწვდომელია.</p>
                        @else
                            <p>დაუხურავი რეზერვები — {{ $management['metrics']['unresolved'] }}</p>
                        @endif
                    </details>
                @endif
                @if ($management['owners'] !== null)
                    <details x-data="{ query: '' }" class="py-2">
                        <summary class="cursor-pointer font-semibold">სპეციალიზაციები და პასუხისმგებელი აგენტები</summary>
                        <label>ძიება სპეციალიზაციით ან აგენტით
                            <x-filament::input.wrapper>
                                <x-filament::input type="search" x-model="query" />
                            </x-filament::input.wrapper>
                        </label>
                        <ul style="max-height:20rem;overflow:auto">
                            @foreach ($management['owners'] as $skill => $owner)
                                <li x-show="$el.textContent.toLowerCase().includes(query.trim().toLowerCase())">{{ $skill }} → {{ $owner }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
                @foreach (['ხელმძღვანელები' => true, 'სპეციალისტები' => false] as $label => $lead)
                    <h3 class="font-semibold mt-4">{{ $label }}</h3>
                    @foreach ($management['agents'] as $name => $counts)
                        @if (in_array($name, $management['leads'], true) === $lead)
                            <div class="border-t py-2">
                                <strong>{{ $name }}</strong>
                                @if ($lead && $management['unread'] !== null)
                                    <span> · წაუკითხავი შიდა შეტყობინებები — {{ $management['unread'][$name] }}</span>
                                @endif
                                @forelse ($counts as $status => $count)
                                    <span> · {{ $status }} — {{ $count }}</span>
                                @empty
                                    <span> · დავალებები არ არის</span>
                                @endforelse
                            </div>
                        @endif
                    @endforeach
                @endforeach
            @endif
        </x-filament::section>
    @endif
    <x-filament::section heading="AI აგენტები · {{ count($roles) }} როლი">
        @if($failures || $overdue)
            <p role="alert" class="font-semibold">ბოლო 24 საათში წარუმატებელი გაშვებები — {{ $failures }}. ვადაგადაცილებული დავალებები — {{ $overdue }}.</p>
        @endif
        <p>დღეს აღრიცხული ტოკენები — შემავალი {{ $usage->inputs ?? 0 }}, გამომავალი {{ $usage->outputs ?? 0 }}. დასამტკიცებელი პროექტები — {{ $pending }}.</p>
        <p>დღის სავარაუდო ხარჯი ცნობილი ტარიფებით — {{ $usage->estimated === null ? 'უცნობია' : '$'.number_format($usage->estimated, 8) }}. ხარჯის გარეშე აღრიცხული მოთხოვნები — {{ $usage->unknown }}.</p>
        <p>ლოკალური ანგარიში გარე მოთხოვნას არ აგზავნის. AI პროექტისთვის მოდელს გადაეცემა მხოლოდ რიცხვითი მაჩვენებლები, მათ შორის არჩეული როლის ფინანსური მონაცემები.</p>
        <div class="grid gap-4 my-4 md:grid-cols-3">
            <label>აგენტი
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="role">
                        @foreach($roles as $name)
                            <option value="{{ $name }}">{{ \App\Application\Ai\AgentDesk::LABELS[$name] }} · {{ ucfirst($name) }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label>AI პასუხის ენა
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model="locale">
                        <option value="ka">ქართული</option>
                        <option value="en">English</option>
                        <option value="ru">Русский</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label>პერიოდი
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model="days">
                        <option value="1">24 საათი</option>
                        <option value="7">7 დღე</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @if($role === 'technical')
                <label>შენახული გეგმის ID (არასავალდებულო)
                    <x-filament::input.wrapper><x-filament::input type="number" min="1" wire:model.blur="planId"/></x-filament::input.wrapper>
                </label>
                @error('planId')<p role="alert">{{ $message }}</p>@enderror
            @endif
            @if(($role === 'technical' && !$planId) || in_array($role, ['quotation','competitor'], true))
                <label>{{ $role === 'technical' ? 'კამერების რაოდენობა (1–256)' : 'პაკეტის ID' }}
                    <x-filament::input.wrapper>
                        <x-filament::input type="number" min="1" wire:model.blur="selection"/>
                    </x-filament::input.wrapper>
                </label>
            @endif
        </div>
        @if($role === 'competitor')
            <div class="space-y-3 my-4">
                <p>შეიყვანეთ შედარებადი კომპლექტის საჯარო ფასი. წყარო ინახება მხოლოდ ჟურნალში. სისტემა მისამართს არ ხსნის.</p>
                <label>წყარო (HTTPS, პარამეტრების გარეშე)
                    <x-filament::input.wrapper><x-filament::input type="url" wire:model="source"/></x-filament::input.wrapper>
                </label>
                <label>ფასი ლარში
                    <x-filament::input.wrapper><x-filament::input type="number" step="0.01" min="0.01" wire:model="price"/></x-filament::input.wrapper>
                </label>
                <label><input type="checkbox" wire:model="promotion"> აქცია</label>
                <x-filament::button color="gray" wire:click="recordObservation" wire:loading.attr="disabled">ფასის აღრიცხვა</x-filament::button>
                <h3>ბოლო 20 ჩანაწერი · პაკეტი #{{ $selection }}</h3>
                @foreach($history as $entry)
                    <p class="break-all">{{ $entry->created_at }} · {{ $entry->price_gel }} ₾ {{ $entry->promotion ? '· აქცია' : '' }} · {{ $entry->source }}</p>
                @endforeach
            </div>
        @endif
        @foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
        <x-filament::button wire:click="generate(false)" wire:loading.attr="disabled">ლოკალური ანგარიში</x-filament::button>
        @if($enabled)
            <x-filament::button wire:click="generate(true)" wire:confirm="გავაგზავნო მონაცემები მოდელთან? მოთხოვნა შეიძლება ფასიანი იყოს." wire:loading.attr="disabled">AI პროექტი · ლიმიტი {{ $limit }} დღეში</x-filament::button>
        @else
            <p>გარე AI გამორთულია. საჭიროა API გასაღები და დადებითი AI_DESK_DAILY_REQUESTS.</p>
        @endif
    </x-filament::section>
    @if($role === 'management')
        <x-filament::section heading="ოცივე აგენტის ლოკალური შემოწმება">
            <p>შეიქმნება {{ count($roles) }} ანგარიში არჩეული პერიოდისთვის. კამერების რაოდენობა ხელით შეიყვანეთ. ფასი და შედარება დაეყრდნობა არჩეულ პაკეტს. მოდელთან მოთხოვნა არ გაიგზავნება.</p>
            <div class="grid gap-3 my-4 md:grid-cols-2">
                <label>პაკეტის ID
                    <x-filament::input.wrapper><x-filament::input type="number" min="1" wire:model="packageId"/></x-filament::input.wrapper>
                </label>
                <label>კამერების რაოდენობა
                    <x-filament::input.wrapper><x-filament::input type="number" min="1" max="256" wire:model="cameraCount"/></x-filament::input.wrapper>
                </label>
            </div>
            <x-filament::button wire:click="coordinate" wire:loading.attr="disabled">ოცივე ანგარიშის შექმნა</x-filament::button>
        </x-filament::section>
    @endif
    @if($tasks)
        <x-filament::section heading="CRM · ღია დავალებები">
            @if(count($candidates))
                <h3 class="font-semibold">მოთხოვნები ღია დავალების გარეშე · პირველი 10 ქულის მიხედვით</h3>
                <div class="flex flex-wrap gap-2 my-3">
                    @foreach($candidates as $candidate)
                        <x-filament::button color="gray" wire:click="prepare({{ $candidate->id }})">
                            #{{ $candidate->id }} · {{ $candidate->lead_score ?? '—' }} ქულა · {{ $candidate->created_at->format('d.m.Y') }}
                        </x-filament::button>
                    @endforeach
                </div>
            @endif
            <p>დავალება იქმნება არსებული მოთხოვნისთვის. შეტყობინება არ იგზავნება.</p>
            <div class="grid gap-3 my-4 md:grid-cols-2">
                <label>მოთხოვნის ID
                    <x-filament::input.wrapper><x-filament::input type="number" min="1" wire:model="lead"/></x-filament::input.wrapper>
                </label>
                <label>პასუხისმგებელი
                    <x-filament::input.wrapper><x-filament::input.select wire:model="member">
                        <option value="">აირჩიეთ თანამშრომელი</option>
                        @foreach($members as $person)
                            <option value="{{ $person->id }}">{{ $person->first_name }} {{ $person->last_name }}</option>
                        @endforeach
                    </x-filament::input.select></x-filament::input.wrapper>
                </label>
                @php($labels = ['followup'=>'დაკავშირება', 'warranty'=>'გარანტია', 'repair'=>'შეკეთება', 'escalation'=>'სპეციალისტთან გადამისამართება'])
                <label>ტიპი
                    <x-filament::input.wrapper><x-filament::input.select wire:model="kind">
                        @foreach($labels as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </x-filament::input.select></x-filament::input.wrapper>
                </label>
                <label>ვადა საათებში
                    <x-filament::input.wrapper><x-filament::input type="number" min="1" max="720" wire:model="hours"/></x-filament::input.wrapper>
                </label>
            </div>
            <x-filament::button wire:click="assign" wire:loading.attr="disabled">დავალების შექმნა</x-filament::button>
            @foreach($tasks as $task)
                <div class="my-3" wire:key="followup-{{ $task->id }}">
                    <a class="underline" href="{{ \App\Filament\Resources\ContactLeadResource::getUrl('edit', ['record'=>$task->contact_lead_id]) }}">#{{ $task->contact_lead_id }}</a>
                    · {{ $labels[$task->kind] }} · {{ $task->first_name ?? 'პასუხისმგებელი უცნობია' }} {{ $task->last_name }}
                    · {{ $task->due_at }} {{ $task->due_at < now()->toDateTimeString() ? 'ვადაგადაცილებულია' : '' }}
                    <x-filament::button color="gray" wire:click="complete({{ $task->id }})" wire:confirm="დავხურო დავალება?">დასრულება</x-filament::button>
                </div>
            @endforeach
            {{ $tasks->links() }}
        </x-filament::section>
    @endif
    <x-filament::section heading="დავალებების ჟურნალი">
        <label><input type="checkbox" wire:model.live="roleOnly"> მხოლოდ არჩეული როლი</label>
        <label><input type="checkbox" wire:model.live="pendingOnly"> მხოლოდ დასამტკიცებელი</label>
        <p>დამტკიცება მხოლოდ განხილვის შედეგს აფიქსირებს. შეთავაზება არ იგზავნება და ფასი არ იცვლება.</p>
        @forelse($runs as $run)
            <article wire:key="agent-run-{{ $run->id }}" class="border-t py-4 space-y-2">
                <h3 class="font-semibold">#{{ $run->id }} · {{ ucfirst($run->agent) }} · {{ $run->status }} · {{ $run->created_at }}</h3>
                @if($run->error_code)<p role="alert">შეცდომა — {{ $run->error_code }}</p>@endif
                @if($run->model)<p>{{ $run->model }} · ტოკენები {{ $run->input_tokens ?? '—' }} / {{ $run->output_tokens ?? '—' }} · {{ $run->estimated_usd === null ? 'ხარჯი უცნობია' : '$'.number_format($run->estimated_usd, 8) }}</p>@endif
                <dl class="grid gap-2 md:grid-cols-3">
                    @foreach(json_decode($run->facts ?? '{}', true) as $key => $value)
                        <div><dt>{{ str_replace('_', ' ', $key) }}</dt><dd class="font-semibold">{{ $value ?? 'უცნობია' }}</dd></div>
                    @endforeach
                </dl>
                <p class="whitespace-pre-wrap">{{ $run->draft }}</p>
                @if($run->status === 'pending')
                    <x-filament::button wire:click="decide({{ $run->id }},true)" wire:loading.attr="disabled">დამტკიცება</x-filament::button>
                    <x-filament::button color="gray" wire:click="decide({{ $run->id }},false)" wire:loading.attr="disabled">უარყოფა</x-filament::button>
                @endif
            </article>
        @empty
            <p>ჩანაწერები არ არის.</p>
        @endforelse
        {{ $runs->links() }}
    </x-filament::section>
</x-filament-panels::page>
