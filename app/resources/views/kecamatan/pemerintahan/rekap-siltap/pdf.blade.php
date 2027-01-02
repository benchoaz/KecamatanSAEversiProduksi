<!DOCTYPE html>
<html>
<head>
    <title>Rekapitulasi Siltap Kecamatan</title>
    <style>
        @page { margin: 1cm; }
        body { font-family: 'Arial', sans-serif; font-size: 11pt; line-height: 1.3; color: #000; }
        
        /* Surat Pengantar Style */
        .kop-surat { text-align: center; border-bottom: 3px solid #000; padding-bottom: 10px; margin-bottom: 20px; position: relative; }
        .kop-surat img { position: absolute; left: 0; top: 0; width: 70px; }
        .kop-surat h2 { margin: 0; font-size: 14pt; font-weight: bold; }
        .kop-surat h1 { margin: 0; font-size: 16pt; font-weight: bold; }
        .kop-surat p { margin: 0; font-size: 10pt; }
        
        .nomor-surat { margin-top: 20px; margin-bottom: 20px; }
        .nomor-surat table { border: none; }
        .nomor-surat td { border: none; padding: 1px; vertical-align: top; }
        
        .tujuan-surat { margin-left: 50%; margin-bottom: 30px; }
        
        .isi-surat { text-align: justify; margin-bottom: 30px; }
        
        /* Table Style */
        .page-break { page-break-after: always; }
        .judul-halaman { text-align: center; font-weight: bold; font-size: 12pt; margin-bottom: 20px; text-transform: uppercase; }
        
        table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        table.data-table th, table.data-table td { border: 1px solid #000; padding: 5px; font-size: 9pt; }
        table.data-table th { background-color: #e9e9e9; text-align: center; font-weight: bold; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        
        .ttd-container { width: 100%; margin-top: 30px; }
        .ttd-box { width: 250px; float: right; text-align: center; }
        .ttd-space { height: 60px; }
    </style>
</head>
<body>
    @php
        $profile = appProfile();
        $parentUpper = strtoupper($profile->parent_region_name);
        $kecShort = $profile->short_region_name;
        $kecUpper = strtoupper($kecShort);
        $kecFullUpper = strtoupper($profile->full_region_name ?: 'KECAMATAN '.$kecShort);
        $leaderName = $profile->leader_name ?: '..........................';
        $leaderTitle = strtoupper($profile->leader_title ?: 'CAMAT '.$kecUpper);
        $officeAddress = $profile->address ?: 'Kantor '.$profile->full_region_name;
        $officePhone = $profile->phone ?: '-';
        $officeEmail = $profile->email ?? null;
    @endphp
    <!-- Page 1: Surat Pengantar -->
    <div class="kop-surat">
        @if(!empty($profile->logo_path) && file_exists(public_path('storage/' . $profile->logo_path)))
            <img src="{{ public_path('storage/' . $profile->logo_path) }}">
        @endif
        <h2>PEMERINTAH {{ $parentUpper }}</h2>
        <h1>{{ $kecFullUpper }}</h1>
        <p>{{ $officeAddress }}</p>
        <p>Telp: {{ $officePhone }}@if($officeEmail) · e-mail: {{ $officeEmail }}@endif</p>
    </div>

    <div style="text-align: right; margin-bottom: 20px;">
        {{ $kecShort }}, {{ date('d F Y') }}
    </div>

    <div class="nomor-surat">
        <table>
            <tr><td width="80">Nomor</td><td>: 400.10/ &nbsp;&nbsp;&nbsp;&nbsp;&nbsp; /{{ date('Y') }}</td></tr>
            <tr><td>Sifat</td><td>: Penting</td></tr>
            <tr><td>Lampiran</td><td>: 1 (satu) Berkas</td></tr>
            <tr><td>Perihal</td><td>: Rekapitulasi Siltap Bulan {{ date('F Y') }}</td></tr>
        </table>
    </div>

    <div class="tujuan-surat">
        Yth. Sdr. Kepala Dinas Pemberdayaan<br>
        Masyarakat dan Desa<br>
        {{ $profile->parent_region_name }}<br>
        di -<br>
        <strong><u>T E M P A T</u></strong>
    </div>

    <div class="isi-surat">
        <p>Bersama ini disampaikan dengan hormat Daftar Rekapitulasi Siltap Perangkat Desa Se-{{ $profile->full_region_name ?: 'Kecamatan '.$kecShort }} Bulan {{ date('F Y') }} sebagaimana terlampir.</p>
        <p>Demikian untuk menjadi periksa.</p>
    </div>

    <div class="ttd-container">
        <div class="ttd-box">
            <p><strong>{{ $leaderTitle }}</strong></p>
            <div class="ttd-space"></div>
            <p><strong><u>{{ $leaderName }}</u></strong></p>
            <p>Pembina Tingkat I</p>
            <p>NIP. {{ $profile->camat_nip ?? '..........................' }}</p>
        </div>
        <div style="clear: both;"></div>
    </div>

    <div class="page-break"></div>

    <!-- Page 2: Tabel Rekapitulasi -->
    <div class="judul-halaman">
        SILTAP PERANGKAT DESA SE - KEC. {{ $kecUpper }}<br>
        BULAN {{ strtoupper(date('F')) }} &nbsp;&nbsp; TAHUN ANGGARAN {{ date('Y') }}
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th width="30">NO</th>
                <th>DESA</th>
                <th>NO REKENING DESA</th>
                <th>PAGU SILTAP</th>
                <th>SILTAP BULAN {{ strtoupper(date('F')) }}</th>
                <th>KETERANGAN</th>
            </tr>
            <tr style="background-color: #f9f9f9; font-size: 7pt;">
                <th style="font-size: 8pt;">1</th>
                <th style="font-size: 8pt;">2</th>
                <th style="font-size: 8pt;">3</th>
                <th style="font-size: 8pt;">4</th>
                <th style="font-size: 8pt;">5</th>
                <th style="font-size: 8pt;">6</th>
            </tr>
        </thead>
        <tbody>
            @foreach($desas as $index => $desa)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td style="text-transform: uppercase;">{{ $desa->nama_desa }}</td>
                    <td class="text-center">{{ $desa->rekening_desa ?? '-' }}</td>
                    <td class="text-right">{{ number_format($desa->pagu_siltap ?? 0, 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($desa->total_siltap ?? 0, 0, ',', '.') }}</td>
                    <td style="font-size: 8pt;">
                        KADES {{ $desa->kades_count }} ORANG<br>
                        SEKDES {{ $desa->sekdes_count }} ORANG<br>
                        PERANGKAT {{ $desa->staff_count }} ORANG
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr style="font-weight: bold; background-color: #e9e9e9;">
                <td colspan="3" class="text-center">TOTAL</td>
                <td class="text-right">{{ number_format($desas->sum('pagu_siltap'), 0, ',', '.') }}</td>
                <td class="text-right">{{ number_format($desas->sum('total_siltap'), 0, ',', '.') }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <div class="ttd-container">
        <div class="ttd-box">
            <div class="ttd-space"></div>
            <p><strong>{{ $leaderTitle }}</strong></p>
            <div class="ttd-space"></div>
            <p><strong><u>{{ $leaderName }}</u></strong></p>
            <p>Pembina Tingkat I</p>
            <p>NIP. {{ $profile->camat_nip ?? '..........................' }}</p>
        </div>
        <div style="clear: both;"></div>
    </div>
</body>
</html>
