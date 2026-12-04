{{-- Count sheet of a stock opname, A4. Blind: it never shows the system
     stock; the counter writes the physical count in the empty column. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Lembar Hitung {{ $event->number }}</title>
    <style>
        @page { size: A4 portrait; margin: 24pt 24pt 34pt; }
        body { color: #182a28; font: 8.5pt/1.4 "DejaVu Sans", Arial, sans-serif; margin: 0; background: #fff; }
        table { border-collapse: collapse; width: 100%; }
        h1, p { margin: 0; }
        .header td { vertical-align: middle; }
        .logo { max-width: 110pt; max-height: 46pt; }
        .logo-cell { width: 1%; padding-right: 10pt; }
        .store-name { font-size: 13pt; font-weight: bold; color: #143e37; }
        .muted { color: #4d665f; font-size: 7.5pt; }
        .title { text-align: right; }
        .title h1 { font-size: 12pt; letter-spacing: .6pt; color: #143e37; }
        .accent { border-top: 2pt solid #143e37; margin: 10pt 0 8pt; height: 0; }
        .metadata { margin-bottom: 10pt; table-layout: fixed; }
        .metadata td { background: #f2f7f5; padding: 6pt 9pt; vertical-align: top; }
        .metadata strong { display: block; margin-top: 1pt; }
        .lines { table-layout: fixed; }
        .lines thead { display: table-header-group; }
        .lines tr { page-break-inside: avoid; }
        .lines th { background: #e5efeb; text-align: left; font-size: 7.5pt; padding: 5pt 4pt; }
        .lines td { border-bottom: 1px solid #dce7e3; padding: 6pt 4pt; vertical-align: top; overflow-wrap: break-word; }
        .lines tr.first td { border-top: 1px solid #b9cdc6; }
        .no { width: 5%; } .product { width: 31%; } .unit { width: 8%; } .batch { width: 17%; }
        .expire { width: 11%; } .count { width: 12%; } .note { width: 16%; }
        .box { border: 1px solid #8fa8a0; height: 13pt; }
        .expired { color: #b42318; font-weight: bold; }
        .tag { font-size: 6.5pt; color: #1d4ed8; }
        .pack { font-size: 6.5pt; color: #4d665f; }
        .signatures { margin-top: 24pt; table-layout: fixed; page-break-inside: avoid; }
        .signatures td { padding: 0 10pt; text-align: center; }
        .signatures .line { border-top: 1px solid #4d665f; margin-top: 42pt; padding-top: 3pt; }
        .toolbar { margin: 0 0 12pt; text-align: right; }
        .toolbar button { font: inherit; padding: 6pt 12pt; cursor: pointer; }
        @media print { .toolbar { display: none; } }
    </style>
    @unless ($forPdf)
        {{-- In the browser the page margins of @page do not apply; Dompdf reads
             "screen" rules too, so these stay out of the PDF. --}}
        <style>@media screen { body { padding: 24px; max-width: 1100px; margin: 0 auto; } }</style>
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
            <td class="title">
                <h1>LEMBAR HITUNG STOK OPNAME</h1>
                <p>{{ $event->number }}</p>
                <p class="muted">Tanggal {{ \Illuminate\Support\Carbon::parse($event->event_date)->format('d/m/Y') }}</p>
            </td>
        </tr>
    </table>

    <div class="accent"></div>

    <table class="metadata">
        <tr>
            <td>
                <span class="muted">Isi lembar</span>
                <strong>{{ $onlyUncounted ? 'Batch yang belum dihitung' : 'Semua batch di daftar hitung' }}</strong>
            </td>
            <td>
                <span class="muted">Jumlah baris</span>
                <strong>{{ $number($lines->count()) }} batch · {{ $number($lines->pluck('product_id')->unique()->count()) }} produk</strong>
            </td>
            <td>
                <span class="muted">Dicetak</span>
                <strong>{{ $printedAt->format('d/m/Y H:i') }} · {{ $printedBy }}</strong>
            </td>
        </tr>
        @if ($event->note)
            <tr><td colspan="3"><span class="muted">Catatan</span><strong>{{ $event->note }}</strong></td></tr>
        @endif
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th class="no">No</th>
                <th class="product">Produk</th>
                <th class="unit">Satuan</th>
                <th class="batch">No. Batch</th>
                <th class="expire">Kedaluwarsa</th>
                <th class="count">Jumlah Fisik</th>
                <th class="note">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @php $previousProduct = null; @endphp
            @forelse ($lines as $index => $line)
                @php
                    $firstOfProduct = $line->product_id !== $previousProduct;
                    $previousProduct = $line->product_id;
                    $expired = $line->expire_date && \Illuminate\Support\Carbon::parse($line->expire_date)->lt(today());
                @endphp
                <tr class="{{ $firstOfProduct ? 'first' : '' }}">
                    <td>{{ $index + 1 }}</td>
                    {{-- The product name only on its first batch, so batches read as a group. --}}
                    <td>
                        {{ $firstOfProduct ? ($line->product?->name ?: 'Produk tidak tersedia') : '' }}
                        {{-- Count in the base unit; the packages help convert. --}}
                        @if ($firstOfProduct && $line->product?->packageList())
                            <br><span class="pack">{{ collect($line->product->packageList())->map(fn ($package) => '1 '.$package['unit'].' = '.number_format($package['factor'], 0, ',', '.').' '.$line->product->unit?->name)->implode(', ') }}</span>
                        @endif
                    </td>
                    <td>{{ $firstOfProduct ? $line->product?->unit?->name : '' }}</td>
                    <td>
                        {{ $line->batch_number ?: '-' }}
                        @if ($line->is_new_batch)<br><span class="tag">batch baru</span>@endif
                    </td>
                    <td class="{{ $expired ? 'expired' : '' }}">
                        {{ $line->expire_date ? \Illuminate\Support\Carbon::parse($line->expire_date)->format('d/m/Y') : '-' }}
                    </td>
                    <td><div class="box"></div></td>
                    <td></td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Tidak ada batch untuk dihitung.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="signatures">
        <tr>
            <td><p class="line">Dihitung oleh</p></td>
            <td><p class="line">Diperiksa oleh</p></td>
        </tr>
    </table>

    @unless ($forPdf)
        <script>window.addEventListener('load', () => window.print());</script>
    @endunless
</body>
</html>
