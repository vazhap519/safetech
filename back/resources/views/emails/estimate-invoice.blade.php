<!doctype html>
<html lang="ka">
<body style="font-family:Arial,sans-serif;color:#111827;line-height:1.6">
    <h1 style="font-size:22px">SafeTech ინვოისი {{ $estimate->estimate_number }}</h1>
    <p>გამარჯობა{{ $estimate->client_name ? ', '.$estimate->client_name : '' }}.</p>
    <p>გიგზავნით SafeTech-ის ინვოისს PDF დანართის სახით.</p>
    <p><strong>სრული ღირებულება:</strong> {{ number_format((float) $estimate->final_total, 2, '.', ' ') }} ₾<br>
       <strong>გადახდილი:</strong> {{ number_format($estimate->paidAmount(), 2, '.', ' ') }} ₾<br>
       <strong>დარჩენილი დავალიანება:</strong> {{ number_format($estimate->balanceDue(), 2, '.', ' ') }} ₾</p>
    @if($estimate->due_date)<p><strong>გადახდის ვადა:</strong> {{ $estimate->due_date->format('Y-m-d') }}</p>@endif
    <p>პატივისცემით,<br>SafeTech Georgia</p>
</body>
</html>
