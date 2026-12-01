<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">კრიტიკული მარაგი</x-slot>
        <p class="mb-4">ამოწურულია {{ $depleted }} · დაბალი მარაგი (0-ზე მეტი და 5-მდე) {{ $critical->count() - $depleted }}</p>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead><tr><th class="p-2">კომპონენტი</th><th class="p-2">SKU</th><th class="p-2">მარაგი</th></tr></thead>
                <tbody>
                    @forelse ($critical as $item)
                        <tr wire:key="stock-{{ $item->id }}">
                            <td class="p-2">{{ $item->name }}</td>
                            <td class="p-2">{{ $item->sku ?: '—' }}</td>
                            <td class="p-2"><x-filament::badge :color="(float) $item->stock_quantity <= 0 ? 'danger' : 'warning'">{{ $item->stock_quantity }}</x-filament::badge></td>
                        </tr>
                    @empty
                        <tr><td class="p-2" colspan="3">კრიტიკული მარაგის პოზიციები არ არის.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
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
