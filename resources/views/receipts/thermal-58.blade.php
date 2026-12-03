{{-- Receipt for a 58mm thermal roll: 48mm printable (384 dots), monospace 8pt.
     Narrower than 80mm: short labels, no unit on item lines. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Nota {{ $transaction->invoice_number }}</title>
    <style>
        @page { margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #fff; }
        body {
            color: #000;
            font: 8pt/1.3 "DejaVu Sans Mono", "Courier New", monospace;
            @if ($forPdf)
                padding: 8pt 5mm 12pt;
            @else
                width: 48mm;
                margin: 0 auto;
                padding: 2mm 0 5mm;
            @endif
        }
        table { border-collapse: collapse; width: 100%; }
        td { padding: 0; vertical-align: top; }
        p { margin: 0; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .logo { max-width: 34mm; max-height: 16mm; margin-bottom: 3pt; }
        .store-name { font-size: 10pt; font-weight: bold; }
        .store-address { font-size: 7.5pt; }
        .rule { border-top: 1px dashed #000; margin: 5pt 0; height: 0; }
        .meta td:first-child { width: 11mm; }
        .item-name { padding-top: 2pt; }
        .grand td { font-size: 9.5pt; font-weight: bold; padding: 2pt 0; }
        .online { margin-top: 6pt; font-size: 7.5pt; word-break: break-all; }
    </style>
</head>
<body>
    <div class="center">
        @if ($store['logo'])
            <img class="logo" src="{{ $store['logo'] }}" alt="">
        @endif
        <p class="store-name">{{ $store['name'] }}</p>
        @if ($store['address'])
            <p class="store-address">{{ $store['address'] }}</p>
        @endif
    </div>

    <div class="rule"></div>

    <table class="meta">
        <tr><td>Nota</td><td>{{ $transaction->invoice_number }}</td></tr>
        <tr><td>Tgl</td><td>{{ \Illuminate\Support\Carbon::parse($transaction->date)->format('d/m/y H:i') }}</td></tr>
        <tr><td>Kasir</td><td>{{ $transaction->cashier?->name ?: '-' }}</td></tr>
        <tr><td>Plgn</td><td>{{ $transaction->customer_name ?: '-' }}</td></tr>
        @if ($transaction->customer_type_name)
            <tr><td>Tipe</td><td>{{ $transaction->customer_type_name }}</td></tr>
        @endif
    </table>

    <div class="rule"></div>

    <table>
        @forelse ($transaction->items as $item)
            <tr><td colspan="2" class="item-name">{{ \Illuminate\Support\Str::limit($item->product?->name ?: 'Produk tidak tersedia', 28, '..') }}</td></tr>
            <tr>
                <td>&nbsp;{{ $item->quantity }} x {{ $number($item->price) }}</td>
                <td class="right">{{ $number($item->subTotal) }}</td>
            </tr>
        @empty
            <tr><td class="center">Tidak ada rincian produk.</td></tr>
        @endforelse
    </table>

    <div class="rule"></div>

    <table>
        <tr class="grand"><td>TOTAL</td><td class="right">{{ $number($transaction->total_price) }}</td></tr>
        @if ($transaction->paid_amount !== null)
            <tr><td>{{ $transaction->paymentLabel() }}</td><td class="right">{{ $number($transaction->paid_amount) }}</td></tr>
            @if ($transaction->showsChange())
                <tr><td>Kembali</td><td class="right">{{ $number($transaction->change_amount) }}</td></tr>
            @endif
        @endif
    </table>

    <div class="rule"></div>

    <div class="center">
        <p>Terima kasih</p>
        <p class="bold">Semoga lekas sembuh</p>
    </div>

    @if ($publicUrl)
        <div class="center online">
            <p>Nota online:</p>
            <p class="bold">{{ $publicUrl }}</p>
        </div>
    @endif
</body>
</html>
