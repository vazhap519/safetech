<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">CSV / Excel ფაილი</x-slot>
            <x-slot name="description">ჯერ სრულდება preview და validation. შეცდომიანი ფაილის იმპორტი დაბლოკილია. XLSX-ის პირველი ფურცელი გამოიყენება.</x-slot>

            <div class="space-y-4">
                <input type="file" wire:model="upload" accept=".csv,.txt,.xlsx,.xlsm" class="block w-full rounded-lg border border-gray-300 p-3 dark:border-gray-700" />
                @error('upload') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                <div class="flex flex-wrap gap-3">
                    <x-filament::button wire:click="previewImport" wire:loading.attr="disabled" icon="heroicon-o-magnifying-glass">Preview და შემოწმება</x-filament::button>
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
                        <thead><tr class="border-b dark:border-gray-700"><th class="p-2">#</th><th class="p-2">კომპონენტი</th><th class="p-2">მომწოდებელი</th><th class="p-2">შესყიდვა</th><th class="p-2">მარჟა</th><th class="p-2">გაყიდვა</th><th class="p-2">მარაგი</th><th class="p-2">სტატუსი</th></tr></thead>
                        <tbody>
                        @foreach ($previewRows as $row)
                            <tr class="border-b dark:border-gray-800">
                                <td class="p-2">{{ $row['line'] }}</td><td class="p-2">{{ $row['name'] }}</td><td class="p-2">{{ $row['data']['supplier'] ?: '—' }}</td>
                                <td class="p-2">{{ $row['data']['purchase_price'] ?: '—' }} {{ $row['data']['currency'] }}</td><td class="p-2">{{ $row['data']['markup_percentage'] }}%</td>
                                <td class="p-2">{{ $row['data']['sale_price'] ?: 'ავტომატური' }}</td><td class="p-2">{{ $row['data']['stock_quantity'] ?: '—' }}</td>
                                <td class="p-2">@if($row['errors']) <span class="text-danger-600">{{ implode('; ', $row['errors']) }}</span> @else <span class="text-success-600">მზადაა</span> @endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
