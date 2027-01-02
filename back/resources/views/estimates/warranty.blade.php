<!doctype html>
<html lang="ka">
<head>
    <meta charset="utf-8">
    <title>საგარანტიო ტალონი · {{ $number }}</title>
    <style>
        @page { margin: 46px 48px 58px; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 12px; line-height: 1.5; color: #12344c; }
        table { width: 100%; border-collapse: collapse; table-layout: auto; }
        tr, .together { page-break-inside: avoid; }
        td, th { word-wrap: break-word; text-align: left; vertical-align: top; }
        .footer { position: fixed; bottom: -39px; left: 0; right: 0; border-top: 1px solid #c6d9e3; padding-top: 8px; color: #466377; font-size: 10px; }
        .footer:after { content: "   /   გვერდი " counter(page); }
        .mast { background: #092f49; color: white; border-bottom: 5px solid #0fb6b1; }
        .mast td { padding: 20px; vertical-align: middle; }
        .brand { font-size: 16px; font-weight: bold; color: #75e3de; }
        h1 { font-size: 25px; margin: 9px 0 4px; }
        .reference { color: #d2e5ed; font-size: 11px; }
        .term { width: 18%; text-align: center; background: #0c4964; }
        .term strong { display: block; font-size: 32px; line-height: 1.2; }
        .details { table-layout: fixed; margin: 17px 0 22px; }
        .details td { padding: 11px 14px; border: 1px solid #d5e2e9; }
        .label { font-size: 10px; color: #47687c; margin-bottom: 4px; }
        .dates { background: #eff8fa; font-size: 15px; }
        .dates b { color: #006967; }
        h2 { margin: 0 0 8px; font-size: 14px; page-break-after: avoid; }
        .products th { background: #174961; color: white; font-size: 11px; padding: 9px; }
        .products td { padding: 8px 9px; border-bottom: 1px solid #d7e5ed; }
        .products tr:nth-child(even) td { background: #f3f8fa; }
        .index { width: 36px; text-align: center; }
        .serials { margin-top: 16px; padding: 12px 15px; background: #eef8f8; border-left: 4px solid #0b908c; }
        .serials div { white-space: pre-wrap; word-wrap: break-word; }
        .terms { margin-top: 20px; font-size: 11px; line-height: 1.6; color: #38596c; }
        .terms p { margin: 5px 0; }
        .support { margin-top: 12px; font-size: 11px; color: #066565; word-wrap: break-word; }
        .sign { margin-top: 44px; font-size: 11px; }
        .sign td { border-top: 1px solid #7694a6; padding-top: 8px; }
        .sign .gap { width: 10%; border: none; }
    </style>
</head>
<body>
<div class="footer">SafeTech · საგარანტიო ტალონი · ინვოისი № {{ $number }}</div>
<table class="mast">
    <tr>
        <td>
            <div class="brand">SafeTech</div>
            <h1>საგარანტიო ტალონი</h1>
            <div class="reference">ინვოისი № {{ $number }}</div>
        </td>
        <td class="term"><strong>12</strong>თვე</td>
    </tr>
</table>
<table class="details">
    <tr>
        <td><div class="label">მიმწოდებელი</div><b>{{ config('invoices.issuer') ?: 'SafeTech Georgia' }}</b></td>
        <td><div class="label">მყიდველი</div><b>{{ $customer }}</b></td>
    </tr>
    <tr class="dates">
        <td><div class="label">გადაცემის თარიღი</div>{{ $start->format('d.m.Y') }}</td>
        <td><div class="label">გარანტიის დასრულება</div><b>{{ $start->copy()->addYearNoOverflow()->format('d.m.Y') }}</b></td>
    </tr>
</table>
<h2>მოწყობილობების სია</h2>
<table class="products">
    <thead><tr><th class="index" style="width:7%">№</th><th>მოწყობილობა და რაოდენობა</th></tr></thead>
    <tbody>
        @foreach($lines as $line)
            <tr><td class="index">{{ $loop->iteration }}</td><td>{{ $line }}</td></tr>
        @endforeach
    </tbody>
</table>
@if(filled($serials))
    <div class="serials">
        <h2>მოდელები და სერიული ნომრები</h2>
        <div>{{ $serials }}</div>
    </div>
@endif
<div class="together">
    <div class="terms">
        <h2>გარანტიის პირობები</h2>
        <p>SafeTech მითითებულ მოწყობილობებზე გასცემს ერთწლიან გარანტიას გადაცემის თარიღიდან. საგარანტიო მომსახურებისთვის დაგვიკავშირდით ინვოისის ნომრით.</p>
        <p>ეს გარანტია არ ზღუდავს მომხმარებლის კანონით გათვალისწინებულ უფლებებს.</p>
    </div>
    <div class="support">{{ implode('    ·    ', array_filter(['safetech.ge', $contact['phone'] ?? '', $contact['email'] ?? ''])) }}</div>
    <table class="sign" style="table-layout:fixed">
        <tr><td>მიმწოდებლის ხელმოწერა</td><td class="gap"></td><td>მყიდველის ხელმოწერა</td></tr>
    </table>
</div>
</body>
</html>
