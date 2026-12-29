<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <meta charset="utf-8">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        @page { margin: 0; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: {{ ($paper ?? '58mm') === '80mm' ? '9.5px' : '8.5px' }};
            font-weight: bold;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0;
        }
        .paper {
            width: 100%;
            max-width: {{ ($paper ?? '58mm') === '80mm' ? '72mm' : '48mm' }};
            margin: 0 auto;
            padding: {{ ($paper ?? '58mm') === '80mm' ? '2.5mm 3mm 3.5mm' : '2mm 2mm 3mm' }};
            word-break: break-word;
        }
        header { text-align: center; padding-top: 0; padding-bottom: 1.2mm; }
        .biz-name { font-size: {{ ($paper ?? '58mm') === '80mm' ? '12px' : '10.5px' }}; font-weight: 900; text-transform: uppercase; letter-spacing: 0; line-height: 1.15; word-break: break-word; color: #000; }
        .sub { font-size: {{ ($paper ?? '58mm') === '80mm' ? '9px' : '8px' }}; font-weight: 700; margin-top: .5mm; color: #000; }
        .muted { color: #000; font-weight: 700; font-size: {{ ($paper ?? '58mm') === '80mm' ? '8.5px' : '7.5px' }}; }
        .band { border-top: 1px dashed #000; padding-top: .8mm; margin-top: .8mm; }
        .title { text-align: center; font-size: 8px; font-weight: 900; letter-spacing: 1.5px; text-transform: uppercase; color: #000; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td { padding: .3mm 0; vertical-align: top; font-weight: 700; word-break: break-word; overflow-wrap: break-word; color: #000; }
        .r { text-align: right; }
        .label { overflow: hidden; font-weight: 700; }
        .divider { border-top: 1px dashed #000; margin: .8mm 0; }
        .reason { font-size: {{ ($paper ?? '58mm') === '80mm' ? '9px' : '8px' }}; font-weight: 700; line-height: 1.2; word-break: break-word; overflow-wrap: break-word; margin-top: .5mm; color: #000; }
        .reason .reason-label { font-weight: 900; }
        .total td { font-size: {{ ($paper ?? '58mm') === '80mm' ? '11.5px' : '10.5px' }}; font-weight: 900; text-transform: uppercase; border-top: 1.5px solid #000; padding-top: .8mm; color: #000; white-space: nowrap; }
        .naira { width: 0.62em; height: 0.72em; vertical-align: -0.4pt; }
        .section { padding: {{ ($paper ?? '58mm') === '80mm' ? '1.3mm 0' : '1.1mm 0' }}; border-bottom: 1px dashed #000; }
        .head-row td { font-size: 8px; font-weight: 900; letter-spacing: 1px; text-transform: uppercase; color: #000; border-bottom: 1px solid #000; }
        .item-name { font-weight: 900; font-size: {{ ($paper ?? '58mm') === '80mm' ? '9.5px' : '8.5px' }}; color: #000; }
        footer { text-align: center; padding-top: 1.6mm; padding-bottom: 0; font-size: {{ ($paper ?? '58mm') === '80mm' ? '9px' : '8px' }}; font-weight: 900; color: #000; white-space: pre-line; }
    </style>
</head>
<body>
@php
    // The naira sign is DRAWN, never typed.
    //
    // A thermal printer driver swaps the page's text for the printer's own
    // device font, and that font has no naira glyph - which is why the total used
    // to print as "?". A picture is not text: the sign reaches the printer as
    // vector paths, so it prints on every roll, through every driver, at both
    // paper widths. Same geometry as NAIRA_PATH in ReceiptModal.jsx.
    $nairaPath = 'M18.5 0 V100 M67.5 0 V100 M18.5 0 L67.5 100 M0 32 H86 M0 68 H86';
    $nairaSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 86 100" width="86" height="100">'
        .'<path d="'.$nairaPath.'" fill="none" stroke="#000" stroke-width="11"/></svg>';
    $nairaImg = 'data:image/svg+xml;base64,'.base64_encode($nairaSvg);
    // "\u{20A6}" is the naira sign; written as an escape so the check can never
    // be broken by a file re-encoded as ANSI.
    $drawnSign = trim((string) ($currencySymbol ?? '')) === "\u{20A6}";
    $money = function ($amount) use ($drawnSign, $nairaImg, $currencySymbol): string {
        $mark = $drawnSign
            ? '<img class="naira" src="'.$nairaImg.'" alt="NGN">'
            : e((string) $currencySymbol);

        return $mark.number_format((float) $amount, 2);
    };
@endphp
<div class="paper">
    <header>
        @if($showAsSubsidiary)
            <div class="biz-name">{{ strtoupper($branchName) }}</div>
            <div class="sub">A subsidiary of {{ $businessName }}</div>
        @else
            <div class="biz-name">{{ strtoupper($businessName) }}</div>
        @endif
        @if($business->address)<div class="muted">{{ $business->address }}</div>@endif
        @if($business->phone)<div class="muted">Tel: {{ $business->phone }}</div>@endif
        @if($business->email)<div class="muted">{{ $business->email }}</div>@endif
    </header>

    <div class="band">
        <div class="title">Sales Receipt</div>
    </div>

    <div class="section">
        <table>
            <tr><td class="label">Receipt</td><td class="r">{{ $receiptNo }}</td></tr>
            @if($invoiceNo && $invoiceNo !== $receiptNo)
                <tr><td class="label">Invoice</td><td class="r">{{ $invoiceNo }}</td></tr>
            @endif
            <tr><td class="label">Date</td><td class="r">{{ $dateLabel }}</td></tr>
            @if($saleType)
                <tr><td class="label">Sale type</td><td class="r">{{ $saleType }}</td></tr>
            @endif
            <tr><td class="label">Cashier</td><td class="r">{{ $cashierName }}</td></tr>
            <tr><td class="label">Customer</td><td class="r">{{ $customerName }}</td></tr>
            @if($customerPhone)
                <tr><td class="label">Phone</td><td class="r">{{ $customerPhone }}</td></tr>
            @endif
        </table>
    </div>

    <div class="section">
        <table>
            <tr class="head-row"><td>Item</td><td class="r">Amount</td></tr>
            @forelse($items as $item)
                <tr>
                    <td class="item-name" colspan="2">{{ $item['name'] }}</td>
                </tr>
                <tr>
                    <td>
                        {{ $item['quantity'] }}
                        @if($item['pieces_per_unit'] > 1)
                            {{ $item['unit_label'] }} ({{ $item['pieces'] }} pcs)
                        @endif
                        &times; {{ number_format($item['price'], 2) }}
                    </td>
                    <td class="r">{{ number_format($item['line_total'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="2" class="r">No items</td></tr>
            @endforelse
        </table>
    </div>

    <div class="section">
        <table>
            <tr><td class="label">Subtotal</td><td class="r">{{ number_format($subtotalAmount ?? $totalAmount, 2) }}</td></tr>
            @if($discountAmount > 0)
                <tr><td class="label">Discount</td><td class="r">-{{ number_format($discountAmount, 2) }}</td></tr>
            @endif
            @if($taxAmount > 0)
                <tr><td class="label">{{ $taxName }}</td><td class="r">{{ number_format($taxAmount, 2) }}</td></tr>
            @endif
            <tr class="total"><td>Total</td><td class="r">{!! $money($totalAmount) !!}</td></tr>
        </table>
    </div>

    <div class="section">
        <table>
            <tr><td class="label">Paid</td><td class="r">{!! $money($paidAmount) !!}</td></tr>
            @if($changeAmount > 0)
                <tr><td class="label">Change</td><td class="r">{!! $money($changeAmount) !!}</td></tr>
            @endif
            @if($balanceAmount > 0)
                <tr><td class="label">Balance due</td><td class="r">{!! $money($balanceAmount) !!}</td></tr>
            @endif
            <tr><td class="label">Method</td><td class="r">{{ $methodLabel }}</td></tr>
        </table>
    </div>

    @if($balanceAmount > 0 && ($debtorName || $debtorPhone || $creditReason))
        <div class="section">
            <div class="title" style="text-align:left; letter-spacing:1px; margin-bottom:1mm;">Part payment</div>
            <table>
                @if($debtorName)
                    <tr><td class="label">Debtor</td><td class="r">{{ $debtorName }}</td></tr>
                @endif
                @if($debtorPhone)
                    <tr><td class="label">Phone</td><td class="r">{{ $debtorPhone }}</td></tr>
                @endif
                @if($promisedDate)
                    <tr><td class="label">Promised</td><td class="r">{{ $promisedDate }}</td></tr>
                @endif
            </table>
            @if($creditReason)
                <div class="reason"><span class="reason-label">Reason:</span> {{ $creditReason }}</div>
            @endif
        </div>
    @endif

    <footer>
        <div>{{ $footer }}</div>
    </footer>
</div>
</body>
</html>
