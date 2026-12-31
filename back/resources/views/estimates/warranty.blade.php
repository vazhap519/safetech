<!doctype html><html lang="ka"><meta charset="utf-8">
<style>
@page{margin:44px}body{font-family:DejaVu Sans, sans-serif;font-size:12px;line-height:1.55;color:#12344c}
h1{font-size:22px;margin:22px 0 6px}h2{font-size:14px;color:#066688}
header{background:#0a2d47;color:white;padding:18px;border-bottom:5px solid #00adc9}
table{width:100%;border-collapse:collapse}td,th{padding:10px;text-align:left;vertical-align:top;word-wrap:break-word}
tr{page-break-inside:avoid;border-bottom:1px solid #cee1ec}th{background:#e8f6fa}
.note{padding:14px;background:#eff7fa;white-space:pre-wrap;word-wrap:break-word}
.document-footer{position:fixed;bottom:-30px;left:0;right:0;text-align:right;color:#475569;font-size:10px}
.document-footer:after{content:" · გვერდი " counter(page)}
</style><body>
<div class="document-footer">გარანტია · ინვოისი № {{ $number }}</div>
<header><b style="font-size:19px">SAFETECH</b> &nbsp; IT &amp; SECURITY</header>
<h1>საგარანტიო ტალონი</h1>
ინვოისი № {{ $number }} · 12 თვე
<table style="margin-top:14px;table-layout:fixed">
<tr><th>მიმწოდებელი</th><th>მყიდველი</th></tr>
<tr><td>{{ config('invoices.issuer') ?: 'SafeTech Georgia' }}</td><td>{{ $customer }}</td></tr>
</table>
<table style="margin:20px 0"><tr><th>გადაცემის თარიღი</th><th>გარანტიის დასრულება</th></tr>
<tr><td>{{ $start->format('d.m.Y') }}</td><td>{{ $start->copy()->addYearNoOverflow()->format('d.m.Y') }}</td></tr></table>
<table><thead><tr><th style="width:7%">№</th><th>მოწყობილობა და რაოდენობა</th></tr></thead>
@foreach($lines as $line)<tr><td>{{ $loop->iteration }}</td><td>{{ $line }}</td></tr>@endforeach</table>
@if(filled($serials))<div style="page-break-inside:avoid"><h2>მოდელები და სერიული ნომრები</h2><div class="note">{{ $serials }}</div></div>@endif
<p>SafeTech მითითებულ მოწყობილობებზე გასცემს ერთწლიან გარანტიას გადაცემის თარიღიდან. საგარანტიო მომსახურებისთვის დაგვიკავშირდით ინვოისის ნომრით.</p>
<p>ეს გარანტია არ ზღუდავს მომხმარებლის კანონით გათვალისწინებულ უფლებებს.</p>
<p><b>SafeTech Georgia</b> · safetech.ge · {{ $contact['phone'] ?? '' }} {{ $contact['email'] ?? '' }}</p>
<table style="margin-top:35px"><tr><td>მიმწოდებელი __________________</td><td>მყიდველი __________________</td></tr></table>
</body></html>
