<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 38px 45px 48px; }
        body { color: #20242a; font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.5; }
        h1 { font-size: 18px; letter-spacing: .4px; margin: 0 0 18px; text-align: center; }
        h2 { font-size: 12px; margin: 18px 0 8px; }
        p { margin: 0 0 10px; text-align: justify; }
        .center { text-align: center; }
        .recipient { margin: 0 0 14px; }
        .meta { margin: 12px 0 14px; }
        .meta-row { display: table; margin: 2px 0; width: 100%; }
        .meta-label { display: table-cell; width: 135px; }
        .meta-value { display: table-cell; }
        table { border-collapse: collapse; margin: 8px 0 14px; width: 100%; }
        th { background: #e8edf2; font-weight: bold; text-align: left; }
        td, th { border: 1px solid #9aa2aa; padding: 6px; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .number { text-align: right; }
        .signature { margin-top: 24px; text-align: center; width: 190px; }
        .signature-name { font-weight: bold; margin-top: 48px; text-decoration: underline; }
        .footnote { border-top: 1px solid #9aa2aa; font-size: 9px; font-style: italic; margin-top: 25px; padding-top: 8px; }
    </style>
</head>
<body>
    <h1>DOKUMEN PERMINTAAN PEMBELIAN</h1>

    <div class="recipient"><strong>Kepada Yth.</strong><br>Bapak/Ibu Owner Power Gym</div>

    <p>Dengan hormat,</p>

    <p>Sehubungan dengan kebutuhan operasional dan ketersediaan persediaan barang di Power Gym, bersama ini kami mengajukan permintaan pembelian barang untuk memenuhi kebutuhan stok dan menunjang kelancaran kegiatan operasional.</p>

    <p>Adapun rincian barang yang kami ajukan adalah sebagai berikut:</p>

    <div class="meta">
        <div class="meta-row"><span class="meta-label"><strong>Nomor Permintaan:</strong></span><span class="meta-value">{{ $code }}</span></div>
        <div class="meta-row"><span class="meta-label"><strong>Tanggal Pengajuan:</strong></span><span class="meta-value">{{ $submittedAt }}</span></div>
        <div class="meta-row"><span class="meta-label"><strong>Diajukan Oleh:</strong></span><span class="meta-value">{{ $applicant }}</span></div>
        <div class="meta-row"><span class="meta-label"><strong>Status:</strong></span><span class="meta-value">{{ $statusLabel }}</span></div>
    </div>

    <h2>Rincian Barang yang Diminta</h2>
    <table>
        <thead>
            <tr><th style="width: 38px;">Nomor</th><th>Nama Produk</th><th>Kode Produk</th><th style="width: 90px;">Jumlah yang Diminta</th></tr>
        </thead>
        <tbody>
        @foreach($details as $index => $detail)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $detail->produk?->nama_produk ?? '—' }}</td>
                <td>{{ $detail->produk?->kode_produk ?? '—' }}</td>
                <td class="number">{{ $detail->jumlah_diminta }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <p><strong>Catatan / Alasan Permintaan:</strong><br>{{ $reason ?: '—' }}@if($note)<br>{{ $note }}@endif</p>

    <p>Demikian permintaan pembelian ini kami sampaikan. Besar harapan kami agar Bapak/Ibu Owner dapat meninjau dan memberikan keputusan atas permintaan tersebut.</p>

    <p>Atas perhatian dan persetujuan Bapak/Ibu, kami ucapkan terima kasih.</p>

    <div class="signature">
        Hormat kami,<br><br>
        <div class="signature-name">{{ $applicant }}</div>
        Admin Power Gym
    </div>

    <div class="footnote">Dokumen ini merupakan dokumen pengajuan permintaan pembelian dan belum menjadi persetujuan untuk melakukan pembelian barang.</div>
</body>
</html>
