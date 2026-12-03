{{-- Destruction report (Berita Acara Pemusnahan) of a stock out, A4. No
     prices: it is signed by the pharmacist and witnesses and may be shown to
     the authorities. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Berita Acara Pemusnahan {{ $event->number }}</title>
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
        .draft { color: #b42318; font-weight: bold; font-size: 8pt; margin-top: 3pt; }
        .paragraph { margin-bottom: 10pt; text-align: justify; }
        .lines { table-layout: fixed; margin-bottom: 8pt; }
        .lines thead { display: table-header-group; }
        .lines tr { page-break-inside: avoid; }
        .lines th { background: #e5efeb; text-align: left; font-size: 7.5pt; padding: 5pt 4pt; border: 1px solid #b9cdc6; }
        .lines td { border: 1px solid #dce7e3; padding: 5pt 4pt; vertical-align: top; overflow-wrap: break-word; font-size: 8.5pt; }
        .lines .right { text-align: right; }
        .no { width: 6%; } .product { width: 32%; } .batch { width: 16%; } .expire { width: 13%; }
        .quantity { width: 13%; } .note { width: 20%; }
        .totals { text-align: right; font-weight: bold; margin-bottom: 12pt; }
        .facts { margin-bottom: 12pt; }
        .facts td { padding: 2pt 0; vertical-align: top; }
        .facts .label { width: 28%; color: #4d665f; }
        .signatures { margin-top: 18pt; table-layout: fixed; page-break-inside: avoid; }
        .signatures td { padding: 0 8pt 18pt; text-align: center; vertical-align: top; }
        .signatures .role { font-weight: bold; }
        .signatures .space { height: 48pt; }
        .signatures .name { border-bottom: 1px solid #182a28; display: inline-block; min-width: 120pt; padding-bottom: 1pt; font-weight: bold; }
        .signatures .blank { color: #8fa8a0; }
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
        <h1>BERITA ACARA PEMUSNAHAN OBAT</h1>
        <p>Nomor: {{ $event->number }}</p>
        @if ($isDraft)
            <p class="draft">DRAFT — barang keluar ini belum diselesaikan, stok belum dikurangi</p>
        @endif
    </div>

    <p class="paragraph">
        Pada hari ini {{ $dayName }}, tanggal {{ $longDate }}, bertempat di
        {{ $disposal['place'] ?? $store['name'] }}, kami yang bertanda tangan di bawah ini
        telah melakukan pemusnahan obat dan perbekalan farmasi milik {{ $store['name'] }}
        sebagaimana tercantum dalam daftar berikut:
    </p>

    <table class="lines">
        <thead>
            <tr>
                <th class="no">No</th>
                <th class="product">Nama Obat / Barang</th>
                <th class="batch">No. Batch</th>
                <th class="expire">Kedaluwarsa</th>
                <th class="quantity right">Jumlah</th>
                <th class="note">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($lines as $index => $line)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $line->product?->name ?: 'Produk tidak tersedia' }}</td>
                    <td>{{ $line->batch_number ?: '-' }}</td>
                    <td>{{ $line->expire_date ? \Illuminate\Support\Carbon::parse($line->expire_date)->format('d/m/Y') : '-' }}</td>
                    <td class="right">{{ $number($line->quantity) }} {{ $line->product?->unit }}</td>
                    <td>{{ $line->note }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">Belum ada barang di daftar.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="totals">
        Total: {{ $number($lines->count()) }} batch,
        {{ $number($lines->pluck('product_id')->unique()->count()) }} jenis obat/barang,
        {{ $number($lines->sum('quantity')) }} satuan
    </p>

    <table class="facts">
        <tr>
            <td class="label">Cara pemusnahan</td>
            <td>: {{ $disposal['method'] ?? '................................................' }}</td>
        </tr>
        <tr>
            <td class="label">Tempat pemusnahan</td>
            <td>: {{ $disposal['place'] ?? $store['name'] }}</td>
        </tr>
        <tr>
            <td class="label">Tanggal pemusnahan</td>
            <td>: {{ $shortDate }}</td>
        </tr>
        @if ($event->note)
            <tr>
                <td class="label">Keterangan</td>
                <td>: {{ $event->note }}</td>
            </tr>
        @endif
    </table>

    <p class="paragraph">
        Demikian berita acara ini dibuat dengan sebenar-benarnya untuk dapat dipergunakan
        sebagaimana mestinya.
    </p>

    @php
        // The responsible pharmacist first, then each witness; three per row.
        $signers = collect([[
            'role' => 'Apoteker Penanggung Jawab',
            'name' => $disposal['pharmacist_name'] ?? null,
            'detail' => filled($disposal['pharmacist_license'] ?? null) ? 'SIPA: '.$disposal['pharmacist_license'] : null,
        ]])->concat($witnesses->map(fn ($witness, $index) => [
            'role' => 'Saksi '.($index + 1),
            'name' => $witness['name'],
            'detail' => $witness['position'] ?? null,
        ]));

        if ($witnesses->isEmpty()) {
            // Room for witnesses to sign by hand.
            $signers = $signers->concat([
                ['role' => 'Saksi 1', 'name' => null, 'detail' => null],
                ['role' => 'Saksi 2', 'name' => null, 'detail' => null],
            ]);
        }
    @endphp

    <table class="signatures">
        @foreach ($signers->chunk(3) as $row)
            <tr>
                @foreach ($row as $signer)
                    <td>
                        <p class="role">{{ $signer['role'] }}</p>
                        <div class="space"></div>
                        <p><span class="name">{!! filled($signer['name']) ? e($signer['name']) : '<span class="blank">(.................................)</span>' !!}</span></p>
                        @if ($signer['detail'])
                            <p class="muted">{{ $signer['detail'] }}</p>
                        @endif
                    </td>
                @endforeach
                @for ($i = $row->count(); $i < 3; $i++)
                    <td></td>
                @endfor
            </tr>
        @endforeach
    </table>

    <p class="muted">Dicetak {{ $printedAt->format('d/m/Y H:i') }} oleh {{ $printedBy }}</p>

    @unless ($forPdf)
        <script>window.addEventListener('load', () => window.print());</script>
    @endunless
</body>
</html>
