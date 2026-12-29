<style>
body { font-family: dejavusans; direction: rtl; color: #223342; font-size: 10pt }
h1 { font-size: 20pt; color: #17483e }
table { width: 100%; border-collapse: collapse; margin-top: 12pt }
th { color: #ffffff; background: #235247; padding: 7pt; text-align: right }
td { padding: 6pt; border-bottom: 1px solid #d9e2de }
.total { background: #e7efeb; font-weight: bold }
</style>
<h1>فاکتور فروش</h1>
<p>شماره فاکتور {{ $order->invoice_number_display }} &nbsp; | &nbsp; تاریخ پرداخت {{ $date }}</p>
<table><tr><th>فروشنده</th><th>خریدار</th></tr><tr>
<td>{{ $order->seller['name'] ?? '—' }}<br>{{ $order->seller['address'] ?? '' }}<br>{{ $order->seller['telephone'] ?? '' }}</td>
<td>{{ $order->buyer['username'] ?? '—' }} {{ $order->buyer['lastname'] ?? '' }}<br>{{ $order->buyer['address'] ?? '' }}<br>{{ $order->buyer['mobile'] ?? '' }}</td>
</tr></table>
<table><thead><tr><th>کالا و ویژگی‌ها</th><th>تعداد</th><th>بهای واحد</th><th>واحد پس از تخفیف</th><th>جمع ردیف</th></tr></thead><tbody>
@foreach ($order->lines as $line)
<tr><td>{{ $line->snapshot['name'] }}<br>{{ implode('، ', array_filter(\Illuminate\Support\Arr::only($line->snapshot, ['color','size','material','weight']))) }}</td>
<td>{{ $line->quantity }}</td><td>{{ number_format($line->snapshot['unit_price']) }}</td>
<td>{{ number_format($line->snapshot['unit_payable']) }}</td><td>{{ number_format($line->snapshot['line_total']) }}</td></tr>
@endforeach
</tbody></table>
<table><tr><td>جمع پیش از تخفیف</td><td>{{ number_format($order->subtotal) }} ریال</td></tr>
<tr><td>تخفیف اقلام</td><td>{{ number_format($order->item_discount) }} ریال</td></tr>
<tr><td>تخفیف کوپن {{ $order->coupon['name'] ?? '' }}</td><td>{{ number_format($order->coupon_discount) }} ریال</td></tr>
<tr class="total"><td>مبلغ پرداخت‌شده</td><td>{{ number_format($order->total) }} ریال</td></tr></table>
