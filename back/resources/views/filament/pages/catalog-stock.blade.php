<x-filament-panels::page>
    @include('filament.pages.catalog-styles')
    <x-filament::section>
        <div class="ic-head">
            <div><small>SAFE TECH · შიდა მარაგი</small>
                <h2>ამოწურულია {{ $depleted }} · დაბალი მარაგი {{ $critical->count() - $depleted }}</h2>
                <p>კრიტიკული მარაგი მოიცავს 5 ან ნაკლებ ერთეულს. უცნობი რაოდენობა ცალკე აღირიცხება.</p>
            </div>
            <button type="button" wire:click="$toggle('criticalOnly')" aria-pressed="{{ $criticalOnly ? 'true' : 'false' }}">{{ $criticalOnly ? 'ყველა აქტიური' : 'მხოლოდ კრიტიკული' }}</button>
        </div>
        <div class="ic-filters">
            <label>დასახელება, SKU ან მომწოდებელი
                <x-filament::input.wrapper><x-filament::input wire:model.live.debounce.400ms="search" maxlength="100" /></x-filament::input.wrapper>
            </label>
            <div><label for="stock-cat">კატეგორია</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="stock-cat" wire:model.live="category">
                        <option value="">ყველა კატეგორია</option>
                        @foreach($categories as $categoryName)
                            @if(filled($categoryName))<option value="{{ $categoryName }}">{{ $categoryName }}</option>@endif
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
        </div>
        <p aria-live="polite">{{ $criticalOnly ? 'კრიტიკული მარაგი' : 'აქტიური პოზიციები' }} · {{ $products->total() }}</p>
        <div class="ic-grid">
            @forelse($products as $product)
                <article wire:key="stock-{{ $product->id }}">
                    <small class="ic-tag">{{ $product->category ?: 'კატეგორია უცნობია' }}</small>
                    <h3>{{ $product->name }}</h3>
                    <small>SKU · {{ $product->sku ?: '—' }}</small>
                    <div class="ic-location"><span>მომწოდებელი</span><b>{{ $product->supplierRelation?->name ?: ($product->supplier ?: '—') }}</b></div>
                    <div class="ic-location"><span>რაოდენობა</span>
                        <x-filament::badge :color="$product->stock_quantity === null ? 'gray' : ($product->stock_quantity <= 0 ? 'danger' : ($product->stock_quantity <= 5 ? 'warning' : 'success'))">{{ $product->stock_quantity ?? 'უცნობია' }}</x-filament::badge>
                    </div>
                    <div class="ic-money">
                        <div><small>ჩემი ფასი</small><b>{{ $product->purchase_price > 0 ? $product->purchase_price.' '.($product->currency ?: 'GEL') : '—' }}</b></div>
                        <div><small>სავიტრინო ფასი</small><b>{{ $product->effectiveSalePrice() > 0 ? number_format($product->effectiveSalePrice(), 2).' ₾' : '—' }}</b></div>
                    </div>
                    <x-filament::button size="sm" color="gray" wire:click="$set('itemId', '{{ $product->id }}')">ფასების ისტორია</x-filament::button>
                </article>
            @empty
                <p>შესაბამისი პოზიციები არ არის.</p>
            @endforelse
        </div>
        {{ $products->links() }}
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">მომწოდებლების ფასების ისტორია</x-slot>
        <label for="stock-history-item">კომპონენტი</label>
        <x-filament::input.wrapper>
            <x-filament::input.select id="stock-history-item" wire:model.live="itemId">
                <option value="">აირჩიეთ კომპონენტი</option>
                @foreach ($items as $item)
                    <option value="{{ $item->id }}">{{ $item->name }}{{ $item->sku ? ' · '.$item->sku : '' }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <p class="my-4 text-sm">იმპორტის დროინდელი თვითღირებულება ლარში. ბოლო 90 დღის მაქსიმუმ 30 ჩანაწერი თითო მომწოდებელზე.</p>
        @php($maxCost = max(1, $history->pluck('points')->flatten(1)->max('cost') ?? 0))
        @forelse ($history as $id => $series)
            <div class="mb-6" wire:key="history-{{ $itemId }}-{{ $id }}">
                <h3 class="mb-2 font-semibold">{{ $series['name'] }}</h3>
                @foreach ($series['points'] as $point)
                    <div class="mb-2">
                        <div class="text-sm">{{ $point['date'] }} · {{ number_format($point['cost'], 2) }} ₾{{ $point['rolled_back'] ? ' · იმპორტი გაუქმებულია' : '' }}</div>
                        <meter class="w-full" min="0" max="{{ $maxCost }}" value="{{ $point['cost'] }}" aria-label="{{ $series['name'] }} {{ $point['date'] }}"></meter>
                    </div>
                @endforeach
            </div>
        @empty
            @if ($itemId)
                <p>ამ კომპონენტზე იმპორტირებული ფასების ისტორია ჯერ არ არის.</p>
            @endif
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
