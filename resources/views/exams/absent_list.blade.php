<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Absen Tidak Ikut Ujian — {{ $exam->title }} | {{ $settings['school_name'] }}</title>
  <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
  <link rel="shortcut icon" type="image/png" href="{{ asset('favicon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400..800&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: "Bricolage Grotesque", sans-serif;
      color: #000000;
      background: #f3f4f6;
      font-size: 9.5pt;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
    .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; }

    .toolbar {
      position: sticky;
      top: 0;
      z-index: 20;
      background: #ffffff;
      border-bottom: 1px solid #e5e5e5;
      padding: 12px 20px;
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      justify-content: space-between;
      gap: 12px;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);
    }
    .toolbar-form {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      gap: 10px;
      flex: 1;
    }
    .field { display: flex; flex-direction: column; gap: 3px; flex: 1; min-width: 150px; max-width: 240px; }
    .field label { font-size: 11px; font-weight: 600; color: #4b5563; }
    .field select {
      width: 100%;
      border: 1px solid #d1d5db;
      border-radius: 6px;
      padding: 6px 9px;
      font-size: 12.5px;
      font-family: inherit;
      background: #ffffff;
    }
    .toolbar-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 7px 13px;
      border-radius: 6px;
      font-size: 12.5px;
      font-weight: 600;
      font-family: inherit;
      text-decoration: none;
      cursor: pointer;
      border: 1px solid #d1d5db;
      background: #ffffff;
      color: #111827;
    }
    .btn:hover { background: #f9fafb; }
    .btn-primary { background: #2563eb; border-color: #2563eb; color: #ffffff; }
    .btn-primary:hover { background: #1d4ed8; }

    .pages-wrap { padding: 18px; display: flex; flex-direction: column; align-items: center; gap: 18px; }
    .sheet {
      width: 210mm;
      min-height: 297mm;
      padding: 10mm 12mm;
      background: #ffffff;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }

    .kop {
      display: flex;
      align-items: center;
      gap: 3.5mm;
      padding-bottom: 2.5mm;
      border-bottom: 2px solid #000000;
    }
    .kop-logo { width: 13mm; height: 13mm; object-fit: contain; flex-shrink: 0; }
    .kop-text { flex: 1; text-align: left; line-height: 1.18; }
    .kop-prov { font-size: 8.5pt; font-weight: 600; text-transform: uppercase; letter-spacing: 0.3px; }
    .kop-dinas { font-size: 9pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
    .kop-school { font-size: 12pt; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; }

    .doc-title {
      text-align: center;
      margin: 4mm 0 3.5mm;
      line-height: 1.25;
    }
    .doc-title-main { font-size: 11.5pt; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; }
    .doc-title-sub { font-size: 9.5pt; font-weight: 700; text-transform: uppercase; }
    .doc-title-year { font-size: 8.5pt; font-weight: 600; text-transform: uppercase; }

    .meta-box {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
      border: 1px solid #000000;
      padding: 2.5mm 3.5mm;
      margin-bottom: 3.5mm;
      background: #f9fafb;
      font-size: 8.5pt;
    }
    .pill {
      display: inline-block;
      padding: 0.6mm 2mm;
      border: 0.8px solid #000000;
      border-radius: 3px;
      font-size: 7.5pt;
      font-weight: 700;
      background: #ffffff;
    }
    .pill-absent { background: #fee2e2; border-color: #991b1b; color: #7f1d1d; }

    table.print-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 8.5pt;
    }
    table.print-table thead { display: table-header-group; }
    table.print-table tr { break-inside: avoid; }
    table.print-table th, table.print-table td {
      border: 0.75px solid #000000;
      padding: 1.5mm 2mm;
      text-align: left;
    }
    table.print-table th {
      background: #f3f4f6;
      font-weight: 700;
      text-align: center;
    }
    table.print-table td.ctr { text-align: center; }

    @page { size: A4 portrait; margin: 8mm; }
    @media print {
      body { background: #ffffff; }
      .no-print { display: none !important; }
      .pages-wrap { padding: 0; gap: 0; }
      .sheet { width: 100%; min-height: auto; padding: 0; box-shadow: none; }
    }
  </style>
</head>
<body>
  @php
    $schoolNameUpper = strtoupper($settings['school_name'] ?: 'SMAN 1 MALINGPING');
    $activityNameUpper = strtoupper($settings['activity_name'] ?: 'KEGIATAN UJIAN');
  @endphp

  <div class="toolbar no-print">
    <form method="GET" action="{{ route('exams.absent-list', $exam) }}" class="toolbar-form">
      <div class="field">
        <label>Filter Kelas</label>
        <select name="kelas" onchange="this.form.submit()">
          <option value="">Semua Kelas</option>
          @foreach($classes as $c)
            <option value="{{ $c }}" {{ $kelas === $c ? 'selected' : '' }}>{{ $c }}</option>
          @endforeach
        </select>
      </div>
      <div class="field">
        <label>Filter Ruang</label>
        <select name="ruang" onchange="this.form.submit()">
          <option value="">Semua Ruang</option>
          @foreach($rooms as $r)
            <option value="{{ $r }}" {{ $ruang === $r ? 'selected' : '' }}>{{ $r }}</option>
          @endforeach
        </select>
      </div>
      <button type="submit" class="btn btn-primary">Terapkan</button>
      @if($kelas !== '' || $ruang !== '')
        <a href="{{ route('exams.absent-list', $exam) }}" class="btn">Reset</a>
      @endif
    </form>

    <div class="toolbar-actions">
      <a href="{{ route('exams.monitor', $exam) }}" class="btn">Kembali</a>
      <button type="button" onclick="window.print()" class="btn btn-primary">Cetak / Simpan PDF (Ctrl+P)</button>
    </div>
  </div>

  <div class="pages-wrap">
    <section class="sheet">
      <header class="kop">
        @if(!empty($settings['school_logo_path']))
          <img src="{{ asset('uploads/soal/' . $settings['school_logo_path']) }}" alt="Logo" class="kop-logo">
        @endif
        <div class="kop-text">
          <div class="kop-prov">PEMERINTAH PROVINSI BANTEN</div>
          <div class="kop-dinas">DINAS PENDIDIKAN DAN KEBUDAYAAN</div>
          <div class="kop-school">{{ $schoolNameUpper }}</div>
        </div>
      </header>

      <div class="doc-title">
        <div class="doc-title-main">DAFTAR SISWA TIDAK IKUT UJIAN</div>
        <div class="doc-title-sub">{{ $activityNameUpper }}</div>
        <div class="doc-title-year">TAHUN AJARAN {{ strtoupper($settings['academic_year'] ?: '2026/2027') }}</div>
      </div>

      <div class="meta-box">
        <div>
          <strong>{{ $exam->title }}</strong> ({{ $exam->subject->name ?? '-' }})<br>
          <span>{{ $exam->start_at->translatedFormat('l, d M Y · H:i') }} – {{ $exam->end_at->translatedFormat('H:i') }} WIB</span>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <span class="pill mono">Target: {{ $stats['target'] }}</span>
          <span class="pill mono">Hadir: {{ $stats['present'] }}</span>
          <span class="pill pill-absent mono">Tidak Ikut: {{ $stats['absent'] }}</span>
        </div>
      </div>

      @if($absentStudents->isEmpty())
        <p style="text-align:center; padding: 10mm 0; font-size: 9.5pt; color: #166534;">Seluruh siswa pada filter ini sudah mengikuti ujian.</p>
      @else
        <table class="print-table">
          <thead>
            <tr>
              <th style="width:9mm;">No</th>
              <th style="width:22mm;">NIS</th>
              <th style="width:26mm;">NISN</th>
              <th>Nama Lengkap</th>
              <th style="width:18mm;">Kelas</th>
              <th style="width:18mm;">Ruang</th>
              <th style="width:14mm;">Meja</th>
              <th style="width:25mm;">Status</th>
            </tr>
          </thead>
          <tbody>
            @foreach($absentStudents as $i => $st)
            <tr>
              <td class="ctr mono">{{ $i + 1 }}</td>
              <td class="ctr mono">{{ $st->nis }}</td>
              <td class="ctr mono">{{ $st->nisn ?: '-' }}</td>
              <td><strong>{{ $st->name }}</strong></td>
              <td class="ctr">{{ $st->kelas }}</td>
              <td class="ctr">{{ $st->ruang ?: '-' }}</td>
              <td class="ctr mono">{{ $st->seat_number ? str_pad((string) $st->seat_number, 2, '0', STR_PAD_LEFT) : '-' }}</td>
              <td class="ctr">Tidak Ikut Ujian</td>
            </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </section>
  </div>
</body>
</html>
