<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Rekap Siswa Tidak Ikut Ujian | {{ $settings['school_name'] }}</title>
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
    .field input, .field select {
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
      margin: 4mm 0 4mm;
      line-height: 1.25;
    }
    .doc-title-main { font-size: 11.5pt; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; }
    .doc-title-sub { font-size: 9.5pt; font-weight: 700; text-transform: uppercase; }
    .doc-title-year { font-size: 8.5pt; font-weight: 600; text-transform: uppercase; }

    .recap-section {
      border: 1px solid #000000;
      margin-bottom: 3.5mm;
      break-inside: avoid;
    }
    .recap-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      padding: 2.2mm 3mm;
      background: #f3f4f6;
      border-bottom: 0.8px solid #000000;
      cursor: pointer;
      user-select: none;
    }
    .recap-section.is-collapsed .recap-header { border-bottom: none; }
    .recap-section.is-collapsed .recap-body { display: none; }
    .recap-head-left { flex: 1; min-width: 0; }
    .recap-exam-title { font-size: 9.5pt; font-weight: 800; }
    .recap-exam-meta { font-size: 8pt; color: #374151; margin-top: 0.5mm; }
    .recap-head-right { display: flex; align-items: center; gap: 6px; shrink: 0; }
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
    .chev { font-size: 10pt; font-weight: 700; width: 14px; text-align: center; }

    table.print-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 8.5pt;
    }
    table.print-table thead { display: table-header-group; }
    table.print-table tr { break-inside: avoid; }
    table.print-table th, table.print-table td {
      border: 0.75px solid #000000;
      padding: 1.4mm 2mm;
      text-align: left;
    }
    table.print-table th {
      background: #f9fafb;
      font-weight: 700;
      text-align: center;
    }
    table.print-table td.ctr { text-align: center; }
    .empty-msg { padding: 3mm; font-size: 8.5pt; color: #166534; background: #f0fdf4; }

    @page { size: A4 portrait; margin: 8mm; }
    @media print {
      body { background: #ffffff; }
      .no-print { display: none !important; }
      .pages-wrap { padding: 0; gap: 0; }
      .sheet { width: 100%; min-height: auto; padding: 0; box-shadow: none; }
      .recap-section.is-collapsed { display: none !important; }
    }
  </style>
</head>
<body>
  @php
    $schoolNameUpper = strtoupper($settings['school_name'] ?: 'SMAN 1 MALINGPING');
    $activityNameUpper = strtoupper($settings['activity_name'] ?: 'KEGIATAN UJIAN');
  @endphp

  <div class="toolbar no-print">
    <form method="GET" action="{{ route('exams.absent-summary') }}" class="toolbar-form">
      <div class="field">
        <label>Tanggal Ujian</label>
        <input type="date" name="date" value="{{ $date }}">
      </div>
      <div class="field">
        <label>Filter Kelas</label>
        <select name="kelas">
          <option value="">Semua Kelas</option>
          @foreach($classes as $c)
            <option value="{{ $c }}" {{ $kelas === $c ? 'selected' : '' }}>{{ $c }}</option>
          @endforeach
        </select>
      </div>
      <button type="submit" class="btn btn-primary">Terapkan</button>
      @if($kelas !== '' || $date !== '')
        <a href="{{ route('exams.absent-summary') }}" class="btn">Reset</a>
      @endif
    </form>

    <div class="toolbar-actions">
      <button type="button" onclick="toggleAllRecaps(true)" class="btn">Buka Semua</button>
      <button type="button" onclick="toggleAllRecaps(false)" class="btn">Tutup Semua</button>
      <a href="{{ route('exams.index') }}" class="btn">Kembali</a>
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
        <div class="doc-title-main">REKAP SISWA TIDAK MENGIKUTI UJIAN</div>
        <div class="doc-title-sub">{{ $activityNameUpper }}</div>
        <div class="doc-title-year">TAHUN AJARAN {{ strtoupper($settings['academic_year'] ?: '2026/2027') }}</div>
      </div>

      @forelse($recaps as $idx => $recap)
        @php
          $ex = $recap['exam'];
          $absent = $recap['absent_students'];
        @endphp
        <div class="recap-section {{ $idx === 0 ? '' : 'is-collapsed' }}" id="recap-{{ $ex->id }}">
          <div class="recap-header" onclick="toggleRecap('recap-{{ $ex->id }}')">
            <div class="recap-head-left">
              <div class="recap-exam-title">{{ $ex->title }} ({{ $ex->subject->name ?? '-' }})</div>
              <div class="recap-exam-meta">
                {{ $ex->start_at->translatedFormat('l, d M Y · H:i') }} – {{ $ex->end_at->translatedFormat('H:i') }} WIB
                &bull; {{ $ex->execution_mode === 'terpusat' ? 'Terpusat' : 'Mandiri' }}
              </div>
            </div>
            <div class="recap-head-right">
              <span class="pill mono">Target: {{ $recap['target_count'] }}</span>
              <span class="pill mono">Hadir: {{ $recap['present_count'] }}</span>
              <span class="pill pill-absent mono">Tidak Ikut: {{ $absent->count() }}</span>
              <span class="chev no-print">{{ $idx === 0 ? '▾' : '▸' }}</span>
            </div>
          </div>

          <div class="recap-body">
            @if($absent->isEmpty())
              <div class="empty-msg">Seluruh peserta target telah mengikuti ujian ini.</div>
            @else
              <table class="print-table">
                <thead>
                  <tr>
                    <th style="width:9mm;">No</th>
                    <th style="width:24mm;">NIS</th>
                    <th style="width:28mm;">NISN</th>
                    <th>Nama Lengkap</th>
                    <th style="width:20mm;">Kelas</th>
                    <th style="width:20mm;">Ruang</th>
                    <th style="width:26mm;">Keterangan</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach($absent as $i => $st)
                  <tr>
                    <td class="ctr mono">{{ $i + 1 }}</td>
                    <td class="ctr mono">{{ $st->nis }}</td>
                    <td class="ctr mono">{{ $st->nisn ?: '-' }}</td>
                    <td><strong>{{ $st->name }}</strong></td>
                    <td class="ctr">{{ $st->kelas }}</td>
                    <td class="ctr">{{ $st->ruang ?: '-' }}</td>
                    <td class="ctr">Tidak Ikut Ujian</td>
                  </tr>
                  @endforeach
                </tbody>
              </table>
            @endif
          </div>
        </div>
      @empty
        <p style="text-align:center; padding: 12mm 0; font-size: 10pt;">Belum ada jadwal ujian yang tersedia untuk direkap.</p>
      @endforelse
    </section>
  </div>

  <script>
    function toggleRecap(id) {
      const el = document.getElementById(id);
      if (!el) return;
      el.classList.toggle('is-collapsed');
      const chev = el.querySelector('.chev');
      if (chev) chev.textContent = el.classList.contains('is-collapsed') ? '▸' : '▾';
    }

    function toggleAllRecaps(open) {
      document.querySelectorAll('.recap-section').forEach(el => {
        el.classList.toggle('is-collapsed', !open);
        const chev = el.querySelector('.chev');
        if (chev) chev.textContent = open ? '▾' : '▸';
      });
    }
  </script>
</body>
</html>
