<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: #0f172a;
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            line-height: 1.45;
        }
        .page { padding: 26px 30px; }
        .header, .meta, .items, .inclusions { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; padding-bottom: 14px; border-bottom: 2px solid #0f172a; }
        .brand { font-size: 21px; font-weight: 700; color: #0f172a; }
        .muted { color: #475569; font-size: 10px; }
        .title-block { margin-top: 16px; margin-bottom: 12px; }
        h1 { margin: 0 0 6px; font-size: 17px; color: #0f172a; }
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 700;
            background: #e0f2fe;
            color: #0369a1;
            margin-right: 6px;
        }
        .badge-promo { background: #dcfce7; color: #15803d; }
        .price-box {
            margin: 12px 0 16px;
            padding: 12px 14px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
        }
        .price-main { font-size: 20px; font-weight: 700; color: #0f172a; }
        .price-old { font-size: 13px; color: #64748b; text-decoration: line-through; margin-right: 8px; }
        h2 { margin: 18px 0 8px; font-size: 13px; color: #0f172a; }
        .items th, .items td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: left;
            vertical-align: top;
        }
        .items th { background: #e2e8f0; font-size: 10px; }
        .right { text-align: right !important; white-space: nowrap; }
        .inclusions { margin-top: 14px; }
        .inclusions td {
            border: 1px solid #cbd5e1;
            padding: 7px 9px;
            width: 25%;
        }
        .inc-yes { color: #15803d; font-weight: 700; }
        .inc-no { color: #64748b; }
        .footer {
            margin-top: 20px;
            padding-top: 10px;
            border-top: 1px solid #cbd5e1;
        }
        .footer table { width: 100%; border-collapse: collapse; }
    </style>
</head>
<body>
<div class="page">
    <table class="header">
        <tr>
            <td>
                <div class="brand">{{ $branding['site_name'] ?? 'SafeTech Georgia' }}</div>
                <div class="muted">{{ $copy['subtitle'] }}</div>
                <div class="muted">https://safetech.ge · {{ $contactEmail }} @if($contactPhone)· {{ $contactPhone }}@endif</div>
            </td>
            <td class="right muted">
                <div><strong>{{ $copy['dateLabel'] }}:</strong> {{ now()->format('Y-m-d') }}</div>
                <div><strong>{{ $copy['serviceLabel'] }}:</strong> {{ $serviceName }}</div>
                <div><strong>{{ $copy['modeLabel'] }}:</strong> {{ $includeInstallation ? $copy['modeWithInstall'] : $copy['modeEquipmentOnly'] }}</div>
            </td>
        </tr>
    </table>

    <div class="title-block">
        <div style="margin-bottom: 6px;">
            <span class="badge">{{ $includeInstallation ? $copy['modeWithInstall'] : $copy['modeEquipmentOnly'] }}</span>
            @if($discountPercent || $promoBadge)
                <span class="badge badge-promo">
                    @if($discountPercent)-{{ $discountPercent }}%@endif
                    @if($discountPercent && $promoBadge) · @endif
                    {{ $promoBadge }}
                </span>
            @endif
        </div>
        <h1>{{ $title }}</h1>
        @if($description)
            <div class="muted">{{ $description }}</div>
        @endif
    </div>

    <div class="price-box">
        @if($activeAmount !== null)
            @if($compareAtAmount !== null)
                <span class="price-old">{{ number_format($compareAtAmount, 0, '.', ',') }} {{ $currency }}</span>
            @endif
            <span class="price-main">
                @if($priceStatus === 'from'){{ $copy['from'] }} @endif{{ number_format($activeAmount, 0, '.', ',') }} {{ $currency }}
            </span>
        @elseif($partialSubtotal !== null)
            <div class="price-main">{{ $copy['equipmentSubtotal'] }}: {{ number_format($partialSubtotal, 0, '.', ',') }} {{ $currency }}</div>
            <div class="muted">{{ $copy['quoteOnRequest'] }}</div>
        @else
            <div class="price-main">{{ $copy['quoteOnRequest'] }}</div>
        @endif
    </div>

    <h2>{{ $copy['itemsTitle'] }}</h2>
    <table class="items">
        <thead>
        <tr>
            <th>{{ $copy['colItem'] }}</th>
            <th>{{ $copy['colBrandModel'] }}</th>
            <th class="right">{{ $copy['colQty'] }}</th>
            <th class="right">{{ $copy['colUnit'] }}</th>
            <th class="right">{{ $copy['colTotal'] }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($items as $item)
            @php
                $catalog = $item->catalogItem;
                $unitPrice = $catalog ? $catalog->effectiveSalePrice() : 0.0;
                $lineTotal = $unitPrice > 0 ? round($unitPrice * (float) $item->quantity, 2) : 0.0;
                $brandModel = trim(implode(' ', array_filter([$catalog?->brand, $catalog?->model])));
            @endphp
            <tr>
                <td>{{ $catalog?->name ?? '—' }}</td>
                <td>{{ $brandModel ?: '—' }}</td>
                <td class="right">{{ (float) $item->quantity }} {{ $item->unit }}</td>
                <td class="right">{{ $unitPrice > 0 ? number_format($unitPrice, 0, '.', ',').' '.$currency : $copy['onRequest'] }}</td>
                <td class="right"><strong>{{ $lineTotal > 0 ? number_format($lineTotal, 0, '.', ',').' '.$currency : $copy['onRequest'] }}</strong></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="inclusions">
        <tr>
            @foreach(['installation', 'cabling', 'transport', 'tax'] as $key)
                <td>
                    <div class="muted">{{ $copy[$key] }}</div>
                    <div class="{{ $inclusions[$key] ? 'inc-yes' : 'inc-no' }}">
                        {{ $inclusions[$key] ? $copy['included'] : $copy['excluded'] }}
                    </div>
                </td>
            @endforeach
        </tr>
    </table>

    @if($warranty || $availability)
        <div style="margin-top: 12px;" class="muted">
            @if($availability)<div><strong>{{ $copy['availability'] }}:</strong> {{ $availability }}</div>@endif
            @if($warranty)<div><strong>{{ $copy['warranty'] }}:</strong> {{ $warranty }}</div>@endif
        </div>
    @endif

    <div class="footer">
        <table>
            <tr>
                <td class="muted" style="vertical-align: middle;">
                    <div>{{ $copy['note'] }}</div>
                    @if($contactAddress)
                        <div style="margin-top: 4px;">{{ $contactAddress }}</div>
                    @endif
                </td>
                @if($qrImage)
                    <td class="right" style="width: 96px;">
                        <img src="{{ $qrImage }}" alt="QR" style="width: 72px; height: 72px;">
                        <div class="muted" style="font-size: 8px;">{{ $copy['scanQr'] }}</div>
                    </td>
                @endif
            </tr>
        </table>
    </div>
</div>
</body>
</html>
