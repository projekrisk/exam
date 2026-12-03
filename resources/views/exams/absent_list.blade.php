@extends('layouts.app')

@section('title', 'Absen Tidak Ikut Ujian: ' . $exam->title)
@section('breadcrumb', 'Absen Ujian')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-notion-border pb-5">
  <div class="space-y-2">
    <a href="{{ route('exams.monitor', $exam) }}" class="inline-flex items-center gap-2 px-3.5 py-1.5 bg-white border border-notion-border text-notion-text text-sm font-medium rounded-md hover:bg-notion-hover transition-colors shadow-sm print:hidden">
      <i data-lucide="arrow-left" class="w-4 h-4 text-notion-gray"></i> Kembali ke Monitoring
    </a>
    <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Daftar Siswa Tidak Ikut Ujian</h1>
    <p class="text-sm text-notion-gray">
      {{ $exam->title }} &bull; {{ $exam->subject->name ?? '-' }}
      &bull; {{ $exam->start_at->translatedFormat('l, d M Y · H:i') }} – {{ $exam->end_at->translatedFormat('H:i') }} WIB
    </p>
  </div>
  <button type="button" onclick="window.print()" class="print:hidden px-4 py-2 bg-notion-text text-white rounded-md text-sm font-medium hover:bg-black transition-colors inline-flex items-center gap-2 shadow-sm shrink-0">
    <i data-lucide="printer" class="w-4 h-4"></i> Cetak / Simpan PDF
  </button>
</div>

<div class="grid grid-cols-3 gap-4">
  <div class="bg-white border border-notion-border rounded-lg p-4">
    <p class="text-sm text-notion-gray">Total Target Peserta</p>
    <p class="text-2xl font-bold tnum mt-1">{{ $stats['target'] }}</p>
  </div>
  <div class="bg-white border border-notion-border rounded-lg p-4">
    <p class="text-sm text-notion-gray">Mengikuti Ujian</p>
    <p class="text-2xl font-bold text-emerald-700 tnum mt-1">{{ $stats['present'] }}</p>
  </div>
  <div class="bg-white border border-notion-border rounded-lg p-4">
    <p class="text-sm text-notion-gray">Tidak Ikut Ujian</p>
    <p class="text-2xl font-bold text-notion-red tnum mt-1">{{ $stats['absent'] }}</p>
  </div>
</div>

<form method="GET" action="{{ route('exams.absent-list', $exam) }}" class="print:hidden bg-white border border-notion-border rounded-lg p-4 flex flex-col sm:flex-row gap-3 items-stretch sm:items-end shadow-sm">
  <div class="w-full sm:w-48">
    <label class="block text-xs font-medium text-notion-gray mb-1">Filter Kelas</label>
    <select name="kelas" class="modern-select w-full">
      <option value="">Semua Kelas</option>
      @foreach($classes as $c)
        <option value="{{ $c }}" {{ $kelas === $c ? 'selected' : '' }}>{{ $c }}</option>
      @endforeach
    </select>
  </div>
  <div class="w-full sm:w-48">
    <label class="block text-xs font-medium text-notion-gray mb-1">Filter Ruang</label>
    <select name="ruang" class="modern-select w-full">
      <option value="">Semua Ruang</option>
      @foreach($rooms as $r)
        <option value="{{ $r }}" {{ $ruang === $r ? 'selected' : '' }}>{{ $r }}</option>
      @endforeach
    </select>
  </div>
  <div class="flex items-center gap-2">
    <button type="submit" class="px-4 py-2 bg-notion-blue text-white rounded-md text-sm font-medium hover:bg-notion-blueHover transition-colors">Terapkan</button>
    @if($kelas !== '' || $ruang !== '')
      <a href="{{ route('exams.absent-list', $exam) }}" class="px-3 py-2 bg-white border border-notion-border rounded-md text-sm text-notion-gray hover:bg-notion-hover">Reset</a>
    @endif
  </div>
</form>

<div class="bg-white border border-notion-border rounded-xl overflow-hidden shadow-sm">
  @if($absentStudents->isEmpty())
    <div class="p-8 text-center text-sm text-emerald-700 bg-emerald-50/40">
      Seluruh siswa pada filter ini sudah mengikuti ujian.
    </div>
  @else
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-notion-sidebar text-notion-gray border-b border-notion-border">
          <tr>
            <th class="py-3 px-4 font-medium w-12 text-center">No</th>
            <th class="py-3 px-4 font-medium">NIS</th>
            <th class="py-3 px-4 font-medium">NISN</th>
            <th class="py-3 px-4 font-medium">Nama Lengkap</th>
            <th class="py-3 px-4 font-medium">Kelas</th>
            <th class="py-3 px-4 font-medium">Ruang</th>
            <th class="py-3 px-4 font-medium text-center">No. Meja</th>
            <th class="py-3 px-4 font-medium text-right">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-notion-border">
          @foreach($absentStudents as $i => $st)
          <tr class="hover:bg-notion-hover/40">
            <td class="py-3 px-4 text-center text-notion-gray tnum">{{ $i + 1 }}</td>
            <td class="py-3 px-4 font-mono text-notion-gray">{{ $st->nis }}</td>
            <td class="py-3 px-4 font-mono text-notion-gray">{{ $st->nisn ?: '-' }}</td>
            <td class="py-3 px-4 font-semibold text-notion-text">{{ $st->name }}</td>
            <td class="py-3 px-4"><span class="px-2 py-0.5 rounded bg-notion-hover border border-notion-border text-xs font-medium">{{ $st->kelas }}</span></td>
            <td class="py-3 px-4 text-notion-gray">{{ $st->ruang ?: '-' }}</td>
            <td class="py-3 px-4 text-center font-mono text-notion-gray">{{ $st->seat_number ? str_pad((string) $st->seat_number, 2, '0', STR_PAD_LEFT) : '-' }}</td>
            <td class="py-3 px-4 text-right"><span class="px-2.5 py-0.5 rounded text-xs font-medium bg-red-50 text-red-700 border border-red-200">Tidak Ikut Ujian</span></td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</div>
@endsection
