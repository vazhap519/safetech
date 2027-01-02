<x-filament-panels::page>
    <x-filament::section>
        <div class="ic-head">
            <div><small>INTELLCOM · შიდა კატალოგი</small><h2>სულ {{ number_format($total) }} პროდუქტი</h2>
            <p>სადილერო ფასი მხოლოდ შიდა მოხმარებისთვისაა.</p></div>
            <button type="button" wire:click="clearCatalogFilters">სრული კატალოგი ↗</button>
        </div>
        @if ($checked)
            <p>მომწოდებლის მონაცემები · {{ $checked }} · თბილისი</p>
        @endif
        @unless ($fresh)
            <p class="ic-note" role="alert">მონაცემები მოძველებულია. ფასები და მარაგები გამოჩნდება წარმატებული განახლების შემდეგ.</p>
        @endunless
        <div class="ic-filters">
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
        @include('filament.pages.catalog-styles')
        <p>მოიძებნა {{ $count }} · გვერდი {{ $current }} / {{ $pages }}</p>
        @if (!$count)<p class="ic-note">პროდუქტი ვერ მოიძებნა.</p>@endif
        <div class="ic-grid" wire:loading.class="opacity-50">
            @foreach ($items as $item)
                @php
                    $stock = $warehouse === '' ? $item : $item['stock'][$warehouse];
                    $conflict = \App\Support\Catalog\IntellcomCatalog::stockConflict($item, $locations);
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
                    <small class="ic-tag">{{ collect($item['categories'])->map(fn ($id) => $groups[$id] ?? '#'.$id)->join(' · ') ?: 'კატეგორია უცნობია' }}</small>
                    <div class="ic-location"><span>მომწოდებელი</span><strong>Intellcom</strong></div>
                    <small>{{ $item['brand'] }} · № {{ $item['code'] }}</small>
                    <h3>{{ $item['model'] }}</h3>
                    <p>{{ $item['name'] }}</p>
                    <div class="ic-money">
                        <div><small>ჩემი ფასი</small><b>{{ $fresh && $item['cost'] !== null ? $item['cost'].' ₾' : '—' }}</b></div>
                        <div><small>სავიტრინო ფასი</small><b>{{ ! $fresh ? '—' : ($item['retail'] !== null ? $item['retail'].' ₾' : 'მოთხოვნით') }}</b></div>
                    </div>
                    @if ($fresh && $conflict)
                        <p class="ic-note">საწყობების ჯამი საერთო რაოდენობას არ ემთხვევა.</p>
                    @endif
                    <p>რაოდენობა · @if (! $fresh || $conflict) გადასამოწმებელია
                        @elseif ($item['by_order']) წინასწარი შეკვეთით
                        @elseif ($stock['available']) {{ $stock['qty'] }}
                            @if (! \App\Support\Catalog\IntellcomCatalog::hasFullPack($stock, $item['pack'])) · შეფუთება გადასამოწმებელია @endif
                        @else არ არის
                        @endif
                    </p>
                    @foreach ($locations as $code => $location)
                        @php($local = $item['stock'][$code] ?? null)
                        <div class="ic-location">
                            <span>{{ $location }}</span>
                            <b @class(['ic-qty','available' => $fresh && ! $conflict && ! $item['by_order'] && ($local['available'] ?? false) && \App\Support\Catalog\IntellcomCatalog::hasFullPack($local, $item['pack'])])>
                                @if (! $fresh || ! $local) უცნობია
                                @elseif ($item['by_order']) შეკვეთით
                                @elseif ($local['available']) {{ $local['qty'] }}
                                    @if (! \App\Support\Catalog\IntellcomCatalog::hasFullPack($local, $item['pack'])) · შეფუთება გადასამოწმებელია @endif
                                @else არ არის
                                @endif
                            </b>
                        </div>
                    @endforeach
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
        <p>სავიტრინო ფასი Intellcom-ის საცალო ფასია. SafeTech-ის ფასი ავტომატურად არ იცვლება. „10+“ ნიშნავს მინიმუმ 10-ს. შეკვეთამდე გადაამოწმეთ რაოდენობა.</p>
    </x-filament::section>
</x-filament-panels::page>
