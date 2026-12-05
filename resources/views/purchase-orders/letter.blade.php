{{-- Order letter (Surat Pesanan) of a purchase order, A4. No prices: the
     supplier's invoice has them. Signed by the pharmacist picked when the
     order was ordered. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat Pesanan {{ $order->number }}</title>
    <style>
        @page { size: A4 portrait; margin: 28pt 32pt 38pt; }
        body { color: #182a28; font: 9pt/1.5 "DejaVu Sans", Arial, sans-serif; margin: 0; background: #fff; }
        table { border-collapse: collapse; width: 100%; }
        h1, p { margin: 0; }
        .header td { vertical-align: middle; }
        .logo { max-width: 110pt; max-height: 46pt; }
        .logo-cell { width: 1%; padding-right: 10pt; }
        .store-name { font-size: 13pt; font-weight: bold; color: #143e37; }
        .muted { color: #4d665f; font-size: 7.5pt; }
        .accent { border-top: 2pt solid #143e37; margin: 10pt 0 14pt; height: 0; }
        .title { text-align: center; margin-bottom: 14pt; }
        .title h1 { font-size: 13pt; letter-spacing: .8pt; color: #143e37; text-decoration: underline; }
        .cancelled { color: #b42318; font-weight: bold; font-size: 8pt; margin-top: 3pt; }
        .paragraph { margin-bottom: 8pt; text-align: justify; }
        .facts { margin-bottom: 10pt; }
        .facts td { padding: 1pt 0; vertical-align: top; }
        .facts .label { width: 22%; color: #4d665f; }
        .lines { table-layout: fixed; margin: 4pt 0 10pt; }
        .lines thead { display: table-header-group; }
        .lines tr { page-break-inside: avoid; }
        .lines th { background: #e5efeb; text-align: left; font-size: 7.5pt; padding: 5pt 4pt; border: 1px solid #b9cdc6; }
        .lines td { border: 1px solid #dce7e3; padding: 5pt 4pt; vertical-align: top; overflow-wrap: break-word; font-size: 8.5pt; }
        .lines .right { text-align: right; }
        .no { width: 6%; } .product { width: 40%; } .quantity { width: 12%; } .unit { width: 14%; } .note { width: 28%; }
        .signature { margin-top: 18pt; page-break-inside: avoid; }
        .signature td { vertical-align: top; }
        .signature .box { width: 45%; text-align: center; }
        .signature .space { height: 52pt; }
        .signature .name { border-bottom: 1px solid #182a28; display: inline-block; min-width: 150pt; padding-bottom: 1pt; font-weight: bold; }
        .signature .blank { color: #8fa8a0; }
        .toolbar { margin: 0 0 12pt; text-align: right; }
        .toolbar button { font: inherit; padding: 6pt 12pt; cursor: pointer; }
        @media print { .toolbar { display: none; } }
    </style>
    @unless ($forPdf)
        {{-- In the browser the page margins of @page do not apply; Dompdf reads
             "screen" rules too, so these stay out of the PDF. --}}
        <style>@media screen { body { padding: 24px; max-width: 900px; margin: 0 auto; } }</style>
    @endunless
</head>
<body>
    @unless ($forPdf)
        <div class="toolbar"><button type="button" onclick="window.print()">Cetak</button></div>
    @endunless

    <table class="header">
        <tr>
            @if ($store['logo'])
                <td class="logo-cell"><img class="logo" src="{{ $store['logo'] }}" alt=""></td>
            @endif
            <td>
                <p class="store-name">{{ $store['name'] }}</p>
                @if ($store['address'])
                    <p class="muted">{{ $store['address'] }}</p>
                @endif
            </td>
        </tr>
    </table>

    <div class="accent"></div>

    <div class="title">
        <h1>SURAT PESANAN</h1>
        <p>Nomor: {{ $order->number }}</p>
        @if ($isCancelled)
            <p class="cancelled">DIBATALKAN — pesanan ini tidak berlaku</p>
        @endif
    </div>

    <p class="paragraph">Yang bertanda tangan di bawah ini:</p>

    <table class="facts">
        <tr>
            <td class="label">Nama</td>
            <td>: {{ $order->pharmacist_name ?: '................................................' }}</td>
        </tr>
        <tr>
            <td class="label">Jabatan</td>
            <td>: Apoteker</td>
        </tr>
        <tr>
            <td class="label">Nomor SIPA</td>
            <td>: {{ $order->pharmacist_license ?: '................................................' }}</td>
        </tr>
    </table>

    <p class="paragraph">Mengajukan pesanan obat dan perbekalan farmasi kepada:</p>

    <table class="facts">
        <tr>
            <td class="label">Nama PBF</td>
            <td>: {{ $supplier?->name ?: '-' }}</td>
        </tr>
        <tr>
            <td class="label">Alamat</td>
            <td>: {{ collect([$supplier?->address, $supplier?->regency?->name])->filter()->implode(', ') ?: '-' }}</td>
        </tr>
        @if ($supplier?->phone_number)
            <tr>
                <td class="label">Telepon</td>
                <td>: {{ $supplier->phone_number }}</td>
            </tr>
        @endif
    </table>

    <p class="paragraph">dengan rincian sebagai berikut:</p>

    <table class="lines">
        <thead>
            <tr>
                <th class="no">No</th>
                <th class="product">Nama Obat / Barang</th>
                <th class="quantity right">Jumlah</th>
                <th class="unit">Satuan</th>
                <th class="note">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($lines as $index => $line)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $line->product?->name ?: 'Produk tidak tersedia' }}</td>
                    <td class="right">{{ $number($line->quantity) }}</td>
                    <td>
                        {{ $line->unit ?: $line->product?->unit?->name }}
                        @if ($line->unit_factor > 1)
                            <span class="muted">(isi {{ $number($line->unit_factor) }} {{ $line->product?->unit?->name }})</span>
                        @endif
                    </td>
                    <td>{{ $line->note }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">Belum ada barang di daftar.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="paragraph">
        Obat dan perbekalan farmasi tersebut akan dipergunakan untuk keperluan pelayanan
        kefarmasian di {{ $store['name'] }}@if ($store['address']), {{ $store['address'] }}@endif.
    </p>

    @if ($order->note)
        <p class="paragraph">Catatan: {{ $order->note }}</p>
    @endif

    <table class="signature">
        <tr>
            <td></td>
            <td class="box">
                <p>{{ $longDate }}</p>
                <p>Pemesan,</p>
                <div class="space"></div>
                <p><span class="name">{!! filled($order->pharmacist_name) ? e($order->pharmacist_name) : '<span class="blank">(.................................)</span>' !!}</span></p>
                <p class="muted">SIPA: {{ $order->pharmacist_license ?: '................................' }}</p>
            </td>
        </tr>
    </table>

    <p class="muted" style="margin-top: 14pt">Dicetak {{ $printedAt->format('d/m/Y H:i') }} oleh {{ $printedBy }}</p>

    @unless ($forPdf)
        <script>window.addEventListener('load', () => window.print());</script>
    @endunless
</body>
</html>
