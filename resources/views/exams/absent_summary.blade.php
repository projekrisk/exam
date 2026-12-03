@extends('layouts.app')

@section('title', 'Rekap Siswa Tidak Ikut Ujian')
@section('breadcrumb', 'Rekap Tidak Hadir')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-notion-border pb-5">
  <div class="space-y-2">
    <a href="{{ route('exams.index') }}" class="inline-flex items-center gap-2 px-3.5 py-1.5 bg-white border border-notion-border text-notion-text text-sm font-medium rounded-md hover:bg-notion-hover transition-colors shadow-sm print:hidden">
      <i data-lucide="arrow-left" class="w-4 h-4 text-notion-gray"></i> Kembali ke Jadwal Ujian
    </a>
    <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Rekap Siswa Tidak Mengikuti Ujian</h1>
    <p class="text-sm text-notion-gray">Rekap lengkap peserta yang tidak hadir pada setiap jadwal ujian, diurutkan berdasarkan tanggal dan waktu pelaksanaan.</p>
  </div>
  <button type="button" onclick="window.print()" class="print:hidden px-4 py-2 bg-notion-text text-white rounded-md text-sm font-medium hover:bg-black transition-colors inline-flex items-center gap-2 shadow-sm shrink-0">
    <i data-lucide="printer" class="w-4 h-4"></i> Cetak / Simpan PDF
  </button>
</div>

<form method="GET" action="{{ route('exams.absent-summary') }}" class="print:hidden bg-white border border-notion-border rounded-lg p-4 flex flex-col sm:flex-row gap-3 items-stretch sm:items-end shadow-sm">
  <div class="w-full sm:w-48">
    <label class="block text-xs font-medium text-notion-gray mb-1">Tanggal Ujian</label>
    <input type="date" name="date" value="{{ $date }}" class="w-full border border-notion-border rounded-md px-3 py-2 text-sm bg-white">
  </div>
  <div class="w-full sm:w-48">
    <label class="block text-xs font-medium text-notion-gray mb-1">Filter Kelas</label>
    <select name="kelas" class="modern-select w-full">
      <option value="">Semua Kelas</option>
      @foreach($classes as $c)
        <option value="{{ $c }}" {{ $kelas === $c ? 'selected' : '' }}>{{ $c }}</option>
      @endforeach
    </select>
  </div>
  <div class="flex items-center gap-2">
    <button type="submit" class="px-4 py-2 bg-notion-blue text-white rounded-md text-sm font-medium hover:bg-notion-blueHover transition-colors">Terapkan</button>
    @if($kelas !== '' || $date !== '')
      <a href="{{ route('exams.absent-summary') }}" class="px-3 py-2 bg-white border border-notion-border rounded-md text-sm text-notion-gray hover:bg-notion-hover">Reset</a>
    @endif
  </div>
</form>

<div class="space-y-6">
  @forelse($recaps as $recap)
    @php
      $ex = $recap['exam'];
      $absent = $recap['absent_students'];
    @endphp
    <div class="bg-white border border-notion-border rounded-xl overflow-hidden shadow-sm break-inside-avoid">
      <div class="p-4 sm:px-6 bg-notion-sidebar/50 border-b border-notion-border flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="font-bold text-base text-notion-text">{{ $ex->title }}</h2>
            <span class="px-2 py-0.5 rounded text-xs font-medium {{ $ex->statusBadge()['class'] }}">{{ $ex->statusBadge()['label'] }}</span>
          </div>
          <p class="text-sm text-notion-gray mt-0.5">
            {{ $ex->start_at->translatedFormat('l, d M Y · H:i') }} – {{ $ex->end_at->translatedFormat('H:i') }} WIB
            &bull; {{ $ex->subject->name ?? '-' }}
            &bull; {{ $ex->execution_mode === 'terpusat' ? 'Terpusat' : 'Mandiri' }}
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs font-mono shrink-0">
          <span class="px-2.5 py-1 rounded bg-white border border-notion-border text-notion-text">Target: <strong>{{ $recap['target_count'] }}</strong></span>
          <span class="px-2.5 py-1 rounded bg-emerald-50 border border-emerald-200 text-emerald-700">Hadir: <strong>{{ $recap['present_count'] }}</strong></span>
          <span class="px-2.5 py-1 rounded bg-red-50 border border-red-200 text-red-700">Tidak Ikut: <strong>{{ $absent->count() }}</strong></span>
        </div>
      </div>

      @if($absent->isEmpty())
        <div class="p-5 text-sm text-emerald-700 bg-emerald-50/40 flex items-center gap-2">
          <i data-lucide="check-circle-2" class="w-4 h-4 shrink-0"></i>
          <span>Seluruh peserta target telah mengikuti ujian ini.</span>
        </div>
      @else
        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="bg-notion-sidebar/30 text-notion-gray border-b border-notion-border">
              <tr>
                <th class="py-2.5 px-4 font-medium w-12 text-center">No</th>
                <th class="py-2.5 px-4 font-medium">NIS</th>
                <th class="py-2.5 px-4 font-medium">NISN</th>
                <th class="py-2.5 px-4 font-medium">Nama Lengkap</th>
                <th class="py-2.5 px-4 font-medium">Kelas</th>
                <th class="py-2.5 px-4 font-medium">Ruang</th>
                <th class="py-2.5 px-4 font-medium text-right">Keterangan</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-notion-border">
              @foreach($absent as $i => $st)
              <tr class="hover:bg-notion-hover/40">
                <td class="py-2.5 px-4 text-center text-notion-gray tnum">{{ $i + 1 }}</td>
                <td class="py-2.5 px-4 font-mono text-notion-gray">{{ $st->nis }}</td>
                <td class="py-2.5 px-4 font-mono text-notion-gray">{{ $st->nisn ?: '-' }}</td>
                <td class="py-2.5 px-4 font-medium text-notion-text">{{ $st->name }}</td>
                <td class="py-2.5 px-4"><span class="px-2 py-0.5 rounded bg-notion-hover border border-notion-border text-xs font-medium">{{ $st->kelas }}</span></td>
                <td class="py-2.5 px-4 text-notion-gray">{{ $st->ruang ?: '-' }}</td>
                <td class="py-2.5 px-4 text-right"><span class="px-2 py-0.5 rounded text-xs font-medium bg-red-50 text-red-700 border border-red-200">Tidak Ikut Ujian</span></td>
              </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  @empty
    <div class="bg-white border border-notion-border rounded-xl p-10 text-center text-sm text-notion-gray">
      Belum ada jadwal ujian yang tersedia untuk direkap.
    </div>
  @endforelse
</div>
@endsection
