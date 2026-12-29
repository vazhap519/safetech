<x-filament-panels::page>
    <x-filament::section>
        <p>მხოლოდ შიდა მოხმარებისთვის. პარტნიორის ფასი კლიენტთან არ იგზავნება. საიტის ფასები უცვლელია.</p>
        @if ($checked)
            <p>მომწოდებლის მონაცემები · {{ $checked }} · თბილისი</p>
        @endif
        @unless ($fresh)
            <p role="alert">აქტუალური მონაცემები არ არის. ფასები და რაოდენობები დამალულია.</p>
        @endunless
        <div class="my-4 grid gap-3 md:grid-cols-2">
            <label>კოდი, ბრენდი, მოდელი ან დასახელება
                <x-filament::input.wrapper><x-filament::input wire:model.live.debounce.500ms="search" maxlength="100" /></x-filament::input.wrapper>
            </label>
            <label>საწყობი
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="warehouse">
                        <option value="">ყველა საწყობი</option>
                        @foreach ($locations as $code => $name)
                            <option value="{{ $code }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label>კატეგორია
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="category">
                        <option value="">ყველა კატეგორია</option>
                        @foreach ($groups as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label><input type="checkbox" wire:model.live="onlyAvailable"> მხოლოდ ხელმისაწვდომი</label>
        </div>
        <style>
            .ic-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:16px;margin:16px 0;align-items:start}
            .ic-grid article,.ic-nav button{border:1px solid #8299af55;border-radius:16px;padding:16px;overflow-wrap:anywhere}
            .ic-grid figure{height:165px;background:white;color:#526377;display:grid;place-items:center;border-radius:12px;border:1px solid #8299af33;margin-bottom:12px}
            .ic-grid img{max-width:95%;max-height:152px;object-fit:contain}
            .ic-grid h3{font-weight:700;font-size:16px;margin:5px 0}
            .ic-grid p,.ic-grid small,.ic-grid dl{font-size:13px;line-height:1.6}
            .ic-grid .ic-money{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:14px 0}
            .ic-money div{padding:10px;background:#8299af1a;border-radius:10px}
            .ic-money div:last-child,.ic-nav button[aria-current]{background:#007da322}
            .ic-money b{display:block;font-size:16px;font-variant-numeric:tabular-nums}
            .ic-grid summary{cursor:pointer;font-weight:600;padding:10px 0}
            .ic-grid dt{font-weight:bold;margin-top:8px}
            .ic-nav{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin:12px 0}
            .ic-nav button{min-width:40px;padding:8px;border-radius:10px;cursor:pointer}
            .ic-nav button:hover{border-color:#079dc3}
        </style>
        <p>მოიძებნა {{ $count }} · გვერდი {{ $current }} / {{ $pages }}</p>
        <div class="ic-grid" wire:loading.class="opacity-50">
            @foreach ($items as $item)
                @php
                    $stock = $warehouse === '' ? $item : $item['stock'][$warehouse];
                    $thumb = app(\App\Support\Catalog\IntellcomCatalog::class)->thumbnail($item);
                @endphp
                <article wire:key="intellcom-{{ $item['code'] }}">
                    <figure>
                        @if ($thumb)
                            <img src="{{ $thumb }}" loading="lazy" alt="{{ $item['brand'] }} {{ $item['model'] }}">
                        @else
                            <small>ფოტო ჯერ არ არის ხელმისაწვდომი</small>
                        @endif
                    </figure>
                    <small>{{ $item['brand'] }} · № {{ $item['code'] }}</small>
                    <h3>{{ $item['model'] }}</h3>
                    <p>{{ $item['name'] }}</p>
                    <div class="ic-money">
                        <div><small>ჩემი ფასი</small><b>{{ $fresh && $item['cost'] !== null ? $item['cost'].' ₾' : '—' }}</b></div>
                        <div><small>სავიტრინო ფასი</small><b>{{ ! $fresh ? '—' : ($item['retail'] !== null ? $item['retail'].' ₾' : 'მოთხოვნით') }}</b></div>
                    </div>
                    <p>მარაგი · @if (! $fresh) გადასამოწმებელია
                        @elseif ($item['by_order']) წინასწარი შეკვეთით
                        @elseif ($stock['available']) {{ $stock['qty'] }}
                        @else არ არის
                        @endif
                    </p>
                    <details>
                        <summary>აღწერა და მახასიათებლები</summary>
                        <p style="white-space:pre-line">{{ ($item['description'] ?? '') ?: 'დამატებითი აღწერა არ არის მოწოდებული.' }}</p>
                        <dl>
                            @foreach ($item['features'] ?? [] as [$title, $value])
                                <dt>{{ $title }}</dt><dd>{{ $value }}</dd>
                            @endforeach
                            <dt>შეკვეთის ჯერადობა</dt><dd>{{ $item['pack'] }}</dd>
                            <dt>მომწოდებლის გარანტია (დღე)</dt><dd>{{ $item['warranty_days'] ?: '—' }}</dd>
                        </dl>
                    </details>
                </article>
            @endforeach
        </div>
        @if ($pages > 1)
            <nav class="ic-nav" aria-label="კატალოგის გვერდები">
                @foreach (array_unique(array_merge([1], range(max(1, $current - 2), min($pages, $current + 2)), [$pages])) as $n)
                    @if (($n === $current - 2 && $n > 2) || ($n === $pages && $n > $current + 3)) … @endif
                    <button type="button" wire:click="$set('pageNumber', {{ $n }})" @if ($current === $n) aria-current="page" @endif>{{ $n }}</button>
                @endforeach
            </nav>
        @endif
        <p>სავიტრინო ფასი Intellcom-ის საცალო ფასია. „10+“ ნიშნავს მინიმუმ 10-ს. შეკვეთამდე გადაამოწმეთ რაოდენობა.</p>
    </x-filament::section>
</x-filament-panels::page>
