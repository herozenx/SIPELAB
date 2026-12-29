@extends('layouts.app')
@section('title', 'Beranda')
@section('content')
@php
  /**
   * Persiapan data ringkasan beranda administrator/staf.
   * Seluruh angka diambil langsung dari controller tanpa estimasi atau tren fiktif.
   */
  $S = \App\Enums\Status::class;
  $u = auth()->user();
  $total = $antrean->sum(fn ($a) => $a['rows']->count());

  // Pengelompokan 11 status aktif ke dalam 4 kartu KPI utama.
  // Setiap kartu memakai garis aksen atas (border-t-[3px]) agar selaras dengan identitas warna fase.
  $faseAlur = [
    [
      'nama' => 'Tahap Awal',
      'pendek' => 'Verifikasi',
      'ket' => 'Verifikasi & Registrasi Sampel',
      'ikon' => 'awal',
      'aksen' => 'border-t-surya-500',
      'bar' => 'bg-surya-500',
      'status' => [$S::Diajukan, $S::Diterima],
    ],
    [
      'nama' => 'Pembayaran',
      'pendek' => 'Bayar',
      'ket' => 'Pembayaran Billing SIMPONI',
      'ikon' => 'bayar',
      'aksen' => 'border-t-laut-600',
      'bar' => 'bg-laut-600',
      'status' => [$S::MenungguBilling, $S::MenungguPembayaran, $S::MenungguKonfirmasiBayar],
    ],
    [
      'nama' => 'Pengujian',
      'pendek' => 'Uji',
      'ket' => 'Surat Tugas, Uji Lab, dan Validasi',
      'ikon' => 'uji',
      'aksen' => 'border-t-laut-400',
      'bar' => 'bg-laut-400',
      'status' => [$S::SiapUji, $S::DiLab, $S::MenungguParaf, $S::MenungguPemeriksaan],
    ],
    [
      'nama' => 'Penyelesaian',
      'pendek' => 'Selesai',
      'ket' => 'Paraf Admin Lab & Pengesahan',
      'ikon' => 'selesai',
      'aksen' => 'border-t-lamun-600',
      'bar' => 'bg-lamun-600',
      'status' => [$S::MenungguParafAdmin, $S::MenungguPengesahan],
    ],
  ];

  // Ikon SVG gaya Heroicons/Lucide (standar contoh resmi DaisyUI) khusus untuk 4 kartu KPI.
  $ikonKartu = [
    'awal' => '<path d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
    'bayar' => '<path d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z" />',
    'uji' => '<path d="M9.75 3.104v5.714a2.25 2.25 0 0 1-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 0 1 4.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0 1 12 15a9.065 9.065 0 0 0-6.23-.693L5 14.5m14.8.8 1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0 1 12 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5" />',
    'selesai' => '<path d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />',
  ];

  $totalAktifPapan = 0;
  $maxFase = 1;
  foreach ($faseAlur as &$f) {
    $f['jumlah'] = collect($f['status'])->sum(fn ($st) => (int) ($hitung[$st->value] ?? 0));
    $pertamaAktif = collect($f['status'])->first(fn ($st) => (int) ($hitung[$st->value] ?? 0) > 0);
    $f['target'] = ($pertamaAktif ?? $f['status'][0])->value;
    $totalAktifPapan += $f['jumlah'];
    if ($f['jumlah'] > $maxFase) {
      $maxFase = $f['jumlah'];
    }
  }
  unset($f);

  // Kumpulan status aktif (> 0) untuk rincian ringkas di bawah grafik batang.
  $statusAktif = collect([
    $S::Diajukan,
    $S::Diterima,
    $S::MenungguBilling,
    $S::MenungguPembayaran,
    $S::MenungguKonfirmasiBayar,
    $S::SiapUji,
    $S::DiLab,
    $S::MenungguParaf,
    $S::MenungguPemeriksaan,
    $S::MenungguParafAdmin,
    $S::MenungguPengesahan,
  ])->map(fn ($st) => [
    'status' => $st,
    'jumlah' => (int) ($hitung[$st->value] ?? 0),
  ])->filter(fn ($item) => $item['jumlah'] > 0)->values();

  $antreanAktif = $antrean->filter(fn ($a) => $a['rows']->isNotEmpty())->values();
  $antreanKosong = $antrean->filter(fn ($a) => $a['rows']->isEmpty())->values();
@endphp

{{-- Header Halaman: judul ringkas dan satu tombol aksi utama --}}
<div class="flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-bold tracking-tight text-tinta">Halo, {{ $u->nama }}</h1>
    <p class="mt-1 text-sm text-kabut-600">
      {{ $semua ? 'Kelola dan Verifikasi Permohonan Masuk' : $total.' Permohonan Menunggu Verifikasi Anda' }}
    </p>
  </div>
  {{-- Tombol aksi utama gaya DaisyUI (ikon Heroicons standar dokumentasi DaisyUI, bayangan halus, tanpa underline) --}}
  <a href="{{ route('permohonan.index') }}"
     class="d-btn d-btn-primary hidden min-h-[44px] items-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] transition-all duration-200 hover:bg-laut-700 hover:no-underline hover:shadow-[0_6px_16px_rgba(14,77,100,0.28)] sm:inline-flex">
    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" />
      <rect x="9" y="3" width="6" height="4" rx="1" />
      <path d="M9 12h6M9 16h4" />
    </svg>
    <span>Semua Permohonan</span>
  </a>
</div>

@if ($papan)
  {{-- Baris KPI Atas (4 Kartu Bento): bayangan permanen agar terangkat dari kanvas, aksen garis atas berwarna, dan hover tanpa garis bawah maupun efek melayang --}}
  <section class="mt-6" aria-label="Ringkasan alur permohonan aktif">
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      @foreach ($faseAlur as $f)
        <a href="{{ route('permohonan.index', ['status' => $f['target']]) }}"
           class="d-card group border border-kabut-200 border-t-[3px] {{ $f['aksen'] }} bg-base-100 text-tinta no-underline shadow-[0_4px_14px_rgba(19,35,43,0.08)] transition-colors duration-150 hover:border-laut-300 hover:no-underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-laut-600 motion-reduce:transition-none [&_*]:no-underline">
          <div class="d-card-body justify-between gap-3 p-5">
            <div class="flex items-center justify-between gap-3">
              <span class="text-sm font-semibold text-kabut-600">{{ $f['nama'] }}</span>
              <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-kabut-200 bg-kabut-50 text-laut-700" aria-hidden="true">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">{!! $ikonKartu[$f['ikon']] !!}</svg>
              </span>
            </div>

            <div class="num text-3xl font-bold tracking-tight text-tinta">{{ $f['jumlah'] }}</div>

            <p class="text-xs text-kabut-600">{{ $f['ket'] }}</p>
          </div>
        </a>
      @endforeach
    </div>
  </section>
@endif

{{-- Grid Utama 2 Kolom (8/12 Kiri: Antrean Kerja & Peringatan, 4/12 Kanan: Grafik Fase & LHP Selesai) --}}
<div class="mt-5 grid grid-cols-1 items-start gap-5 lg:grid-cols-12">

  {{-- Kolom Kiri (8/12): Prioritas perbaikan, keterlambatan norma, dan daftar antrean aktif --}}
  <div class="space-y-5 lg:col-span-8">

    @if ($dikembalikan->isNotEmpty())
      <section class="d-card border border-surya-200 bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.08)]" aria-label="Dikembalikan untuk Perbaikan">
        <div class="d-card-body p-0">
          <div class="flex items-center justify-between gap-3 border-b border-surya-100 bg-surya-50/60 px-5 py-4">
            <div class="flex items-center gap-2">
              <x-ikon n="peringatan" class="h-5 w-5 shrink-0 text-surya-700" />
              <h2 class="text-base font-bold text-tinta">Dikembalikan untuk Perbaikan</h2>
            </div>
            <span class="d-badge d-badge-sm shrink-0 border border-surya-200 bg-surya-50 font-semibold text-surya-700">
              {{ $dikembalikan->count() }} revisi
            </span>
          </div>
          <ul class="divide-y divide-kabut-100">
            @foreach ($dikembalikan as $k)
              <li>
                <a href="{{ route('permohonan.show', $k->permohonan_id) }}"
                   class="block px-5 py-4 text-tinta no-underline transition-colors duration-150 hover:bg-kabut-50 hover:no-underline [&_*]:no-underline">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="kode text-sm font-semibold text-laut-700">{{ $k->permohonan->kodeTampil() }}</span>
                    <span class="d-badge d-badge-sm border border-surya-200 bg-surya-50 text-surya-700">{{ $k->label() }}</span>
                    <span class="text-xs text-kabut-600">
                      {{ $k->lab ? 'Lab '.$k->lab->nama : 'Ke validasi hasil' }} &middot; oleh {{ $k->pengirim->nama }}, {{ $k->created_at->locale('id')->diffForHumans() }}
                    </span>
                  </div>
                  <p class="mt-1.5 text-sm text-kabut-600">{{ ilmiah($k->catatan) }}</p>
                </a>
              </li>
            @endforeach
          </ul>
        </div>
      </section>
    @endif

    @if ($lewatNorma->isNotEmpty())
      <section class="d-card border border-karang-200 bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.08)]" aria-label="Sampel Melewati Norma Waktu">
        <div class="d-card-body p-0">
          <div class="flex items-center justify-between gap-3 border-b border-karang-100 bg-karang-50/50 px-5 py-4">
            <div class="flex items-center gap-2">
              <x-ikon n="jam" class="h-5 w-5 shrink-0 text-karang-600" />
              <h2 class="text-base font-bold text-tinta">Sampel Melewati Norma Waktu</h2>
            </div>
            @if(in_array($u->role, [\App\Enums\Role::Superadmin, \App\Enums\Role::Administrasi, \App\Enums\Role::AdminLab], true))
              <a href="{{ route('tim.index') }}" class="d-btn d-btn-ghost d-btn-sm min-h-[44px] shrink-0 text-laut-700 normal-case no-underline hover:bg-karang-100/60 hover:no-underline">Atur Tim Lab</a>
            @endif
          </div>
          {{-- Daftar mobile tanpa tabel agar bebas scrollbar horizontal --}}
          <ul class="divide-y divide-kabut-100 sm:hidden">
            @foreach ($lewatNorma as $t)
              @php [$tTeks] = $t->norma(); @endphp
              <li>
                <a href="{{ route('permohonan.show', $t->permohonan_id) }}" class="block px-5 py-4 text-tinta no-underline hover:bg-kabut-50 hover:no-underline [&_*]:no-underline">
                  <div class="flex items-center justify-between gap-2">
                    <span class="kode text-sm font-bold text-laut-700">{{ $t->permohonan->kodeTampil() }}</span>
                    <span class="d-badge d-badge-sm whitespace-nowrap border border-karang-200 bg-karang-50 font-semibold text-karang-600">{{ $tTeks }}</span>
                  </div>
                  <p class="mt-1 text-sm font-medium text-tinta">{{ $t->permohonan->nama_sampel }}</p>
                  <p class="mt-1 text-xs text-kabut-600">Lab {{ $t->lab->nama }} &middot; {{ $t->operator->pluck('nama')->join(', ') ?: 'Belum ada' }} &middot; Batas {{ tanggal($t->batas_at, false) }}</p>
                </a>
              </li>
            @endforeach
          </ul>
          {{-- Tabel desktop --}}
          <div class="hidden overflow-x-auto sm:block">
            <table class="d-table d-table-sm">
              <thead>
                <tr class="bg-kabut-50 text-xs font-semibold text-kabut-600">
                  <th>Kode Permohonan</th>
                  <th>Sampel</th>
                  <th>Lab</th>
                  <th>Ditangani</th>
                  <th>Batas</th>
                  <th>Keterlambatan</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($lewatNorma as $t)
                  @php [$tTeks] = $t->norma(); @endphp
                  <tr data-href="{{ route('permohonan.show', $t->permohonan_id) }}" class="transition-colors duration-150 hover:bg-kabut-50 [&_*]:no-underline">
                    <td class="whitespace-nowrap">
                      <a href="{{ route('permohonan.show', $t->permohonan_id) }}" class="kode font-semibold text-laut-700 no-underline hover:no-underline">
                        {{ $t->permohonan->kodeTampil() }}
                      </a>
                    </td>
                    <td class="text-sm font-medium text-tinta">{{ $t->permohonan->nama_sampel }}</td>
                    <td class="whitespace-nowrap text-sm text-tinta">Lab {{ $t->lab->nama }}</td>
                    <td class="text-sm text-tinta">{{ $t->operator->pluck('nama')->join(', ') ?: 'Belum ada' }}</td>
                    <td class="num whitespace-nowrap text-xs text-kabut-600">{{ tanggal($t->batas_at, false) }}</td>
                    <td>
                      <span class="d-badge d-badge-sm whitespace-nowrap border border-karang-200 bg-karang-50 font-semibold text-karang-600">{{ $tTeks }}</span>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      </section>
    @endif

    @if ($antreanAktif->isNotEmpty())
      @foreach ($antreanAktif as $a)
        {{-- Kartu Tabel Antrean (gaya Nexus Ecommerce: tanpa badge menunggu, responsif mobile tanpa scroll horizontal, tanpa efek melayang) --}}
        <section class="d-card border border-kabut-200 bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.08)]" aria-label="{{ $a['judul'] }}">
          <div class="d-card-body p-0">
            <div class="border-b border-kabut-200 px-5 py-4">
              <h2 class="text-base font-bold text-tinta">{{ $a['judul'] }}</h2>
              <p class="mt-0.5 text-xs text-kabut-600">{{ $a['ket'] }}</p>
            </div>

            {{-- Tampilan Mobile (< 640px): kartu vertikal bersih bebas horizontal scroll --}}
            <ul class="divide-y divide-kabut-100 sm:hidden">
              @foreach ($a['rows'] as $r)
                <li class="space-y-3 px-5 py-4">
                  <div class="flex items-start justify-between gap-2">
                    <span class="kode text-sm font-bold text-laut-700">
                      {{ $r->kodeTampil() }}
                    </span>
                    <span class="d-badge d-badge-sm whitespace-nowrap border border-lamun-200 bg-lamun-50 font-medium text-lamun-700">
                      {{ $r->jenis_bayar->label() }}
                    </span>
                  </div>

                  <dl class="space-y-1.5 text-xs">
                    <div class="flex items-baseline justify-between gap-4">
                      <dt class="text-kabut-600">Sampel</dt>
                      <dd class="text-right font-medium text-tinta">{{ $r->nama_sampel }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4">
                      <dt class="text-kabut-600">Pemohon</dt>
                      <dd class="text-right text-tinta">{{ $u->isStaff() ? $r->namaPelanggan() : '–' }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4">
                      <dt class="text-kabut-600">Diajukan Pada</dt>
                      <dd class="text-right text-kabut-600">{{ $r->created_at->format('d/m/Y') }}</dd>
                    </div>
                  </dl>

                  @if ($a['status'] === $S::MenungguBilling && $r->lhpTerbit())
                    <span class="d-badge d-badge-sm whitespace-nowrap border border-laut-200 bg-laut-50 text-laut-700">Pelunasan Setelah LHP</span>
                  @endif

                  <a href="{{ route('permohonan.show', $r) }}"
                     class="d-btn d-btn-outline d-btn-sm min-h-[44px] w-full gap-1.5 border-kabut-300 text-tinta normal-case no-underline hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
                    <x-ikon n="mata" class="h-4 w-4" />
                    Periksa
                  </a>
                </li>
              @endforeach
            </ul>

            {{-- Tampilan Desktop (>= 640px): tabel Nexus ringkas --}}
            <div class="hidden overflow-x-auto sm:block">
              <table class="d-table d-table-sm">
                <thead>
                  <tr class="bg-kabut-50 text-xs font-semibold text-kabut-600">
                    <th>Kode Permohonan</th>
                    <th>Sampel</th>
                    <th>Pemohon</th>
                    <th>Jenis Layanan</th>
                    <th>Diajukan Pada</th>
                    <th class="text-center">Detail</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($a['rows'] as $r)
                    <tr class="transition-colors duration-150 hover:bg-kabut-50">
                      <td class="whitespace-nowrap">
                        <span class="kode font-bold text-laut-700">
                          {{ $r->kodeTampil() }}
                        </span>
                      </td>
                      <td class="text-sm font-medium text-tinta">
                        <span>{{ $r->nama_sampel }}</span>
                        @if ($a['status'] === $S::MenungguBilling && $r->lhpTerbit())
                          <span class="d-badge d-badge-sm mt-1 block w-fit whitespace-nowrap border border-laut-200 bg-laut-50 text-laut-700">Pelunasan setelah LHP</span>
                        @endif
                      </td>
                      <td class="whitespace-nowrap text-sm text-tinta">{{ $u->isStaff() ? $r->namaPelanggan() : '–' }}</td>
                      <td>
                        <span class="d-badge d-badge-sm whitespace-nowrap border border-lamun-200 bg-lamun-50 font-medium text-lamun-700">
                          {{ $r->jenis_bayar->label() }}
                        </span>
                      </td>
                      <td class="whitespace-nowrap text-xs text-kabut-600" title="{{ tanggal($r->updated_at) }}">
                        {{ $r->created_at->format('d/m/Y') }}
                      </td>
                      <td class="text-center">
                        <a href="{{ route('permohonan.show', $r) }}"
                           aria-label="Periksa Permohonan {{ $r->kodeTampil() }}"
                           title="Periksa Permohonan"
                           class="d-btn d-btn-ghost d-btn-sm min-h-[44px] w-11 px-0 text-kabut-600 no-underline transition-colors duration-150 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
                          <x-ikon n="mata" class="h-4 w-4" />
                        </a>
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
      <section class="d-card border border-kabut-200 bg-base-100 px-6 py-10 text-center shadow-[0_4px_14px_rgba(19,35,43,0.06)]">
        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-lamun-50 text-lamun-700" aria-hidden="true">
          <x-ikon n="cek" class="h-6 w-6" />
        </div>
        <h2 class="mt-3 text-base font-bold text-tinta">Belum ada permohonan yang menunggu tindakan</h2>
        <p class="mx-auto mt-1.5 max-w-[46ch] text-sm text-kabut-600">
          Antrean baru akan muncul otomatis di sini saat ada permohonan masuk ke tahap Anda.
        </p>
      </section>
    @endif
  </div>

  {{-- Kolom Kanan (4/12): Grafik batang 4 fase real-time, LHP selesai, dan tahap kosong lipat --}}
  <aside class="space-y-5 lg:col-span-4" aria-label="Ringkasan fase dan hasil selesai">

    @if ($papan)
      <section class="d-card border border-kabut-200 bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.06)]" aria-label="Proporsi fase permohonan">
        <div class="d-card-body p-5">
          <div class="flex items-start justify-between gap-2">
            <div>
              <h2 class="text-base font-bold text-tinta">Ringkasan Permohonan</h2>
              <p class="text-xs text-kabut-600">Total <span class="num font-semibold text-tinta">{{ $totalAktifPapan }}</span> permohonan aktif</p>
            </div>
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-kabut-200 bg-kabut-50 text-laut-700" aria-hidden="true">
              <x-ikon n="grafik" class="h-4 w-4" />
            </span>
          </div>

          {{-- Grafik batang vertikal 4 fase menggunakan CSS murni dari data live $faseAlur --}}
          <div class="mt-5 grid grid-cols-4 items-end gap-1 border-b border-kabut-100 pb-4">
            @foreach ($faseAlur as $f)
              @php $tinggiPct = $f['jumlah'] > 0 ? max(16, (int) round(($f['jumlah'] / $maxFase) * 100)) : 6; @endphp
              <a href="{{ route('permohonan.index', ['status' => $f['target']]) }}"
                 class="group flex min-w-0 flex-col items-center gap-2 text-center no-underline hover:no-underline">
                <span class="num text-xs font-bold {{ $f['jumlah'] > 0 ? 'text-tinta' : 'text-kabut-600' }}">{{ $f['jumlah'] }}</span>
                <div class="flex h-24 w-full max-w-[36px] items-end rounded-lg bg-kabut-100 p-1">
                  <div class="w-full rounded-md transition-all duration-200 motion-reduce:transition-none {{ $f['jumlah'] > 0 ? $f['bar'] : 'bg-kabut-300' }}"
                       data-tinggi="{{ $tinggiPct }}"></div>
                </div>
                <span class="max-w-full text-[10px] font-medium leading-tight tracking-tight text-kabut-600 group-hover:text-laut-700 xl:text-xs">{{ $f['pendek'] }}</span>
              </a>
            @endforeach
          </div>

          {{-- Rincian hanya untuk status yang sedang memiliki antrean (> 0) agar tidak penuh angka nol --}}
          @if ($statusAktif->isNotEmpty())
            <ul class="mt-3 space-y-1.5">
              @foreach ($statusAktif as $item)
                <li>
                  <a href="{{ route('permohonan.index', ['status' => $item['status']->value]) }}"
                     class="flex items-center justify-between rounded-lg px-2.5 py-1.5 text-xs text-tinta no-underline transition-colors hover:bg-kabut-50 hover:no-underline">
                    <span class="font-medium">{{ $item['status']->label() }}</span>
                    <span class="num font-bold text-laut-700">{{ $item['jumlah'] }}</span>
                  </a>
                </li>
              @endforeach
            </ul>
          @else
            <p class="mt-3 text-xs text-kabut-600">Tidak ada permohonan yang sedang mengantre di 11 status aktif.</p>
          @endif
        </div>
      </section>
    @endif

    @if ($lhpSelesai->isNotEmpty())
      <section class="d-card border border-kabut-200 bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.08)]" aria-label="LHP Selesai Terbaru">
        <div class="d-card-body p-0">
          <div class="border-b border-kabut-200 px-5 py-4">
            <h2 class="text-base font-bold text-tinta">LHP Selesai Terbaru</h2>
            <p class="mt-0.5 text-xs text-kabut-600">Cetak dan serahkan di kantor</p>
          </div>
          <ul class="divide-y divide-kabut-100">
            @foreach ($lhpSelesai as $r)
              <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 transition-colors duration-150 hover:bg-kabut-50 [&_*]:no-underline">
                <div class="min-w-0 flex-1">
                  <a href="{{ route('permohonan.show', $r) }}" class="kode text-sm font-semibold text-laut-700 no-underline hover:no-underline">
                    {{ $r->kodeTampil() }}
                  </a>
                  <p class="mt-0.5 truncate text-xs text-kabut-600">
                    {{ $r->namaPelanggan() }} &middot; LHP <span class="num">{{ $r->lhu?->nomor }}</span>
                  </p>
                </div>
                <a href="{{ route('permohonan.lhu', $r) }}" target="_blank" rel="noopener"
                   class="d-btn d-btn-outline d-btn-sm min-h-[44px] shrink-0 border-kabut-300 text-tinta normal-case no-underline hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
                  <x-ikon n="cetak" class="h-4 w-4" />
                  Cetak LHP
                </a>
              </li>
            @endforeach
          </ul>
        </div>
      </section>
    @endif

    @if ($antreanKosong->isNotEmpty())
      {{-- Tahap dengan 0 antrean dilipat agar panel kanan tetap ringkas dan seimbang --}}
      <details class="d-collapse d-collapse-arrow border border-kabut-200 bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.08)]">
        <summary class="d-collapse-title min-h-[44px] px-5 py-3.5 text-sm font-semibold text-tinta">
          Tahapan Tanpa Antrean ({{ $antreanKosong->count() }})
        </summary>
        <div class="d-collapse-content px-5 pb-4">
          <dl class="divide-y divide-kabut-100 border-t border-kabut-100">
            @foreach ($antreanKosong as $a)
              <div class="flex items-center justify-between gap-3 py-2">
                <dt class="text-xs font-medium text-kabut-600">{{ $a['judul'] }}</dt>
                <dd class="num text-xs font-semibold text-tinta">0</dd>
              </div>
            @endforeach
          </dl>
        </div>
      </details>
    @endif

  </aside>
</div>

{{-- Tombol CTA khusus layar kecil agar mudah dijangkau ibu jari --}}
<div class="mt-6 sm:hidden">
  <a href="{{ route('permohonan.index') }}"
     class="d-btn d-btn-primary min-h-[44px] w-full items-center justify-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] transition-all duration-200 hover:bg-laut-700 hover:no-underline hover:shadow-[0_6px_16px_rgba(14,77,100,0.28)]">
    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" />
      <rect x="9" y="3" width="6" height="4" rx="1" />
      <path d="M9 12h6M9 16h4" />
    </svg>
    <span>Semua Permohonan</span>
  </a>
</div>
@endsection
