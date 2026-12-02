@extends('layouts.app')
@section('title', 'Beranda')
@section('content')
@php
  $S = \App\Enums\Status::class;
  $u = auth()->user();
  $total = $antrean->sum(fn ($a) => $a['rows']->count());

  $faseAlur = [
    [
      'nama' => 'Tahap Awal',
      'ket' => 'Verifikasi & registrasi sampel',
      'status' => [$S::Diajukan, $S::Diterima],
      'badge' => 'badge-wait',
      'garis' => 'border-t-2 border-surya-500',
    ],
    [
      'nama' => 'Pembayaran',
      'ket' => 'Billing, bayar, & cek SIMPONI',
      'status' => [$S::MenungguBilling, $S::MenungguPembayaran, $S::MenungguKonfirmasiBayar],
      'badge' => 'badge-info',
      'garis' => 'border-t-2 border-laut-600',
    ],
    [
      'nama' => 'Pengujian',
      'ket' => 'Surat tugas, uji lab, & validasi',
      'status' => [$S::SiapUji, $S::DiLab, $S::MenungguParaf, $S::MenungguPemeriksaan],
      'badge' => 'badge-lab',
      'garis' => 'border-t-2 border-laut-600',
    ],
    [
      'nama' => 'Penyelesaian',
      'ket' => 'Paraf Admin Lab & pengesahan',
      'status' => [$S::MenungguParafAdmin, $S::MenungguPengesahan],
      'badge' => 'badge-ok',
      'garis' => 'border-t-2 border-lamun-600',
    ],
  ];

  $totalAktifPapan = 0;
  foreach ($faseAlur as &$f) {
    $f['jumlah'] = collect($f['status'])->sum(fn ($st) => (int) ($hitung[$st->value] ?? 0));
    $pertamaAktif = collect($f['status'])->first(fn ($st) => (int) ($hitung[$st->value] ?? 0) > 0);
    $f['target'] = ($pertamaAktif ?? $f['status'][0])->value;
    $f['rincian'] = $pertamaAktif ? $pertamaAktif->label() : $f['ket'];
    $totalAktifPapan += $f['jumlah'];
  }
  unset($f);

  $antreanAktif = $antrean->filter(fn ($a) => $a['rows']->isNotEmpty())->values();
  $antreanKosong = $antrean->filter(fn ($a) => $a['rows']->isEmpty())->values();
@endphp

{{-- Page Heading (Catalyst style: judul bersih, garis pemisah halus, tanpa kartu pembungkus) --}}
<div class="flex flex-wrap items-end justify-between gap-4">
  <div>
    <h1>Halo, {{ $u->nama }}</h1>
    <p class="mt-1 text-sm text-kabut-600">{{ $u->role->label() }} &middot; {{ $semua ? 'Memantau Seluruh Alur Permohonan.' : $total.' permohonan menunggu tindakan Anda.' }}</p>
  </div>
  <a href="{{ route('permohonan.index') }}" class="btn-ghost hidden min-h-[44px] shrink-0 sm:inline-flex">Semua permohonan</a>
</div>

<hr class="mt-6 border-kabut-200">

@if ($papan)
  {{-- Ringkasan Alur: 4 metrik bergaris atas halus tanpa kotak di dalam kotak --}}
  <section class="mt-8" aria-label="Ringkasan alur permohonan aktif">
    <div class="flex items-baseline justify-between gap-3">
      <h2 class="text-sm font-semibold text-tinta">Ringkasan alur</h2>
      <p class="text-xs font-medium text-kabut-600">Total aktif: <span class="num font-bold text-tinta">{{ $totalAktifPapan }}</span></p>
    </div>

    <div class="mt-4 grid grid-cols-2 gap-x-6 gap-y-6 lg:grid-cols-4">
      @foreach ($faseAlur as $f)
        <a href="{{ route('permohonan.index', ['status' => $f['target']]) }}"
           class="group block pt-4 text-tinta no-underline transition-colors hover:no-underline {{ $f['jumlah'] > 0 ? $f['garis'] : 'border-t border-kabut-300 hover:border-laut-400' }}">
          <div class="text-sm font-medium text-kabut-600 group-hover:text-tinta">{{ $f['nama'] }}</div>
          <div class="num mt-2 text-3xl font-bold tracking-tight text-tinta">{{ $f['jumlah'] }}</div>
          <div class="mt-2.5 flex flex-wrap items-center gap-2 text-xs">
            @if ($f['jumlah'] > 0)
              <span class="{{ $f['badge'] }}">{{ $f['rincian'] }}</span>
            @else
              <span class="text-kabut-600">{{ $f['ket'] }}</span>
            @endif
          </div>
        </a>
      @endforeach
    </div>
  </section>
@endif

@if ($dikembalikan->isNotEmpty())
  <section class="mt-10" aria-label="Dikembalikan untuk perbaikan">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
      <h2 class="text-base font-bold text-tinta">Dikembalikan untuk perbaikan</h2>
      <span class="badge-wait">Menunggu perbaikan</span>
    </div>
    <div class="mt-3 overflow-hidden rounded-xl border border-kabut-200 bg-white shadow-sm">
      <ul class="divide-y divide-kabut-100">
        @foreach ($dikembalikan as $k)
          <li>
            <a href="{{ route('permohonan.show', $k->permohonan_id) }}" class="block px-5 py-4 text-tinta no-underline transition-colors hover:bg-kabut-50 hover:no-underline">
              <span class="flex flex-wrap items-center gap-2">
                <span class="kode text-sm text-laut-700">{{ $k->permohonan->kodeTampil() }}</span>
                <span class="badge-wait">{{ $k->label() }}</span>
                <span class="text-xs text-kabut-600">{{ $k->lab ? 'Lab '.$k->lab->nama : 'Ke validasi hasil' }} &middot; oleh {{ $k->pengirim->nama }}, {{ $k->created_at->locale('id')->diffForHumans() }}</span>
              </span>
              <span class="mt-1 block text-sm text-kabut-600">{{ $k->catatan }}</span>
            </a>
          </li>
        @endforeach
      </ul>
    </div>
  </section>
@endif

@if ($lewatNorma->isNotEmpty())
  <section class="mt-10" aria-label="Sampel melewati norma waktu">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
      <h2 class="text-base font-bold text-tinta">Sampel melewati norma waktu</h2>
      @if(in_array($u->role, [\App\Enums\Role::Superadmin, \App\Enums\Role::Administrasi, \App\Enums\Role::AdminLab], true))
        <a href="{{ route('tim.index') }}" class="auth-inline-link text-sm">Atur tim lab</a>
      @endif
    </div>
    <div class="mt-3 overflow-hidden rounded-xl border border-kabut-200 bg-white shadow-sm">
      <div class="overflow-x-auto sm:overflow-visible">
        <table class="tabel tabel-hp">
          <thead><tr><th>Kode sampel</th><th>Lab</th><th>Ditangani</th><th>Batas</th><th>Keterlambatan</th></tr></thead>
          <tbody>
            @foreach ($lewatNorma as $t)
              @php [$tTeks] = $t->norma(); @endphp
              <tr data-href="{{ route('permohonan.show', $t->permohonan_id) }}">
                <td>
                  <a href="{{ route('permohonan.show', $t->permohonan_id) }}" class="kode text-laut-700 no-underline hover:underline">{{ $t->permohonan->kodeTampil() }}</a>
                  <span class="block text-xs text-kabut-600">{{ $t->permohonan->nama_sampel }}</span>
                </td>
                <td class="whitespace-nowrap" data-label="Lab">Lab {{ $t->lab->nama }}</td>
                <td class="text-sm" data-label="Ditangani">{{ $t->operator->pluck('nama')->join(', ') ?: 'Belum ada' }}</td>
                <td class="num whitespace-nowrap text-kabut-600" data-label="Batas">{{ tanggal($t->batas_at, false) }}</td>
                <td data-label="Keterlambatan"><span class="badge-bad">{{ $tTeks }}</span></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </section>
@endif

{{-- Antrean Aktif: judul di luar, tabel data bersih bergaya Catalyst --}}
@if ($antreanAktif->isNotEmpty())
  @foreach ($antreanAktif as $a)
    <section class="mt-10" aria-label="{{ $a['judul'] }}">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div>
          <h2 class="text-base font-bold text-tinta">{{ $a['judul'] }}</h2>
          <p class="mt-0.5 text-xs text-kabut-600">{{ $a['ket'] }}</p>
        </div>
        <span class="num text-xs font-semibold text-kabut-600">{{ $a['rows']->count() }} menunggu</span>
      </div>

      <div class="mt-3 overflow-hidden rounded-xl border border-kabut-200 bg-white shadow-sm">
        <div class="overflow-x-auto sm:overflow-visible">
          <table class="tabel tabel-hp">
            <thead>
              <tr>
                <th>Kode &amp; Sampel</th>
                <th>Pemohon</th>
                <th>Layanan</th>
                <th>Masuk</th>
                <th class="text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($a['rows'] as $r)
                <tr data-href="{{ route('permohonan.show', $r) }}">
                  <td>
                    <a href="{{ route('permohonan.show', $r) }}" class="kode font-semibold text-laut-700 no-underline hover:underline">{{ $r->kodeTampil() }}</a>
                    <span class="mt-0.5 block text-xs font-medium text-tinta">{{ $r->nama_sampel }}</span>
                    @if ($a['status'] === $S::MenungguBilling && $r->lhpTerbit())
                      <span class="badge-info mt-1.5">Pelunasan setelah LHP</span>
                    @endif
                  </td>
                  <td data-label="Pemohon" class="text-sm text-tinta">{{ $r->pemohon?->instansi ?: $r->pemohon?->nama }}</td>
                  <td data-label="Layanan" class="text-sm text-kabut-600">{{ $r->jenis_bayar->label() }}</td>
                  <td data-label="Masuk" class="whitespace-nowrap text-xs text-kabut-600" title="{{ tanggal($r->updated_at) }}">{{ $r->updated_at->locale('id')->diffForHumans() }}</td>
                  <td data-label="Aksi" class="sm:text-right">
                    <a href="{{ route('permohonan.show', $r) }}" class="btn-ghost btn-sm min-h-[44px] w-full sm:w-auto">Periksa</a>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </section>
  @endforeach
@elseif ($antrean->isNotEmpty())
  <section class="mt-10 rounded-xl border border-kabut-200 bg-white px-6 py-10 text-center shadow-sm">
    <h2 class="text-base font-bold text-tinta">Belum ada permohonan yang menunggu tindakan</h2>
    <p class="mx-auto mt-1.5 max-w-[46ch] text-sm text-kabut-600">Antrean baru akan muncul otomatis di sini saat ada permohonan masuk ke tahap Anda.</p>
  </section>
@endif

@if ($lhpSelesai->isNotEmpty())
  <section class="mt-10" aria-label="LHP selesai terbaru">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
      <h2 class="text-base font-bold text-tinta">LHP selesai terbaru</h2>
      <span class="text-xs text-kabut-600">Cetak dan serahkan di kantor</span>
    </div>
    <div class="mt-3 overflow-hidden rounded-xl border border-kabut-200 bg-white shadow-sm">
      <ul class="divide-y divide-kabut-100">
        @foreach ($lhpSelesai as $r)
          <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
            <span>
              <a href="{{ route('permohonan.show', $r) }}" class="kode text-sm text-laut-700 no-underline hover:underline">{{ $r->kodeTampil() }}</a>
              <span class="mt-0.5 block text-xs text-kabut-600">{{ $r->pemohon?->instansi ?: $r->pemohon?->nama }} &middot; LHP <span class="num">{{ $r->lhu?->nomor }}</span></span>
            </span>
            <a href="{{ route('permohonan.lhu', $r) }}" target="_blank" rel="noopener" class="btn-ghost btn-sm min-h-[44px]">
              <x-ikon n="cetak" class="h-4 w-4" />Cetak LHP
            </a>
          </li>
        @endforeach
      </ul>
    </div>
  </section>
@endif

@if ($antreanKosong->isNotEmpty())
  {{-- Tahap Tanpa Antrean: daftar deskripsi bergaris tipis (gaya Catalyst DescriptionList), bukan 8 kotak kosong --}}
  <section class="mt-10" aria-label="Tahap lainnya tanpa antrean">
    <h2 class="text-sm font-semibold text-tinta">Tahap tanpa antrean</h2>
    <dl class="mt-3 grid grid-cols-1 border-t border-kabut-200 sm:grid-cols-2 lg:grid-cols-4">
      @foreach ($antreanKosong as $a)
        <div class="flex items-center justify-between gap-3 border-b border-kabut-200 py-3 sm:px-3 sm:py-3.5">
          <dt class="text-xs font-medium text-kabut-600">{{ $a['judul'] }}</dt>
          <dd class="num text-sm font-semibold text-tinta">0</dd>
        </div>
      @endforeach
    </dl>
  </section>
@endif

{{-- Mobile Thumb-Zone CTA: di bagian bawah setelah konten untuk kemudahan jangkauan ibu jari --}}
<div class="mt-6 sm:hidden">
  <a href="{{ route('permohonan.index') }}" class="btn-ghost min-h-[44px] w-full justify-center shadow-sm">Semua permohonan</a>
</div>
@endsection
