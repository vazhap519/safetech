<x-filament-panels::page>
    <style>
        .cctv-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem}
        .cctv-field{display:grid;gap:.35rem;font-size:.85rem}
        .cctv-field input,.cctv-field select{width:100%;padding:.62rem .7rem;border:1px solid #94a3b866;border-radius:.55rem;background:transparent;color:inherit}
        .cctv-field select option{color:#111827}
        .cctv-card{border:1px solid #94a3b844;padding:1.25rem;border-radius:1rem;margin-bottom:1rem}
        .cctv-metric{border-radius:.75rem;border:1px solid #94a3b844;padding:1rem}
        .cctv-metric strong{display:block;font-size:1.25rem;margin-top:.35rem;color:#f59e0b}
        .cctv-button{border:1px solid #f59e0b;border-radius:.6rem;padding:.5rem .9rem;color:#f59e0b;font-size:.85rem;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:.35rem}
        .cctv-button:hover{background:#f59e0b1a}
        .cctv-preset{border:1px solid #94a3b866;border-radius:.55rem;padding:.38rem .72rem;font-size:.8rem;font-weight:600;cursor:pointer}
        .cctv-preset.active{border-color:#f59e0b;background:#f59e0b22;color:#f59e0b}
        .cctv-note{font-size:.84rem;line-height:1.55;color:#64748b}.dark .cctv-note{color:#94a3b8}
        .cctv-ups-box{border:1px solid #f59e0b66;background:#f59e0b12;border-radius:.85rem;padding:1rem 1.15rem;margin-top:1rem}
        .cctv-badge{display:inline-flex;align-items:center;border-radius:999px;padding:.18rem .6rem;font-size:.74rem;font-weight:700}
        .cctv-badge-pass{background:#22c55e22;color:#16a34a}.dark .cctv-badge-pass{color:#4ade80}
        .cctv-badge-warn{background:#f59e0b22;color:#d97706}.dark .cctv-badge-warn{color:#fbbf24}
        .cctv-badge-fail{background:#ef444422;color:#dc2626}.dark .cctv-badge-fail{color:#f87171}
        .cctv-badge-opt{background:#3b82f622;color:#2563eb}.dark .cctv-badge-opt{color:#60a5fa}
        .cctv-table{width:100%;border-collapse:collapse;font-size:.86rem}
        .cctv-table th,.cctv-table td{padding:.6rem .65rem;border-bottom:1px solid #94a3b833;text-align:left;vertical-align:top}
        .cctv-links{display:flex;flex-wrap:wrap;gap:.4rem}
        .cctv-link{border:1px solid #38bdf866;border-radius:.45rem;padding:.2rem .55rem;font-size:.76rem;font-weight:600;color:#0284c7;text-decoration:none;white-space:nowrap}
        .dark .cctv-link{color:#38bdf8}
        .cctv-link:hover{background:#38bdf818}
    </style>

    @php($r = $this->engineeringResult())
    @php($compat = $this->compatibilityResult($r))
    @php($storagePlan = $r['storage_plan'] ?? [])
    @php($upsRec = $r['ups_recommendation'] ?? [])

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <p class="cctv-note max-w-4xl">
            აირჩიეთ სისტემის ტიპი (<strong>IP/PoE → NVR</strong> ან <strong>ანალოგური → DVR/XVR</strong>), კამერების რაოდენობა, არქივის დღეები, RAID და სასურველი UPS ავტონომიის საათები.
            სისტემა ზუსტად დათვლის HDD/UPS კრიტერიუმებს, ჩაატარებს თავსებადობის ტესტებს და გაჩვენებთ მხოლოდ თავსებად მოწყობილობებს + NeoTech და Intellcom მომწოდებლის ბმულებს.
        </p>
        <a class="cctv-button" href="{{ $this->quoteEngineUrl() }}">Quote Engine-ში შეთავაზების შექმნა ↗</a>
    </div>

    <section class="cctv-card">
        <h2 class="text-lg font-bold mb-4">1. სისტემის არქიტექტურა, ჩაწერა და RAID</h2>
        <div class="cctv-grid">
            <label class="cctv-field">
                <span>სისტემის ტექნოლოგია</span>
                <select wire:model.live="settings.system_type">
                    <option value="ip">IP / PoE (მხოლოდ IP კამერები + NVR)</option>
                    <option value="analog">ანალოგური HD-TVI/AHD (მხოლოდ Analog + DVR/XVR)</option>
                </select>
            </label>
            <label class="cctv-field">
                <span>RAID რეჟიმი</span>
                <select wire:model.live="settings.raid">
                    <option value="none">RAID-ის გარეშე (სტანდარტული)</option>
                    <option value="raid1">RAID 1 (სარკე — 2×HDD)</option>
                    <option value="raid5">RAID 5 (პარიტეტი — ≥3×HDD)</option>
                </select>
            </label>
            <label class="cctv-field">
                <span>ერთი დისკის მაქს. ზომა (TB)</span>
                <select wire:model.live="settings.max_hdd_tb">
                    @foreach ([4, 6, 8, 10, 12, 16] as $tb)
                        <option value="{{ $tb }}">{{ $tb }} TB</option>
                    @endforeach
                </select>
            </label>
            @foreach ([
                'days' => ['ჩაწერის დღეები', 1, 365, 1],
                'reserve_percent' => ['საცავის რეზერვი (%)', 0, 100, 1],
                'disk_usable_percent' => ['დისკის გამოსაყენებელი წილი (%)', 1, 100, 1],
            ] as $key => $field)
                <label class="cctv-field"><span>{{ $field[0] }}</span><input type="number" min="{{ $field[1] }}" max="{{ $field[2] }}" step="{{ $field[3] }}" wire:model.live.debounce.400ms="settings.{{ $key }}"></label>
            @endforeach
        </div>
    </section>

    @foreach ($groups as $i => $group)
        <section wire:key="camera-group-{{ $i }}" class="cctv-card">
            <div class="flex items-center justify-between gap-3 mb-4">
                <h2 class="text-lg font-bold">2. კამერის ჯგუფი №{{ $i + 1 }} ({{ ($settings['system_type'] ?? 'ip') === 'analog' ? 'ანალოგური' : 'IP / PoE' }})</h2>
                <button type="button" class="cctv-button" wire:click="removeGroup({{ $i }})" @disabled(count($groups) === 1)>წაშლა</button>
            </div>
            <div class="cctv-grid">
                <label class="cctv-field">
                    <span>კამერის გარჩევადობა (MP)</span>
                    <select wire:model.live="groups.{{ $i }}.megapixels">
                        @foreach (range(2, 12, 2) as $megapixels)
                            <option value="{{ $megapixels }}">{{ $megapixels }} MP</option>
                        @endforeach
                    </select>
                </label>
                @foreach ([
                    'count' => ['კამერების რაოდენობა', 0, 256, 1],
                    'fps' => ['კადრი წამში (FPS)', 1, 60, 1],
                    'bitrate_mbps' => ['ვიდეო ბიტრეიტი / კამერა (Mbps; 0 = ავტო)', 0, 128, 0.1],
                    'audio_mbps' => ['აუდიო / კამერა (Mbps)', 0, 1, 0.01],
                    'camera_watts' => ['ერთი კამერის მოხმარება (W)', 0, 120, 0.1],
                    'voltage' => ['კვების ძაბვა (V DC)', 5, 60, 1],
                ] as $key => $field)
                    <label class="cctv-field"><span>{{ $field[0] }}</span><input type="number" min="{{ $field[1] }}" max="{{ $field[2] }}" step="{{ $field[3] }}" wire:model.live.debounce.400ms="groups.{{ $i }}.{{ $key }}"></label>
                @endforeach
                <label class="cctv-field"><span>შეკუმშვა</span><select wire:model.live="groups.{{ $i }}.codec"><option value="h264">H.264</option><option value="h265">H.265</option><option value="h265plus">H.265+ (მიახლოებითი)</option></select></label>
                <label class="cctv-field"><span>კვება</span><select wire:model.live="groups.{{ $i }}.power_type"><option value="poe">PoE</option><option value="dc">ცალკე 12V/24V DC ადაპტერი</option></select></label>
                <label class="cctv-field"><span>ჩაწერის ტიპი</span><select wire:model.live="groups.{{ $i }}.mode"><option value="continuous">24/7 უწყვეტი</option><option value="schedule">გრაფიკით</option><option value="motion">მოძრაობით</option></select></label>
                @if (($group['mode'] ?? 'continuous') !== 'continuous')
                    <label class="cctv-field"><span>გრაფიკი (სთ/დღე)</span><input type="number" min="0" max="24" step=".5" wire:model.live.debounce.400ms="groups.{{ $i }}.hours_per_day"></label>
                @endif
                @if (($group['mode'] ?? '') === 'motion')
                    <label class="cctv-field"><span>მოძრაობით რეალური ჩაწერა (%)</span><input type="number" min="0" max="100" step="1" wire:model.live.debounce.400ms="groups.{{ $i }}.motion_percent"></label>
                @endif
            </div>
        </section>
    @endforeach
    <button type="button" class="cctv-button mb-6" wire:click="addGroup">+ განსხვავებული კამერის ჯგუფი</button>

    <section class="cctv-card">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h2 class="text-lg font-bold">3. UPS, ავტონომიური მუშაობა და ენერგია</h2>
            <div class="flex flex-wrap items-center gap-2">
                <span class="cctv-note">სწრაფი არჩევა:</span>
                @foreach ([0.5 => '30 წთ', 1 => '1 სთ', 2 => '2 სთ', 4 => '4 სთ', 8 => '8 სთ', 12 => '12 სთ'] as $preset => $label)
                    <button
                        type="button"
                        wire:click="setRuntimePreset({{ $preset }})"
                        class="cctv-preset {{ abs((float) ($settings['runtime_hours'] ?? 0) - $preset) < 0.01 ? 'active' : '' }}"
                    >{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <div class="cctv-grid">
            @foreach ([
                'runtime_hours' => ['სასურველი ავტონომია (სთ)', 0, 72, .5],
                'nvr_watts' => ['NVR/DVR + HDD (W)', 0, 1000, .1],
                'switch_watts' => ['PoE სვიჩის საკუთარი მოხმარება (W)', 0, 1000, .1],
                'other_watts' => ['როუტერი/მონიტორი/სხვა (W)', 0, 3000, .1],
                'poe_efficiency_percent' => ['PoE ბლოკის ეფექტიანობა (%)', 50, 100, 1],
                'dc_psu_efficiency_percent' => ['12V DC ბლოკის ეფექტიანობა (%)', 60, 100, 1],
                'headroom_percent' => ['სიმძლავრის რეზერვი (%)', 0, 100, 1],
                'ups_power_factor' => ['UPS PF (გამომავალი W/VA)', .4, 1, .01],
                'battery_voltage' => ['ბატარეის ძაბვა (V)', 6, 384, 1],
                'battery_dod_percent' => ['განმუხტვის DoD (%)', 10, 100, 1],
                'inverter_efficiency_percent' => ['UPS ინვერტორის მარგი ქმედება (%)', 30, 100, 1],
            ] as $key => $field)
                <label class="cctv-field"><span>{{ $field[0] }}</span><input type="number" min="{{ $field[1] }}" max="{{ $field[2] }}" step="{{ $field[3] }}" wire:model.live.debounce.400ms="settings.{{ $key }}"></label>
            @endforeach
        </div>
    </section>

    <section class="cctv-card" aria-live="polite">
        <h2 class="text-xl font-bold mb-4">4. ზუსტი HDD და UPS საინჟინრო შედეგი</h2>
        <div class="cctv-grid">
            @foreach ([
                'კამერები' => $r['camera_count'].' ('.(($r['system_type'] ?? 'ip') === 'analog' ? 'Analog' : 'IP').')',
                'ვიდეოს სუფთა მოცულობა' => $r['storage_raw_tb'].' TB',
                'საჭირო HDD რეზერვით' => $r['storage_required_tb'].' TB',
                'HDD კონფიგურაცია' => $storagePlan['label_ka'] ?? ($r['suggested_single_disk_tb'].' TB'),
                'საჭირო SATA ბეი' => ($storagePlan['min_sata_bays'] ?? 1).' bay',
                'პიკური ნაკადი' => $r['video_peak_mbps'].' Mbps (რეზ. '.$r['network_recommended_mbps'].')',
                'UPS AC დატვირთვა' => $r['ac_load_watts'].' W',
                'UPS მინ. გამომავალი' => $r['ups_min_output_watts'].' W / '.$r['ups_min_va'].' VA',
                'ბატარეის ენერგია' => $r['battery_nominal_wh'].' Wh',
                'ბატარეა 12V / 24V / 48V' => ($upsRec['battery_ah_12v'] ?? $r['battery_nominal_ah']).' / '.($upsRec['battery_ah_24v'] ?? 0).' / '.($upsRec['battery_ah_48v'] ?? 0).' Ah',
            ] as $label => $value)
                <div class="cctv-metric"><span class="cctv-note">{{ $label }}</span><strong>{{ $value }}</strong></div>
            @endforeach
        </div>

        <div class="cctv-ups-box">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                <strong class="text-base">UPS რეკომენდაცია ({{ $r['runtime_hours'] }} საათის ავტონომიისთვის)</strong>
                <span class="cctv-badge {{ ($upsRec['requires_external_battery'] ?? false) ? 'cctv-badge-warn' : 'cctv-badge-pass' }}">
                    {{ ($upsRec['requires_external_battery'] ?? false) ? 'საჭიროა გარე აკუმულატორი' : 'სტანდარტული შიდა UPS' }}
                </span>
            </div>
            <p class="font-semibold">{{ $upsRec['summary_ka'] ?? '—' }}</p>
            @if(!empty($upsRec['why_ka']))
                <p class="cctv-note mt-2">{{ $upsRec['why_ka'] }}</p>
            @endif
        </div>
    </section>

    <section class="cctv-card" aria-live="polite">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h2 class="text-xl font-bold">5. თავსებადობის ავტომატური ტესტები</h2>
            <span class="cctv-badge {{ $compat['all_passed'] ? 'cctv-badge-pass' : 'cctv-badge-fail' }}">
                {{ $compat['all_passed'] ? '✓ ყველა თავსებადობის ტესტი წარმატებულია' : '⚠ საჭიროა კონფიგურაციის კორექტირება' }}
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="cctv-table">
                <thead>
                    <tr>
                        <th>შემოწმება</th>
                        <th>სტატუსი</th>
                        <th>დეტალური შედეგი</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($compat['tests'] as $test)
                        <tr>
                            <td class="font-semibold">{{ $test['name'] }}</td>
                            <td>
                                <span class="cctv-badge {{ $test['status'] === 'PASS' ? 'cctv-badge-pass' : ($test['status'] === 'WARN' ? 'cctv-badge-warn' : 'cctv-badge-fail') }}">
                                    {{ $test['status'] }}
                                </span>
                            </td>
                            <td class="cctv-note">{{ $test['detail'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="cctv-card">
        <h2 class="text-xl font-bold mb-1">6. მხოლოდ თავსებადი აპარატურა და მომწოდებლების ბმულები (მხოლოდ ადმინი)</h2>
        <p class="cctv-note mb-4">საჯარო საიტზე მომწოდებლების ბმულები და თვითღირებულებები არ ჩანს. ქვემოთ გამოტანილია მხოლოდ არჩეულ ტექნოლოგიასთან და კამერების რაოდენობასთან თავსებადი მოდელები.</p>

        <h3 class="text-lg font-bold mt-4 mb-2">
            თავსებადი ჩამწერები — {{ ($compat['system_type'] ?? 'ip') === 'analog' ? 'მხოლოდ DVR / XVR (ანალოგური)' : 'მხოლოდ NVR (IP)' }}
        </h3>
        <div class="overflow-x-auto mb-6">
            <table class="cctv-table">
                <thead>
                    <tr>
                        <th>ჩამწერი</th>
                        <th>მოდელი / არხები / HDD</th>
                        <th>გასაყიდი ფასი</th>
                        <th>მომწოდებლის ბმულები (NeoTech / Intellcom)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($compat['compatible_recorders'] as $rec)
                        <tr>
                            <td>
                                <strong>{{ $rec['name'] }}</strong>
                                @if ($rec['is_optimal'])
                                    <span class="cctv-badge cctv-badge-opt ms-1">ოპტიმალური</span>
                                @endif
                            </td>
                            <td class="cctv-note">
                                {{ trim(($rec['brand'] ?? '').' '.($rec['model'] ?? '')) ?: '—' }} ·
                                {{ $rec['units_needed'] }}× {{ $rec['channels'] }} არხი ·
                                {{ $rec['max_resolution_mp'] }}MP · {{ $rec['incoming_bandwidth_mbps'] }}Mbps ·
                                {{ $rec['sata_bays'] }} SATA ({{ implode(', ', array_map('strtoupper', $rec['raid_levels'] ?? ['none'])) }})
                            </td>
                            <td>{{ $rec['sale_price'] !== null ? number_format((float)$rec['sale_price'], 2).' ₾' : 'დასაზუსტებელი' }}</td>
                            <td>
                                <div class="cctv-links">
                                    @foreach ($rec['supplier_links'] as $link)
                                        <a class="cctv-link" href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">
                                            {{ $link['label'] }}@if($link['price'] !== null) ({{ number_format((float)$link['price'], 2) }}₾)@endif ↗
                                        </a>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="cctv-note">ამ პარამეტრებისთვის თავსებადი ჩამწერი ვერ მოიძებნა.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if (!empty($compat['excluded_recorders']))
            <details class="mb-6">
                <summary class="cursor-pointer cctv-note font-semibold">გამორიცხული შეუთავსებელი ჩამწერები ({{ count($compat['excluded_recorders']) }})</summary>
                <ul class="list-disc ms-5 mt-2 cctv-note">
                    @foreach ($compat['excluded_recorders'] as $excluded)
                        <li><strong>{{ $excluded['name'] }}</strong>: {{ implode('; ', $excluded['reasons']) }}</li>
                    @endforeach
                </ul>
            </details>
        @endif

        <h3 class="text-lg font-bold mt-4 mb-2">
            თავსებადი კამერები — {{ ($compat['system_type'] ?? 'ip') === 'analog' ? 'მხოლოდ ანალოგური HD' : 'მხოლოდ IP / PoE' }}
        </h3>
        <div class="overflow-x-auto mb-6">
            <table class="cctv-table">
                <thead>
                    <tr>
                        <th>კამერა</th>
                        <th>ბრენდი / მოდელი</th>
                        <th>გარჩევადობა / კვება</th>
                        <th>ფასი</th>
                        <th>მომწოდებლის ბმულები</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($compat['compatible_cameras'] as $cam)
                        <tr>
                            <td><strong>{{ $cam['name'] }}</strong></td>
                            <td class="cctv-note">{{ trim(($cam['brand'] ?? '').' '.($cam['model'] ?? '')) ?: '—' }}</td>
                            <td class="cctv-note">{{ $cam['max_resolution_mp'] }} MP · {{ $cam['power_watts'] ?? '—' }} W</td>
                            <td>{{ $cam['sale_price'] !== null ? number_format((float)$cam['sale_price'], 2).' ₾' : 'დასაზუსტებელი' }}</td>
                            <td>
                                <div class="cctv-links">
                                    @foreach ($cam['supplier_links'] as $link)
                                        <a class="cctv-link" href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">
                                            {{ $link['label'] }}@if($link['price'] !== null) ({{ number_format((float)$link['price'], 2) }}₾)@endif ↗
                                        </a>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="cctv-note">თავსებადი კამერები ვერ მოიძებნა.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h3 class="text-lg font-bold mt-4 mb-2">თავსებადი PoE / კვება, HDD და UPS აპარატურა</h3>
        <div class="overflow-x-auto">
            <table class="cctv-table">
                <thead>
                    <tr>
                        <th>კატეგორია / პოზიცია</th>
                        <th>ბრენდი / მოდელი</th>
                        <th>საჭირო რაოდენობა</th>
                        <th>ფასი</th>
                        <th>მომწოდებლის ბმულები (NeoTech / Intellcom)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_merge($compat['compatible_power_network'], $compat['compatible_storage'], $compat['compatible_ups']) as $equip)
                        <tr>
                            <td><strong>{{ $equip['name'] }}</strong></td>
                            <td class="cctv-note">{{ trim(($equip['brand'] ?? '').' '.($equip['model'] ?? '')) ?: '—' }}</td>
                            <td class="cctv-note">{{ $equip['units_needed'] ?? 1 }} ც</td>
                            <td>{{ $equip['sale_price'] !== null ? number_format((float)$equip['sale_price'], 2).' ₾' : 'დასაზუსტებელი' }}</td>
                            <td>
                                <div class="cctv-links">
                                    @foreach ($equip['supplier_links'] as $link)
                                        <a class="cctv-link" href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">
                                            {{ $link['label'] }}@if($link['price'] !== null) ({{ number_format((float)$link['price'], 2) }}₾)@endif ↗
                                        </a>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if (!empty($compat['excluded_ups']))
            <details class="mt-4">
                <summary class="cursor-pointer cctv-note font-semibold">რატომ გამოირიცხა სხვა UPS მოდელები ({{ count($compat['excluded_ups']) }})</summary>
                <ul class="list-disc ms-5 mt-2 cctv-note">
                    @foreach ($compat['excluded_ups'] as $excluded)
                        <li><strong>{{ $excluded['name'] }}</strong>: {{ implode('; ', $excluded['reasons']) }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
    </section>
</x-filament-panels::page>
