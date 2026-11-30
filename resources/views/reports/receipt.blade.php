<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Nota Transaksi #{{ $transaction->id }}</title>
    <style>
        @page { margin: 26pt 26pt 35pt; }
        body { color: #182a28; font: 9pt/1.45 "DejaVu Sans", sans-serif; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        h1, p { margin: 0; }
        .header { background: #143e37; color: #fff; padding: 15pt 16pt; }
        .header h1 { font-size: 19pt; font-weight: bold; }
        .header p { color: #d5eee7; margin-top: 3pt; }
        .header td { vertical-align: middle; }
        .status { background: #e2f3ec; color: #145646; font-weight: bold; padding: 4pt 8pt; }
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
        .total { background: #e5efeb; margin-top: 12pt; page-break-inside: avoid; }
        .total td { padding: 9pt 10pt; vertical-align: middle; }
        .amount { font-size: 14pt; font-weight: bold; }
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
        $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 2, ',', '.');
    @endphp

    <div class="header">
        <table>
            <tr>
                <td>
                    <h1>Nota Transaksi</h1>
                    <p>#{{ $transaction->id }} &nbsp; | &nbsp; {{ \Illuminate\Support\Carbon::parse($transaction->date)->format('d/m/Y H:i') }}</p>
                </td>
                <td class="right"><span class="status {{ $statusClass }}">{{ $status }}</span></td>
            </tr>
        </table>
    </div>

    <table class="metadata">
        <tr>
            <td>
                <span class="muted">Pelanggan</span>
                <strong>{{ $transaction->customer_name ?: '-' }}</strong>
            </td>
            <td>
                <span class="muted">Kasir</span>
                <strong>{{ $transaction->cashier?->name ?: '-' }}</strong>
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

    <table class="total">
        <tr>
            <td>
                <strong>Total Transaksi</strong>
                <p class="muted">{{ $transaction->total_items }} unit</p>
            </td>
            <td class="amount right">{{ $rupiah($transaction->total_price) }}</td>
        </tr>
    </table>
</body>
</html>
