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
        .status { border: 1px solid #65717d; margin: 12px 0; padding: 8px; }
        .signature { margin-top: 24px; text-align: center; width: 190px; }
        .signature-name { font-weight: bold; margin-top: 48px; text-decoration: underline; }
        .footnote { border-top: 1px solid #9aa2aa; font-size: 9px; font-style: italic; margin-top: 25px; padding-top: 8px; }
    </style>
</head>
<body>
    <h1>DOKUMEN PERSETUJUAN PERMINTAAN PEMBELIAN</h1>

    <div class="recipient"><strong>Kepada Yth.</strong><br>Admin Power Gym</div>

    <p>Dengan hormat,</p>

    <p>Menindaklanjuti dokumen permintaan pembelian dengan nomor <strong>{{ $code }}</strong> yang diajukan pada tanggal <strong>{{ $submittedAt }}</strong>, bersama ini kami menyampaikan hasil pemeriksaan dan keputusan atas permintaan pembelian tersebut.</p>

    <p>Setelah dilakukan peninjauan terhadap kebutuhan dan jumlah barang yang diajukan, berikut merupakan rincian keputusan persetujuan:</p>

    <div class="meta">
        <div class="meta-row"><span class="meta-label"><strong>Nomor Permintaan:</strong></span><span class="meta-value">{{ $code }}</span></div>
        <div class="meta-row"><span class="meta-label"><strong>Tanggal Pengajuan:</strong></span><span class="meta-value">{{ $submittedAt }}</span></div>
        <div class="meta-row"><span class="meta-label"><strong>Diajukan Oleh:</strong></span><span class="meta-value">{{ $applicant }}</span></div>
        <div class="meta-row"><span class="meta-label"><strong>Diputuskan Oleh:</strong></span><span class="meta-value">{{ $approver }}</span></div>
        <div class="meta-row"><span class="meta-label"><strong>Tanggal Keputusan:</strong></span><span class="meta-value">{{ $decidedAt }}</span></div>
    </div>

    <h2>Rincian Keputusan Persetujuan</h2>
    <table>
        <thead>
            <tr><th style="width: 38px;">Nomor</th><th>Nama Produk</th><th style="width: 78px;">Jumlah Diminta</th><th style="width: 88px;">Jumlah Disetujui</th><th>Keterangan</th></tr>
        </thead>
        <tbody>
        @foreach($details as $index => $item)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $item['detail']->produk?->nama_produk ?? '—' }}</td>
                <td class="number">{{ $item['requested'] }}</td>
                <td class="number">{{ $item['approved'] }}</td>
                <td>{{ $item['decisionLabel'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="status"><strong>Status Permintaan:</strong> {{ $approvalStatus }}</div>

    <p><strong>Catatan Pengajuan Admin:</strong><br>{{ $requestNote ?: '—' }}</p>
    <p><strong>Catatan Owner:</strong><br>{{ $approvalNote ?: '—' }}</p>

    <p>Demikian dokumen persetujuan ini diterbitkan sebagai bukti bahwa permintaan pembelian telah melalui proses pemeriksaan dan pengambilan keputusan oleh Owner.</p>

    <p>Admin dapat melanjutkan proses pembelian stok berdasarkan jumlah barang yang telah disetujui. Pembelian tidak diperkenankan melebihi jumlah yang tercantum dalam dokumen persetujuan ini.</p>

    <p>Atas perhatian dan kerja samanya, kami ucapkan terima kasih.</p>

    <div class="signature">
        Hormat kami,<br><br>
        <div class="signature-name">{{ $approver }}</div>
        Owner Power Gym
    </div>

    <div class="footnote">Dokumen ini merupakan bukti keputusan persetujuan permintaan pembelian dan menjadi acuan jumlah barang yang dapat dibeli.</div>
</body>
</html>
