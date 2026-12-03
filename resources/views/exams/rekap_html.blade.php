<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Rekap Nilai &amp; Jawaban — {{ $exam->title }}</title>
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: #f8fafc;
      color: #0f172a;
      font-size: 14px;
      line-height: 1.5;
    }
    .container { max-width: 1280px; margin: 0 auto; padding: 24px 16px; }
    .header-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 20px;
      margin-bottom: 16px;
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: flex-start;
      gap: 12px;
    }
    .title { margin: 0 0 4px; font-size: 20px; font-weight: 700; }
    .subtitle { margin: 0; color: #475569; font-size: 13px; }
    .btn {
      padding: 8px 14px;
      border-radius: 8px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: #0f172a;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
    }
    .btn:hover { background: #f1f5f9; }
    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
      gap: 12px;
      margin-bottom: 16px;
    }
    .stat-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 14px 16px;
    }
    .stat-label { font-size: 12px; color: #64748b; }
    .stat-val { font-size: 22px; font-weight: 700; margin-top: 2px; }
    .filter-bar {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 14px;
      margin-bottom: 16px;
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      align-items: flex-end;
    }
    .field { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 180px; }
    .field label { font-size: 12px; font-weight: 600; color: #475569; }
    .field input, .field select {
      border: 1px solid #cbd5e1;
      border-radius: 8px;
      padding: 8px 10px;
      font-size: 13px;
      background: #ffffff;
    }
    .table-wrap {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      overflow-x: auto;
    }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    thead { background: #f1f5f9; color: #334155; }
    th, td { padding: 10px 12px; border-bottom: 1px solid #e2e8f0; text-align: left; }
    th.num, td.num { text-align: right; font-variant-numeric: tabular-nums; }
    th.ctr, td.ctr { text-align: center; }
    tbody tr.student-row { cursor: pointer; transition: background 0.15s; }
    tbody tr.student-row:hover { background: #f8fafc; }
    tbody tr.student-row.active { background: #eff6ff; }
    .badge {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 600;
    }
    .badge-green { background: #dcfce7; color: #166534; }
    .badge-red { background: #fee2e2; color: #991b1b; }
    .badge-amber { background: #fef3c7; color: #92400e; }
    .badge-gray { background: #f1f5f9; color: #475569; }
    .detail-row td { background: #f8fafc; padding: 16px; }
    .detail-grid { display: grid; gap: 10px; }
    .q-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      padding: 12px 14px;
    }
    .q-head {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
      margin-bottom: 6px;
    }
    .q-title { font-weight: 700; font-size: 13px; }
    .q-text { margin: 0 0 8px; color: #1e293b; white-space: pre-line; }
    .q-ans { font-size: 12.5px; color: #475569; display: flex; flex-direction: column; gap: 3px; }
    .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    .hint { font-size: 12px; color: #64748b; margin-bottom: 8px; }
    @media print {
      .no-print { display: none !important; }
      body { background: #ffffff; }
      .container { padding: 0; }
    }
  </style>
</head>
<body>
  <div class="container">
    <div class="header-card">
      <div>
        <h1 class="title">Rekap Nilai &amp; Jawaban — {{ $exam->title }}</h1>
        <p class="subtitle">
          Mata Pelajaran: {{ $exam->subject->name ?? '-' }}
          &bull; Mode: {{ $exam->execution_mode === 'terpusat' ? 'Terpusat' : 'Mandiri' }}
          &bull; Jadwal: {{ $exam->start_at->translatedFormat('d M Y H:i') }} WIB
          &bull; Total Soal: {{ $totalQuestions }} (PG: {{ $pgCount }})
        </p>
      </div>
      <div class="no-print">
        <button type="button" class="btn" onclick="window.print()">Cetak / PDF</button>
      </div>
    </div>

    <div class="stats" id="stats-bar"></div>

    <div class="filter-bar no-print">
      <div class="field">
        <label for="filter-search">Cari Nama / NIS</label>
        <input type="text" id="filter-search" placeholder="Ketik nama siswa atau NIS...">
      </div>
      <div class="field" style="max-width: 220px;">
        <label for="filter-kelas">Filter Kelas</label>
        <select id="filter-kelas">
          <option value="">Semua Kelas</option>
          @foreach($classes as $cls)
            <option value="{{ $cls }}">{{ $cls }}</option>
          @endforeach
        </select>
      </div>
      <div class="field" style="max-width: 220px;">
        <label for="filter-status">Filter Status</label>
        <select id="filter-status">
          <option value="">Semua Status</option>
          <option value="took">Sudah Mengerjakan</option>
          <option value="none">Tidak Mengerjakan</option>
        </select>
      </div>
    </div>

    <p class="hint no-print">Klik baris nama siswa untuk membuka rincian jawaban Pilihan Ganda, PG Kompleks, Menjodohkan, Benar/Salah, dan Uraian.</p>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th class="ctr" style="width:48px;">No</th>
            <th>NIS</th>
            <th>Nama Siswa</th>
            <th>Kelas</th>
            <th>Ruang</th>
            <th class="ctr">Dijawab</th>
            <th class="ctr">PG Benar</th>
            <th class="num">PG</th>
            <th class="num">PGK</th>
            <th class="num">Jodoh</th>
            <th class="num">B/S</th>
            <th class="num">Uraian</th>
            <th class="num">Total</th>
            <th class="ctr">Status</th>
          </tr>
        </thead>
        <tbody id="students-tbody"></tbody>
      </table>
    </div>
  </div>

  <script>
    const STUDENTS = @json($studentsData);
    const TOTAL_QUESTIONS = {{ (int) $totalQuestions }};
    let expandedId = null;

    function esc(str) {
      return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function escFormatted(str) {
      return esc(str)
        .replace(/&lt;(\/?(b|strong|i|em|u))&gt;/gi, '<$1>')
        .replace(/&lt;br\s*\/?&gt;/gi, '<br>');
    }

    function fmtScore(val) {
      const n = Number(val || 0);
      return Number.isInteger(n) ? String(n) : n.toFixed(2).replace(/\.?0+$/, '');
    }

    function statusBadge(st) {
      if (st.status_label === 'Tidak Mengerjakan') return '<span class="badge badge-gray">Tidak Mengerjakan</span>';
      if (st.status_label === 'Terkunci') return '<span class="badge badge-red">Terkunci</span>';
      if (st.status_label === 'Mengerjakan') return '<span class="badge badge-amber">Mengerjakan</span>';
      return '<span class="badge badge-green">' + esc(st.status_label) + '</span>';
    }

    function detailStatusBadge(status) {
      if (status === 'correct') return '<span class="badge badge-green">Benar</span>';
      if (status === 'partial') return '<span class="badge badge-amber">Sebagian</span>';
      if (status === 'wrong') return '<span class="badge badge-red">Salah</span>';
      if (status === 'manual') return '<span class="badge badge-amber">Menunggu Koreksi</span>';
      return '<span class="badge badge-gray">Belum Dijawab</span>';
    }

    function renderDetailHtml(st) {
      if (!st.details || st.details.length === 0) {
        return '<div class="q-card">Tidak ada data soal.</div>';
      }
      return '<div class="detail-grid">' + st.details.map(d => `
        <div class="q-card">
          <div class="q-head">
            <div class="q-title">#${d.no} &bull; ${esc(d.type)}</div>
            <div style="display:flex;align-items:center;gap:6px;">
              ${detailStatusBadge(d.status)}
              <span class="badge badge-gray mono">Poin: ${fmtScore(d.earned)} / ${fmtScore(d.weight)}</span>
            </div>
          </div>
          <p class="q-text">${escFormatted(d.question)}</p>
          <div class="q-ans">
            <div><strong>Jawaban Siswa:</strong> ${esc(d.student_answer)}</div>
            <div><strong>Kunci / Acuan:</strong> ${esc(d.correct_answer)}</div>
            ${d.note ? `<div><strong>Catatan Guru:</strong> ${esc(d.note)}</div>` : ''}
          </div>
        </div>
      `).join('') + '</div>';
    }

    function getFiltered() {
      const q = (document.getElementById('filter-search').value || '').trim().toLowerCase();
      const k = document.getElementById('filter-kelas').value;
      const s = document.getElementById('filter-status').value;

      return STUDENTS.filter(st => {
        if (k && st.kelas !== k) return false;
        if (s === 'took' && !st.took_exam) return false;
        if (s === 'none' && st.took_exam) return false;
        if (q) {
          const hay = (st.name + ' ' + st.nis).toLowerCase();
          if (!hay.includes(q)) return false;
        }
        return true;
      });
    }

    function render() {
      const list = getFiltered();
      const tookList = list.filter(x => x.took_exam);
      const avg = tookList.length > 0
        ? (tookList.reduce((acc, x) => acc + Number(x.total_score || 0), 0) / tookList.length)
        : 0;

      document.getElementById('stats-bar').innerHTML = `
        <div class="stat-card"><div class="stat-label">Total Peserta</div><div class="stat-val">${list.length}</div></div>
        <div class="stat-card"><div class="stat-label">Sudah Mengerjakan</div><div class="stat-val" style="color:#166534;">${tookList.length}</div></div>
        <div class="stat-card"><div class="stat-label">Tidak Mengerjakan</div><div class="stat-val" style="color:#64748b;">${list.length - tookList.length}</div></div>
        <div class="stat-card"><div class="stat-label">Rata-rata Skor</div><div class="stat-val" style="color:#1d4ed8;">${avg.toFixed(1)}</div></div>
      `;

      const tbody = document.getElementById('students-tbody');
      if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="14" class="ctr" style="padding:28px;color:#64748b;">Tidak ada data siswa yang sesuai filter.</td></tr>';
        return;
      }

      tbody.innerHTML = list.map((st, idx) => {
        const isOpen = expandedId === st.id;
        let html = `
          <tr class="student-row ${isOpen ? 'active' : ''}" data-id="${st.id}">
            <td class="ctr">${idx + 1}</td>
            <td class="mono">${esc(st.nis)}</td>
            <td><strong>${esc(st.name)}</strong></td>
            <td>${esc(st.kelas)}</td>
            <td>${esc(st.ruang)}</td>
            <td class="ctr mono">${st.answered_count}/${TOTAL_QUESTIONS}</td>
            <td class="ctr mono">${st.pg_correct}/${st.pg_count}</td>
            <td class="num mono">${fmtScore(st.pg_score)}</td>
            <td class="num mono">${fmtScore(st.pgk_score)}</td>
            <td class="num mono">${fmtScore(st.match_score)}</td>
            <td class="num mono">${fmtScore(st.bs_score)}</td>
            <td class="num mono">${fmtScore(st.essay_score)}</td>
            <td class="num mono"><strong>${fmtScore(st.total_score)}</strong></td>
            <td class="ctr">${statusBadge(st)}</td>
          </tr>
        `;
        if (isOpen) {
          html += `<tr class="detail-row"><td colspan="14">${renderDetailHtml(st)}</td></tr>`;
        }
        return html;
      }).join('');

      tbody.querySelectorAll('tr.student-row').forEach(tr => {
        tr.addEventListener('click', () => {
          const id = Number(tr.getAttribute('data-id'));
          expandedId = (expandedId === id) ? null : id;
          render();
        });
      });
    }

    document.getElementById('filter-search').addEventListener('input', render);
    document.getElementById('filter-kelas').addEventListener('change', render);
    document.getElementById('filter-status').addEventListener('change', render);
    render();
  </script>
</body>
</html>
