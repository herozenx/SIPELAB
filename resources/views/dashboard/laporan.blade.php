@extends('layouts.app')
@section('title', 'Laporan')
@section('content')
@php
  $S = \App\Enums\Status::class;
  $menunggu = (int) collect([$S::Diajukan, $S::Diterima, $S::MenungguBilling, $S::MenungguKonfirmasiBayar, $S::SiapUji, $S::MenungguParaf, $S::MenungguPemeriksaan, $S::MenungguParafAdmin, $S::MenungguPengesahan])->sum(fn ($x) => $st[$x->value] ?? 0);
  $maxLab = max(1, $perLab->max(fn ($l) => $l['negatif'] + $l['positif']));
  $maxBln = max(1, $bulanan->max('n'));
  $bln = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
@endphp
<h1>Laporan layanan</h1>
<p class="mt-1 text-kabut-600">Ringkasan seluruh permohonan sejak sistem dipakai.</p>

<dl class="panel mt-6 grid grid-cols-2 divide-kabut-200 sm:grid-cols-3 lg:grid-cols-6 lg:divide-x">
  @foreach ([
    ['Total permohonan', number_format($total, 0, ',', '.')],
    ['Sedang diuji', (int) ($st[$S::DiLab->value] ?? 0)],
    ['Menunggu petugas', $menunggu],
    ['LHP memenuhi', (int) ($iz['LULUS'] ?? 0)],
    ['LHP tidak memenuhi', (int) ($iz['TIDAK_LULUS'] ?? 0)],
    ['Rata-rata sampai LHP', $rata === null ? '–' : str_replace('.', ',', (string) $rata).' hari'],
  ] as [$label, $nilai])
    <div class="px-5 py-4"><dt class="text-xs font-semibold text-kabut-500">{{ $label }}</dt><dd class="num mt-1 text-xl font-extrabold">{{ $nilai }}</dd></div>
  @endforeach
</dl>

<section class="panel mt-6">
  <div class="panel-head"><h2>Report bulanan hasil uji</h2><span class="text-xs text-kabut-500">Excel</span></div>
  <div class="panel-body">
    <p class="text-sm text-kabut-600">Terisi otomatis dari sampel yang diterima di bulan itu, urut nomor agenda. Setiap diunduh memakai data terbaru; hasil yang belum diinput dibiarkan kosong.</p>
    <div class="mt-4 flex flex-wrap items-end gap-6">
      <form method="GET" action="{{ route('laporan.report-bulanan') }}" class="flex flex-wrap items-end gap-2">
        <div><label for="rb-bulan" class="label">Per bulan</label><input id="rb-bulan" type="month" name="bulan" value="{{ now()->format('Y-m') }}" required class="input w-48"></div>
        <button class="btn-ghost"><x-ikon n="berkas" class="h-4 w-4" />Unduh bulan</button>
      </form>
      <form method="GET" action="{{ route('laporan.report-bulanan') }}" class="flex flex-wrap items-end gap-2">
        <div><label for="rb-semester" class="label">Per semester</label>
          <select id="rb-semester" name="semester" class="input w-48">
            @foreach (range(now()->year, now()->year - 2) as $th)
              @foreach ([2, 1] as $sm)
                <option value="{{ $th }}-{{ $sm }}" @selected($th === now()->year && $sm === (now()->month <= 6 ? 1 : 2))>Semester {{ $sm === 1 ? 'I' : 'II' }} {{ $th }}</option>
              @endforeach
            @endforeach
          </select></div>
        <button class="btn-ghost"><x-ikon n="berkas" class="h-4 w-4" />Unduh semester</button>
      </form>
    </div>
  </div>
</section>

<section class="panel mt-6">
  <div class="panel-head"><h2>Laporan tahunan</h2><span class="text-xs text-kabut-500">Excel</span></div>
  <div class="panel-body">
    <p class="text-sm text-kabut-600">Tiga laporan format Balai, terisi otomatis dari data terbaru setiap diunduh. Total pengujian dan baku mutu memakai tanggal sampel diterima, data frekuensi memakai tanggal LHP terbit.</p>
    <form method="GET" action="{{ route('laporan.tahunan') }}" class="mt-4 flex flex-wrap items-end gap-2">
      <div><label for="lt-tahun" class="label">Tahun</label>
        <select id="lt-tahun" name="tahun" class="input w-32">
          @foreach (range(now()->year, now()->year - 2) as $th)<option value="{{ $th }}">{{ $th }}</option>@endforeach
        </select></div>
      @foreach (\App\Support\LaporanTahunan::JENIS as $jenis => $judul)
        <button name="jenis" value="{{ $jenis }}" class="btn-ghost"><x-ikon n="berkas" class="h-4 w-4" />{{ $judul }}</button>
      @endforeach
    </form>
  </div>
</section>

<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
  <section class="panel">
    <div class="panel-head"><h2>Hasil parameter per laboratorium</h2>
      <p class="flex gap-3 text-xs text-kabut-600"><span class="flex items-center gap-1.5"><i class="block h-2.5 w-2.5 rounded-sm bg-lamun-500"></i>Memenuhi</span><span class="flex items-center gap-1.5"><i class="block h-2.5 w-2.5 rounded-sm bg-karang-500"></i>Tidak memenuhi</span></p>
    </div>
    <div class="panel-body space-y-4">
      @forelse ($perLab as $l)
        @php $neg = $l['negatif'] / $maxLab * 100; $pos = $l['positif'] / $maxLab * 100; @endphp
        <div>
          <div class="flex justify-between text-sm"><span class="font-semibold">{{ $l['nama'] }}</span><span class="num text-kabut-600">{{ $l['negatif'] }} memenuhi, {{ $l['positif'] }} tidak</span></div>
          <svg class="mt-1.5 h-3 w-full" viewBox="0 0 100 3" preserveAspectRatio="none" role="img" aria-label="{{ $l['nama'] }}: {{ $l['negatif'] }} memenuhi, {{ $l['positif'] }} tidak memenuhi">
            <rect width="100" height="3" rx="1.5" class="fill-kabut-100"/>
            <rect width="{{ round($neg, 2) }}" height="3" class="fill-lamun-500"/>
            <rect x="{{ round($neg, 2) }}" width="{{ round($pos, 2) }}" height="3" class="fill-karang-500"/>
          </svg>
        </div>
      @empty
        <p class="text-sm text-kabut-500">Belum ada hasil uji.</p>
      @endforelse
    </div>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>Permohonan per bulan</h2><span class="text-xs text-kabut-500">12 bulan terakhir</span></div>
    <div class="panel-body">
      <svg class="h-48 w-full" viewBox="0 0 360 160" role="img" aria-label="Grafik jumlah permohonan per bulan">
        @foreach ($bulanan as $i => $b)
          @php $h = $b['n'] / $maxBln * 120; $x = $i * 30 + 6; @endphp
          <rect x="{{ $x }}" y="{{ 130 - $h }}" width="18" height="{{ max($h, 1) }}" rx="3" class="{{ $b['n'] ? 'fill-laut-500' : 'fill-kabut-200' }}"><title>{{ $bln[$b['label']->month - 1] }} {{ $b['label']->year }}: {{ $b['n'] }} permohonan</title></rect>
          @if ($b['n'])<text x="{{ $x + 9 }}" y="{{ 124 - $h }}" text-anchor="middle" class="fill-tinta text-[9px] font-bold">{{ $b['n'] }}</text>@endif
          <text x="{{ $x + 9 }}" y="148" text-anchor="middle" class="fill-kabut-500 text-[9px]">{{ $bln[$b['label']->month - 1] }}</text>
        @endforeach
      </svg>
    </div>
  </section>
</div>

<section class="panel mt-6">
  <div class="panel-head"><h2>PNBP terkonfirmasi</h2><p class="num text-xl font-extrabold text-laut-600">{{ rupiah($pnbp) }}</p></div>
  <p class="panel-body text-sm text-kabut-600">Jumlah tagihan yang pembayarannya sudah dikonfirmasi masuk di SIMPONI. Mandiri setelah lunas di awal, layanan lain setelah pelunasan.</p>
</section>
@endsection