<!doctype html><html><meta charset="utf-8">
<style>
@page{margin:38px}body{font-family:DejaVu Sans, sans-serif;font-size:11px;line-height:1.5;color:#143248}
table{width:100%;border-collapse:collapse}th,td{padding:10px 6px;text-align:right;vertical-align:top}
th{color:#fff;background:#0b4864;font-size:10px}td{border-bottom:1px solid #d2e5ec}
tr{page-break-inside:avoid}tr:nth-child(even){background:#f0f7fa}
h1{font-size:17px;margin:22px 0 5px}small{color:#42637a}a{color:#036286}
.total{background:#0a304a;color:white;text-align:right;font-size:16px;padding:14px}
.notice{padding:15px;background:#ebf8fc;border-left:4px solid #00a6cb;margin:22px 0}
</style><body>
@php
    $copy = [
        ['ტექნიკის შეთავაზება','პროდუქტი და მოდელი','რაოდ.','ერთეული','ჯამი','სულ','ფასი ერთეულზე'],
        ['Equipment quote','Item and model','Qty','Unit','Amount','Total','Unit price'],
        ['Предложение','Товар и модель','Кол-во','Ед.','Сумма','Итого','Цена за ед.'],
    ][$lang];
@endphp
<div style="background:#0a304a;border-bottom:5px solid #00aad0;color:white;padding:18px">
    <b style="font-size:20px">SAFETECH</b> &nbsp; IT &amp; SECURITY<br>
    {{ $copy[0] }} &nbsp; / &nbsp; {{ now('Asia/Tbilisi')->format('d.m.Y') }}
</div>
<h1>{{ $offer['title'] }}</h1><p>{{ $offer['description'] }}</p>
<p style="color:#067096">{{ $offer['availability'] }}</p>
<table><thead><tr><th style="width:39%;text-align:left">{{ $copy[1] }}</th><th>{{ $copy[2] }}</th><th>{{ $copy[3] }}</th><th>{{ $copy[6] }}</th><th>{{ $copy[4] }}</th></tr></thead><tbody>
@foreach($offer['items'] as $item)
<tr><td style="text-align:left;word-wrap:break-word"><b>{{ $item['model'] }}</b><br><small>{{ $item['name'] ?? '' }}</small></td>
<td>{{ $item['quantity'] }}</td><td>{{ $item['unit'] }}</td><td>{{ number_format($item['unitPrice'],2) }}</td><td>{{ number_format($item['lineTotal'],2) }}</td></tr>
@endforeach
</tbody></table>
<div class="total">{{ $copy[5] }} &nbsp; <b>{{ number_format($offer['price']['amount'],2) }} GEL</b></div>
<div class="notice"><b>{{ $notice }}</b><br>
@if(preg_match('/^[1-9][0-9]{7,14}$/', $digits))
{{ $contact }} <a href="tel:+{{ $digits }}">{{ $phone }}</a>
@else
{{ ['ფასისა და მარაგის დასაზუსტებლად მოგვწერეთ','Contact us to confirm price and stock','Свяжитесь с нами для уточнения цены и наличия'][$lang] }}
@endif</div>
<a href="https://safetech.ge/{{ $path }}">safetech.ge</a>
</body></html>
