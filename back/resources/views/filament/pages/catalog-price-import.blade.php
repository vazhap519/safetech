<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">CSV / Excel ფაილი</x-slot>
            <x-slot name="description">ჯერ სრულდება preview და validation. შეცდომიანი ფაილის იმპორტი დაბლოკილია. XLSX-ის პირველი ფურცელი გამოიყენება.</x-slot>

            <div class="space-y-4">
                <input type="file" wire:model="upload" accept=".csv,.txt,.xlsx,.xlsm" class="block w-full rounded-lg border border-gray-300 p-3 dark:border-gray-700" />
                @error('upload') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                <p class="text-sm">ახალ ექსპორტში catalog_only=1 მხოლოდ კატალოგს განაახლებს. თუ ძველ ფაილს ეს სვეტი აკლია, იმპორტმა შეიძლება მომწოდებლის შეთავაზებაც შეცვალოს.</p>
                <div class="flex flex-wrap gap-3">
                    <x-filament::button wire:click="previewImport" wire:loading.attr="disabled" icon="heroicon-o-magnifying-glass">Preview და შემოწმება</x-filament::button>
                    <x-filament::button wire:click="exportCatalogXlsx" color="info" icon="heroicon-o-table-cells">მიმდინარე კატალოგის ექსპორტი (.xlsx)</x-filament::button>
                    <x-filament::button wire:click="downloadTemplate" color="gray" icon="heroicon-o-arrow-down-tray">CSV შაბლონი</x-filament::button>
                    @if ($previewRows && $invalidRows === 0)
                        <x-filament::button wire:click="import" color="success" wire:loading.attr="disabled" icon="heroicon-o-check">{{ $validRows }} სტრიქონის იმპორტი</x-filament::button>
                    @endif
                </div>
            </div>
        </x-filament::section>

        @if ($previewRows)
            <x-filament::section>
                <x-slot name="heading">Preview — სწორი: {{ $validRows }}, შეცდომიანი: {{ $invalidRows }}</x-slot>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b dark:border-gray-700"><th class="p-2">#</th><th class="p-2">კომპონენტი</th><th class="p-2">მომწოდებელი</th><th class="p-2">შესყიდვა</th><th class="p-2">რეჟიმი</th><th class="p-2">ფასნამატი</th><th class="p-2">გაყიდვა</th><th class="p-2">მარაგი</th><th class="p-2">სტატუსი</th></tr></thead>
                        <tbody>
                        @foreach ($previewRows as $row)
                            @php
                                $fields = array_fill_keys($row['columns'] ?? array_keys($row['data']), true);
                                $missing = 'არ არის მითითებული';
                            @endphp
                            <tr class="border-b dark:border-gray-800">
                                <td class="p-2">{{ $row['line'] }}</td><td class="p-2">{{ $row['name'] }}</td><td class="p-2">{{ isset($fields['supplier']) ? ($row['data']['supplier'] ?: '—') : $missing }}</td>
                                <td class="p-2">{{ isset($fields['purchase_price']) ? ($row['data']['purchase_price'] === '' ? '—' : $row['data']['purchase_price']) : $missing }} {{ isset($fields['currency']) ? $row['data']['currency'] : '' }}</td><td class="p-2">{{ in_array(strtolower($row['data']['catalog_only'] ?? '0'), ['1', 'true', 'yes'], true) ? 'მხოლოდ კატალოგი' : (in_array(strtolower($row['data']['offer_only']), ['1', 'true', 'yes'], true) ? 'მხოლოდ შეთავაზება' : 'კატალოგის განახლება') }}{{ in_array(strtolower($row['data']['select_best']), ['1', 'true', 'yes'], true) ? ' · საუკეთესო აირჩევა' : '' }}</td><td class="p-2">{{ isset($fields['markup_percentage']) ? $row['data']['markup_percentage'].'%' : $missing }}</td>
                                <td class="p-2">{{ isset($fields['sale_price']) ? ($row['data']['sale_price'] ?: 'ავტომატური') : $missing }}</td><td class="p-2">{{ isset($fields['stock_quantity']) ? ($row['data']['stock_quantity'] === '' ? '—' : $row['data']['stock_quantity']) : $missing }}</td>
                                <td class="p-2">@if($row['errors']) <span class="text-danger-600">{{ implode('; ', $row['errors']) }}</span> @else <span class="text-success-600">მზადაა</span> @endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif

        <x-filament::section>
            <x-slot name="heading">იმპორტის ისტორია და rollback</x-slot>
            <x-slot name="description">Rollback აღადგენს იმპორტამდე არსებულ ფასს, მომწოდებელს, მარჟასა და მარაგს. უსაფრთხოების მიზნით იმუშავებს მხოლოდ უახლეს აქტიურ იმპორტზე, თუ მონაცემები შემდეგ ხელით არ შეცვლილა.</x-slot>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b dark:border-gray-700"><th class="p-2">თარიღი</th><th class="p-2">ფაილი</th><th class="p-2">სტრიქონები</th><th class="p-2">მომხმარებელი</th><th class="p-2">სტატუსი</th><th class="p-2"></th></tr></thead>
                    <tbody>
                    @forelse ($this->importHistory as $batch)
                        <tr class="border-b dark:border-gray-800">
                            <td class="p-2">{{ $batch->created_at?->format('Y-m-d H:i') }}</td>
                            <td class="p-2">{{ $batch->file_name ?: '—' }}</td>
                            <td class="p-2">{{ $batch->row_count }}</td>
                            <td class="p-2">{{ $batch->importedBy?->name ?: 'სისტემა' }}</td>
                            <td class="p-2">
                                <div>{{ $batch->rolled_back_at ? 'გაუქმებულია' : ($batch->rollback_blocker ? 'Rollback დაბლოკილია' : 'აღდგენა შესაძლებელია') }}</div>
                                <div class="text-xs text-gray-500">{{ data_get($batch->rollback_summary, 'items', 0) }} პოზიცია · {{ data_get($batch->rollback_summary, 'offers', 0) }} შეთავაზება</div>
                                <div class="mt-1 text-xs text-gray-500">
                                    ფასი: ↑ {{ data_get($batch->change_summary, 'price_increased', 0) }} / ↓ {{ data_get($batch->change_summary, 'price_decreased', 0) }}
                                    · მარაგი: ↑ {{ data_get($batch->change_summary, 'stock_increased', 0) }} / ↓ {{ data_get($batch->change_summary, 'stock_decreased', 0) }}
                                </div>
                                @if ($batch->rollback_blocker && ! $batch->rolled_back_at)
                                    <div class="mt-1 text-xs text-danger-600">{{ $batch->rollback_blocker }}</div>
                                @endif
                            </td>
                            <td class="p-2">
                                @if (! $batch->rolled_back_at && ! $batch->rollback_blocker)
                                    <x-filament::button wire:click="rollbackImport({{ $batch->id }})" wire:confirm="აღდგება {{ data_get($batch->rollback_summary, 'items', 0) }} პოზიციის წინა ფასი, მარაგი და მომწოდებლის შეთავაზებები. გაგრძელდეს?" color="danger" size="sm">Rollback</x-filament::button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="p-3 text-gray-500" colspan="6">იმპორტის ისტორია ჯერ არ არის.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
