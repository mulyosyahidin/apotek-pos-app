{{-- Online receipt (/n/<code>) and its PDF (/n/<code>/pdf): an ordinary
     detail page, not styled like the printed receipt. Public, so no phone
     number and a masked customer name. Self-contained (inline CSS, logo as
     data URI, no external requests), since it is served from its own domain.

     The same template renders the PDF (Dompdf), so the layout uses tables and
     plain colours; dark mode, the phone layout and the download button are
     for the web page only. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Detail Nota {{ $transaction->invoice_number }} · {{ $store['name'] }}</title>
    <style>
        @if ($forPdf)
            @page { margin: 36pt 40pt; }
        @endif
        * { box-sizing: border-box; }
        body { margin: 0; background: #ffffff; color: #13221f; }
        main { max-width: 760px; margin: 0 auto; }
        @if ($forPdf)
            body { font: 10pt/1.45 "DejaVu Sans", sans-serif; }
            /* Dompdf's own styles give some elements a serif font; DejaVu
               has no 600 weight, so headings and table headers use bold. */
            h1, h2, th, td, p, span, div, strong { font-family: "DejaVu Sans", sans-serif; }
        @else
            body { font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
            main { padding: 24px 16px 48px; }
        @endif
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .store { border-bottom: 1px solid #e3e9e7; }
        .store td { padding: 0 0 14px; vertical-align: middle; }
        .store .logo-cell { width: 56px; padding-right: 12px; }
        .store img { width: 44px; height: 44px; }
        .store-name { display: block; color: #0e4d43; font-weight: bold; font-size: 1.07em; }
        .store-address { color: #5b6b67; font-size: 0.87em; }
        .heading td { padding-top: 22px; vertical-align: bottom; }
        h1 { margin: 0 0 2px; font-size: 1.47em; }
        .sub { margin: 0; color: #5b6b67; font-size: 0.93em; }
        .download { text-align: right; }
        .download a {
            display: inline-block; padding: 8px 14px; border-radius: 8px;
            background: #0e4d43; color: #ffffff; font-weight: 600; font-size: 14px; text-decoration: none;
        }
        .info { margin: 18px 0 26px; }
        .info td { width: 50%; padding: 6px 16px 6px 0; }
        .label { display: block; color: #5b6b67; font-size: 0.87em; }
        .value { display: block; font-weight: bold; }
        .badge { background: #e3f3ec; color: #145646; font-weight: bold; font-size: 0.8em; padding: 2px 10px; border-radius: 999px; }
        h2 { margin: 0 0 8px; font-size: 1.07em; }
        .items th { background: #f4f7f6; color: #5b6b67; font-weight: bold; text-align: left; padding: 8px 10px; font-size: 0.93em; }
        .items td { border-bottom: 1px solid #e3e9e7; padding: 10px; }
        .num { text-align: right; white-space: nowrap; }
        .items th.num { text-align: right; }
        .name { font-weight: bold; }
        .price { color: #5b6b67; font-size: 0.87em; }
        .summary { width: 300px; margin: 14px 0 0 auto; }
        .summary td { padding: 4px 0; }
        .summary .total td { font-size: 1.2em; font-weight: bold; border-top: 1px solid #e3e9e7; padding-top: 8px; }
        .footer { margin-top: 34px; padding-top: 14px; border-top: 1px solid #e3e9e7; color: #5b6b67; font-size: 0.87em; }

        @unless ($forPdf)
            .name { overflow-wrap: anywhere; }
            .download a:hover { background: #0b3f37; }
            @media (max-width: 480px) {
                .info td { display: block; width: 100%; }
                .summary { width: 100%; }
            }
            @media (prefers-color-scheme: dark) {
                body { background: #0f1816; color: #eef4f2; }
                .store, .items td, .summary .total td, .footer { border-color: #26332f; }
                .store-name { color: #6fd3ae; }
                .store-address, .sub, .label, .price, .footer, .items th { color: #a3b4af; }
                .items th { background: #16211e; }
                .badge { background: #1b302a; color: #8be0bf; }
                .download a { background: #6fd3ae; color: #0f1816; }
            }
        @endunless
    </style>
</head>
<body>
<main>
    <table class="store">
        <tr>
            @if ($store['logo'])
                <td class="logo-cell"><img src="{{ $store['logo'] }}" alt=""></td>
            @endif
            <td>
                <span class="store-name">{{ $store['name'] }}</span>
                @if ($store['address'])
                    <span class="store-address">{{ $store['address'] }}</span>
                @endif
            </td>
        </tr>
    </table>

    <table class="heading">
        <tr>
            <td>
                <h1>Detail Nota</h1>
                <p class="sub">{{ $transaction->invoice_number }}</p>
            </td>
            @unless ($forPdf)
                <td class="download">
                    <a href="{{ $downloadPath }}" download>Unduh PDF</a>
                </td>
            @endunless
        </tr>
    </table>

    <table class="info">
        <tr>
            <td>
                <span class="label">Tanggal</span>
                <span class="value">{{ \Illuminate\Support\Carbon::parse($transaction->date)->format('d/m/Y H:i') }}</span>
            </td>
            <td>
                <span class="label">Status</span>
                <span class="value"><span class="badge">Lunas</span></span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="label">Pelanggan</span>
                <span class="value">{{ $customerName }}</span>
            </td>
            <td>
                @if ($transaction->customer_type_name)
                    <span class="label">Tipe Pembeli</span>
                    <span class="value">{{ $transaction->customer_type_name }}</span>
                @endif
            </td>
        </tr>
    </table>

    <h2>Daftar Obat</h2>
    <table class="items">
        <thead>
            <tr>
                <th>Nama Obat</th>
                <th class="num">Jumlah</th>
                <th class="num">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($transaction->items as $item)
                <tr>
                    <td>
                        <div class="name">{{ $item->product?->name ?: 'Produk tidak tersedia' }}</div>
                        <div class="price">{{ $rupiah($item->price) }} / {{ $item->unit }}</div>
                    </td>
                    <td class="num">{{ $item->quantity }} {{ $item->unit }}</td>
                    <td class="num">{{ $rupiah($item->subTotal) }}</td>
                </tr>
            @empty
                <tr><td colspan="3">Tidak ada rincian obat.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="summary">
        <tr><td>Jumlah barang</td><td class="num">{{ $transaction->total_items }}</td></tr>
        <tr class="total"><td>Total</td><td class="num">{{ $rupiah($transaction->total_price) }}</td></tr>
        @if ($transaction->paid_amount !== null)
            <tr><td>{{ $transaction->paymentLabel() }}</td><td class="num">{{ $rupiah($transaction->paid_amount) }}</td></tr>
            @if ($transaction->showsChange())
                <tr><td>Kembali</td><td class="num">{{ $rupiah($transaction->change_amount) }}</td></tr>
            @endif
        @endif
    </table>

    <p class="footer">
        Detail nota pembelian di {{ $store['name'] }}. Jangan bagikan link ini ke orang lain.
    </p>
</main>
</body>
</html>
