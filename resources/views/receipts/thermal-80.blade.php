{{-- Receipt for an 80mm thermal roll: 72mm printable (576 dots), monospace 9pt. --}}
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
            font: 9pt/1.35 "DejaVu Sans Mono", "Courier New", monospace;
            @if ($forPdf)
                padding: 10pt 4mm 14pt;
            @else
                width: 72mm;
                margin: 0 auto;
                padding: 3mm 0 6mm;
            @endif
        }
        table { border-collapse: collapse; width: 100%; }
        td { padding: 0; vertical-align: top; }
        p { margin: 0; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .logo { max-width: 48mm; max-height: 22mm; margin-bottom: 4pt; }
        .store-name { font-size: 12pt; font-weight: bold; }
        .store-address { font-size: 8.5pt; }
        .rule { border-top: 1px dashed #000; margin: 6pt 0; height: 0; }
        .meta td:first-child { width: 20mm; }
        .item-name { padding-top: 3pt; }
        .grand td { font-size: 11pt; font-weight: bold; padding: 2pt 0; }
        .footer { margin-top: 2pt; }
        .online { margin-top: 8pt; font-size: 8.5pt; word-break: break-all; }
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
        <tr><td>No. Nota</td><td>{{ $transaction->invoice_number }}</td></tr>
        <tr><td>Tanggal</td><td>{{ \Illuminate\Support\Carbon::parse($transaction->date)->format('d/m/Y H:i') }}</td></tr>
        <tr><td>Kasir</td><td>{{ $transaction->cashier?->name ?: '-' }}</td></tr>
        <tr><td>Pelanggan</td><td>{{ $transaction->customer_name ?: '-' }}</td></tr>
        @if ($transaction->customer_type_name)
            <tr><td>Tipe</td><td>{{ $transaction->customer_type_name }}</td></tr>
        @endif
    </table>

    <div class="rule"></div>

    <table>
        @forelse ($transaction->items as $item)
            <tr><td colspan="2" class="item-name">{{ $item->product?->name ?: 'Produk tidak tersedia' }}</td></tr>
            <tr>
                <td>&nbsp;&nbsp;{{ $item->quantity }} {{ $item->unit }} x {{ $number($item->price) }}</td>
                <td class="right">{{ $number($item->subTotal) }}</td>
            </tr>
        @empty
            <tr><td class="center">Tidak ada rincian produk.</td></tr>
        @endforelse
    </table>

    <div class="rule"></div>

    <table>
        <tr class="grand"><td>TOTAL</td><td class="right">{{ $rupiah($transaction->total_price) }}</td></tr>
        @if ($transaction->paid_amount !== null)
            <tr><td>{{ $transaction->paymentLabel() }}</td><td class="right">{{ $rupiah($transaction->paid_amount) }}</td></tr>
            @if ($transaction->showsChange())
                <tr><td>Kembali</td><td class="right">{{ $rupiah($transaction->change_amount) }}</td></tr>
            @endif
        @endif
        <tr><td>Jumlah barang</td><td class="right">{{ $transaction->total_items }}</td></tr>
    </table>

    <div class="rule"></div>

    <div class="center footer">
        <p>Terima kasih atas kunjungan Anda</p>
        <p class="bold">Semoga lekas sembuh</p>
    </div>

    @if ($publicUrl)
        <div class="center online">
            <p>Lihat nota online:</p>
            <p class="bold">{{ $publicUrl }}</p>
        </div>
    @endif
</body>
</html>
