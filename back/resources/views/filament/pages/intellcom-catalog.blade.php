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
        <p>მოიძებნა {{ $count }}. @if ($count > 50) ჩანს პირველი 50. დააზუსტეთ ძიება. @endif</p>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr>
                    @foreach (['კოდი და მოდელი','საცალო ₾','შიდა პარტნიორის ₾','მარაგი','ჯერადობა','გარანტია (დღე)'] as $column)
                        <th scope="col" class="p-2">{{ $column }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach ($items as $item)
                        @php($stock = $warehouse === '' ? $item : $item['stock'][$warehouse])
                        <tr wire:key="intellcom-{{ $item['code'] }}">
                            <td class="p-2">{{ $item['code'] }} · {{ $item['brand'] }} {{ $item['model'] }}<br>{{ $item['name'] }}</td>
                            <td class="p-2">{{ $fresh ? ($item['retail'] ?? 'მოთხოვნით') : '—' }}</td>
                            <td class="p-2">{{ $fresh ? ($item['cost'] ?? '—') : '—' }}</td>
                            <td class="p-2">
                                @if (! $fresh) გადასამოწმებელია
                                @elseif ($item['by_order']) წინასწარი შეკვეთით
                                @elseif ($stock['available']) {{ $stock['qty'] }}
                                @else არ არის
                                @endif
                            </td>
                            <td class="p-2">{{ $item['pack'] }}</td>
                            <td class="p-2">{{ $item['warranty_days'] ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p>„10+“ ნიშნავს მინიმუმ 10-ს. შეკვეთამდე გადაამოწმეთ საჭირო რაოდენობა. მარაგის ნახვა რეზერვს არ ქმნის.</p>
    </x-filament::section>
</x-filament-panels::page>
