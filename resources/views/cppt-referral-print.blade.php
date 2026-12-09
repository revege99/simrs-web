<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Surat Rujukan FKTP - {{ $referral->noKunjungan }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #17212a; background: #eef2f5; }
        .toolbar { display: flex; justify-content: flex-end; max-width: 186mm; margin: 12px auto; padding: 0 12px; }
        button { padding: 8px 14px; border: 0; border-radius: 6px; background: #0f766e; color: white; cursor: pointer; font: 600 14px system-ui; }
        button:focus-visible { outline: 2px solid #0f766e; outline-offset: 3px; }
        main { max-width: 186mm; margin: 0 auto 20px; padding: 6mm; border: 1px solid #555; background: white; font: 10.5pt/1.3 "Times New Roman", serif; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 6mm; }
        header img { width: 54mm; max-width: 48%; max-height: 16mm; object-fit: contain; object-position: left; }
        header p { text-align: right; }
        h1, h2 { text-align: center; margin: 4mm 0 2mm; font-size: 14pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { vertical-align: top; text-align: left; padding: 1mm 1.5mm; overflow-wrap: anywhere; }
        th { width: 33%; font-weight: normal; }
        .identity { border: 1px solid #555; }
        .signature { display: grid; grid-template-columns: 1.6fr 1fr; gap: 4mm; margin-top: 4mm; break-inside: avoid; }
        .doctor { text-align: center; }
        .doctor strong { display: block; margin-top: 12mm; }
        .return { border-top: 1px solid #555; margin-top: 5mm; break-inside: avoid; }
        .return td { width: 50%; }
        .blank { border-bottom: 1px dotted #777; }
        @media print {
            body { background: white; }
            .toolbar { display: none; }
            main { max-width: none; margin: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>
    <main>
        <header>
            <img src="{{ asset('bpjs-kesehatan.png') }}" alt="BPJS Kesehatan">
            <p><strong>{{ $facility->nama_instansi }}</strong><br>{{ $facility->kabupaten ?: '—' }}</p>
        </header>

        <h1>Surat Rujukan FKTP</h1>
        <table class="identity">
            <tr><th scope="row">No. Rujukan</th><td>{{ $referral->noKunjungan }}</td></tr>
            <tr><th scope="row">Puskesmas / Dokter Keluarga</th><td>{{ $facility->nama_instansi }} @if (filled($facility->kode_ppk)) ({{ $facility->kode_ppk }}) @endif</td></tr>
            <tr><th scope="row">Kabupaten / Kota</th><td>{{ $facility->kabupaten ?: '—' }}</td></tr>
        </table>

        <p>Kepada Yth. TS Dokter <strong>{{ $referral->nmSubSpesialis ?: '—' }}</strong><br>di {{ $referral->nmPPK ?: '—' }}</p>
        <p>Mohon pemeriksaan dan penanganan lebih lanjut untuk pasien berikut.</p>
        <table>
            <tr><th scope="row">Nama</th><td>{{ $referral->patient_name }}</td></tr>
            <tr><th scope="row">No. Kartu BPJS</th><td>{{ $referral->noKartu ?: '—' }}</td></tr>
            <tr><th scope="row">Umur / Tanggal Lahir</th><td>{{ $referral->umurdaftar }} {{ $referral->sttsumur }} / {{ $referral->birth_date ?: '—' }}</td></tr>
            <tr><th scope="row">Jenis Kelamin</th><td>{{ $referral->sex ?: '—' }}</td></tr>
            <tr><th scope="row">Diagnosis</th><td>{{ $referral->nmDiag1 ?: '—' }}</td></tr>
            @if (filled($referral->alasanTACC))
                <tr><th scope="row">Alasan TACC</th><td>{{ $referral->alasanTACC }}</td></tr>
            @endif
        </table>

        <div class="signature">
            <div>
                <p>Atas bantuannya, diucapkan terima kasih.</p>
                <p>Tanggal Rencana Berkunjung: {{ $referral->tglEstRujuk ?: '—' }}<br>Jadwal Praktik: {{ $referral->jadwalFaskes ?: '—' }}</p>
                @if ($validUntil !== null)
                    <p>Surat rujukan berlaku untuk 1 (satu) kali kunjungan sampai dengan {{ $validUntil }}.</p>
                @endif
            </div>
            <p class="doctor">Salam Sejawat, {{ $referral->tglDaftar }}<strong>{{ $referral->doctor_name ?: '—' }}</strong></p>
        </div>

        <section class="return" aria-labelledby="rujukan-balik">
            <h2 id="rujukan-balik">Surat Rujukan Balik</h2>
            <p>Teman Sejawat Yth.<br>Mohon kontrol selanjutnya untuk pasien berikut.</p>
            <table>
                <tr><th scope="row">Nama</th><td>{{ $referral->patient_name }}</td></tr>
                <tr><th scope="row">Diagnosis</th><td class="blank">&nbsp;</td></tr>
                <tr><th scope="row">Terapi</th><td class="blank">&nbsp;</td></tr>
            </table>
            <p>Tindak lanjut yang dianjurkan</p>
            <table>
                <tr><td>□ Pengobatan dengan obat-obatan</td><td>□ Perlu rawat inap</td></tr>
                <tr><td>□ Kontrol kembali, tanggal ……………………</td><td>□ Konsultasi</td></tr>
                <tr><td>□ Lain-lain …………………………………</td><td class="doctor">Dokter RS<br><br><br>(………………………………)</td></tr>
            </table>
        </section>
    </main>
</body>
</html>
