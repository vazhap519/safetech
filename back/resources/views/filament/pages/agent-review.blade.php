<x-filament-panels::page>
    <x-filament::section heading="ახალი ანალიზი">
        <p>დღეს აღრიცხული ტოკენები — შემავალი {{ $usage->inputs ?? 0 }}, გამომავალი {{ $usage->outputs ?? 0 }}. დასამტკიცებელი პროექტები — {{ $pending }}.</p>
        <p>ლოკალური ანგარიში გარე მოთხოვნას არ აგზავნის. AI პროექტისთვის მოდელს გადაეცემა მხოლოდ რიცხვითი მაჩვენებლები, მათ შორის არჩეული როლის ფინანსური მონაცემები.</p>
        <div class="grid gap-4 my-4 md:grid-cols-3">
            <label>აგენტი
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="role">
                        @foreach($roles as $name)
                            <option value="{{ $name }}">{{ ucfirst($name) }}</option>
                        @endforeach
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
            @if(in_array($role, ['technical','quotation','competitor'], true))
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
    <x-filament::section heading="დავალებების ჟურნალი">
        <label><input type="checkbox" wire:model.live="pendingOnly"> მხოლოდ დასამტკიცებელი</label>
        <p>დამტკიცება მხოლოდ განხილვის შედეგს აფიქსირებს. შეთავაზება არ იგზავნება და ფასი არ იცვლება.</p>
        @forelse($runs as $run)
            <article wire:key="agent-run-{{ $run->id }}" class="border-t py-4 space-y-2">
                <h3 class="font-semibold">#{{ $run->id }} · {{ ucfirst($run->agent) }} · {{ $run->status }} · {{ $run->created_at }}</h3>
                @if($run->error_code)<p role="alert">შეცდომა — {{ $run->error_code }}</p>@endif
                @if($run->model)<p>{{ $run->model }} · ტოკენები {{ $run->input_tokens ?? '—' }} / {{ $run->output_tokens ?? '—' }}</p>@endif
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
