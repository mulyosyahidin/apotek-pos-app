{{-- Receipt for sheet paper (A4/A5) on an ordinary printer. The PDF is A5;
     when printing, the page size is left to the print dialog. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Nota {{ $transaction->invoice_number }}</title>
    <style>
        @page { margin: 26pt 26pt 35pt; }
        body { color: #182a28; font: 9pt/1.45 "DejaVu Sans", Arial, sans-serif; margin: 0; background: #fff; }
        table { border-collapse: collapse; width: 100%; }
        h1, p { margin: 0; }
        .header td { vertical-align: middle; }
        .logo { max-width: 120pt; max-height: 54pt; }
        .logo-cell { width: 1%; padding-right: 12pt; }
        .store-name { font-size: 15pt; font-weight: bold; color: #143e37; }
        .store-address { color: #4d665f; margin-top: 2pt; }
        .title { text-align: right; }
        .title h1 { font-size: 13pt; letter-spacing: 1pt; color: #143e37; }
        .accent { border-top: 2.5pt solid #143e37; margin: 12pt 0 0; height: 0; }
        .status { background: #e2f3ec; color: #145646; font-weight: bold; padding: 3pt 8pt; }
        .status.debt { background: #fff1d5; color: #78450c; }
        .status.unknown { background: #f1f4f3; color: #40534f; }
        .metadata { margin: 12pt 0 16pt; table-layout: fixed; }
        .metadata td { background: #f2f7f5; padding: 8pt 12pt; vertical-align: top; word-wrap: break-word; }
        .metadata strong { display: block; margin-top: 2pt; }
        .muted { color: #4d665f; font-size: 8pt; }
        .right { text-align: right; }
        .items { table-layout: fixed; }
        .items thead { display: table-header-group; }
        .items th { background: #e5efeb; text-align: left; font-size: 8pt; }
        .items th.right { text-align: right; }
        .items td, .items th { padding: 7pt 5pt; overflow-wrap: break-word; }
        .items td { border-bottom: 1px solid #dce7e3; vertical-align: top; }
        .items tbody tr:nth-child(even) { background: #f7faf9; }
        .items .empty { text-align: center; }
        .product { width: 40%; }
        .price { width: 22%; }
        .quantity { width: 16%; }
        .subtotal { width: 22%; }
        .totals { margin-top: 12pt; page-break-inside: avoid; }
        .totals td { padding: 4pt 10pt; }
        .totals .grand td { background: #e5efeb; padding: 9pt 10pt; }
        .amount { font-size: 14pt; font-weight: bold; }
        .footer { margin-top: 18pt; text-align: center; color: #4d665f; }
        .online { margin-top: 4pt; text-align: center; color: #4d665f; font-size: 8pt; }
    </style>
</head>
<body>
    @php
        $paymentType = \App\Enums\TransactionPaymentType::tryFrom($transaction->payment_type ?? '');
        $status = match ($paymentType) {
            \App\Enums\TransactionPaymentType::PAID_OFF => 'Lunas',
            \App\Enums\TransactionPaymentType::DEBT => 'Utang',
            default => 'Tidak diketahui',
        };
        $statusClass = match ($paymentType) {
            \App\Enums\TransactionPaymentType::DEBT => 'debt',
            null => 'unknown',
            default => '',
        };
    @endphp

    <table class="header">
        <tr>
            @if ($store['logo'])
                <td class="logo-cell"><img class="logo" src="{{ $store['logo'] }}" alt=""></td>
            @endif
            <td>
                <p class="store-name">{{ $store['name'] }}</p>
                @if ($store['address'])
                    <p class="store-address">{{ $store['address'] }}</p>
                @endif
            </td>
            <td class="title">
                <h1>NOTA PENJUALAN</h1>
                <p>{{ $transaction->invoice_number }}</p>
                <p class="muted">{{ \Illuminate\Support\Carbon::parse($transaction->date)->format('d/m/Y H:i') }}</p>
            </td>
        </tr>
    </table>

    <div class="accent"></div>

    <table class="metadata">
        <tr>
            <td>
                <span class="muted">Pelanggan</span>
                <strong>{{ $transaction->customer_name ?: '-' }}</strong>
            </td>
            <td>
                <span class="muted">Tipe Pembeli</span>
                <strong>{{ $transaction->customer_type_name ?: '-' }}</strong>
            </td>
            <td>
                <span class="muted">Kasir</span>
                <strong>{{ $transaction->cashier?->name ?: '-' }}</strong>
            </td>
            <td class="right">
                <span class="muted">Status</span>
                <strong><span class="status {{ $statusClass }}">{{ $status }}</span></strong>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th class="product">Produk</th>
                <th class="price right">Harga Satuan</th>
                <th class="quantity right">Jumlah</th>
                <th class="subtotal right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($transaction->items as $item)
                <tr>
                    <td>{{ $item->product?->name ?: 'Produk tidak tersedia' }}</td>
                    <td class="right">{{ $rupiah($item->price) }}</td>
                    <td class="right">{{ $item->quantity }} {{ $item->unit }}</td>
                    <td class="right">{{ $rupiah($item->subTotal) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty muted">Tidak ada rincian produk.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr class="grand">
            <td>
                <strong>Total Transaksi</strong>
                <p class="muted">{{ $transaction->total_items }} unit</p>
            </td>
            <td class="amount right">{{ $rupiah($transaction->total_price) }}</td>
        </tr>
        @if ($transaction->paid_amount !== null)
            <tr><td>{{ $transaction->paymentLabel() }}</td><td class="right">{{ $rupiah($transaction->paid_amount) }}</td></tr>
            @if ($transaction->showsChange())
                <tr><td>Kembali</td><td class="right">{{ $rupiah($transaction->change_amount) }}</td></tr>
            @endif
        @endif
    </table>

    <p class="footer">Terima kasih atas kunjungan Anda. Semoga lekas sembuh.</p>

    @if ($publicUrl)
        <p class="online">Lihat nota online: <strong>{{ $publicUrl }}</strong></p>
    @endif
</body>
</html>
