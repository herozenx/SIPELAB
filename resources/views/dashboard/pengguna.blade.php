@extends('layouts.app')
@section('title', 'Beranda')
@section('content')
@php
  /**
   * Beranda Pengguna Jasa (tata letak Bento 2 kolom, selaras dengan beranda Administrator).
   * - Baris atas: 4 kartu KPI status pengajuan.
   * - Kolom kiri (8/12): daftar 5 permohonan terbaru.
   * - Kolom kanan (4/12): grafik proporsi status real-time (dari $counts) dan ringkasan alur pengajuan.
   */
  $totalPengajuan = (int) ($counts['total'] ?? 0);
  $jmlPending = (int) ($counts['pending'] ?? 0);
  $jmlDiproses = (int) ($counts['diproses'] ?? 0);
  $jmlSelesai = (int) ($counts['selesai'] ?? 0);
  $maxBatang = max(1, $jmlPending, $jmlDiproses, $jmlSelesai);

  $kartuStat = [
    [
      'nama' => 'Total Pengajuan',
      'jumlah' => $totalPengajuan,
      'ket' => 'Seluruh permohonan Anda',
      'aksen' => 'border-t-laut-600',
      'ikon' => '<path d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />',
    ],
    [
      'nama' => 'Menunggu Tindakan',
      'jumlah' => $jmlPending,
      'ket' => 'Verifikasi & pembayaran',
      'aksen' => 'border-t-surya-500',
      'ikon' => '<path d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
    ],
    [
      'nama' => 'Sedang Diproses',
      'jumlah' => $jmlDiproses,
      'ket' => 'Pengujian & validasi lab',
      'aksen' => 'border-t-laut-400',
      'ikon' => '<path d="M9.75 3.104v5.714a2.25 2.25 0 0 1-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 0 1 4.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0 1 12 15a9.065 9.065 0 0 0-6.23-.693L5 14.5" />',
    ],
    [
      'nama' => 'Selesai',
      'jumlah' => $jmlSelesai,
      'ket' => 'LHP terbit & disahkan',
      'aksen' => 'border-t-lamun-600',
      'ikon' => '<path d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
    ],
  ];

  // Data batang vertikal real-time dari hitungan status pengguna.
  $batangStatus = [
    ['label' => 'Tindakan', 'jumlah' => $jmlPending, 'warna' => 'bg-surya-500'],
    ['label' => 'Diproses', 'jumlah' => $jmlDiproses, 'warna' => 'bg-laut-500'],
    ['label' => 'Selesai', 'jumlah' => $jmlSelesai, 'warna' => 'bg-lamun-600'],
  ];
@endphp

{{-- Header Halaman --}}
<div class="flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-bold tracking-tight text-tinta">Halo, {{ $u->nama }}</h1>
    @if ($u->instansi)
      <p class="mt-1 text-sm text-kabut-600">{{ $u->instansi }}</p>
    @endif
  </div>
  <a href="{{ route('permohonan.create') }}"
     class="d-btn d-btn-primary hidden min-h-[44px] shrink-0 items-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] transition-colors duration-150 hover:bg-laut-700 hover:no-underline sm:inline-flex">
    <x-ikon n="tambah" class="h-4 w-4" />
    <span>Ajukan Uji Baru</span>
  </a>
</div>

{{-- Pengingat Mendesak: Tagihan Menunggu Pembayaran SIMPONI --}}
@foreach ($perluTindakan as $p)
  <a href="{{ route('permohonan.show', $p) }}"
     class="d-card mt-6 border border-laut-600 bg-laut-700 text-white no-underline shadow-[0_6px_18px_rgba(11,61,80,0.22)] transition-colors duration-150 hover:bg-laut-800 hover:no-underline [&_*]:no-underline">
    <div class="d-card-body flex-row flex-wrap items-center justify-between gap-4 p-5">
      <div class="flex min-w-0 items-start gap-3">
        <span class="mt-0.5 grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-white/15 bg-white/10 text-white" aria-hidden="true">
          <x-ikon n="peringatan" class="h-5 w-5" />
        </span>
        <div class="min-w-0">
          <p class="text-base font-bold leading-snug text-white">
            {{ $p->lhpTerbit() ? 'LHP '.$p->kodeTampil().' sudah disahkan, bayar tagihan lalu ambil LHP di kantor Balai' : 'Bayar tagihan '.$p->kodeTampil() }}
          </p>
          <p class="mt-1 text-sm leading-relaxed text-laut-100">
            <span class="num font-semibold text-white">{{ rupiah($p->tagihan) }}</span> lewat SIMPONI &middot;
            kode billing <span class="num font-semibold text-white">{{ $p->kode_billing }}</span>,
            lalu unggah bukti bayar.
          </p>
        </div>
      </div>
      <span class="d-btn d-btn-sm min-h-[44px] shrink-0 border-0 bg-white px-4 text-xs font-bold text-laut-700 normal-case shadow-sm hover:bg-laut-50">
        Lihat Billing
      </span>
    </div>
  </a>
@endforeach

{{-- Baris 4 Kartu KPI (2 kolom di mobile, 4 kolom di desktop) --}}
<section class="mt-6" aria-label="Ringkasan status permohonan Anda">
  <div class="grid grid-cols-2 gap-3.5 sm:gap-4 xl:grid-cols-4">
    @foreach ($kartuStat as $k)
      <div class="d-card border border-kabut-200 border-t-[3px] {{ $k['aksen'] }} bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.08)]">
        <div class="d-card-body justify-between gap-2.5 p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2">
            <span class="truncate text-xs font-semibold text-kabut-600 sm:text-sm">{{ $k['nama'] }}</span>
            <span class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-kabut-200 bg-kabut-50 text-laut-700 sm:flex" aria-hidden="true">
              <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">{!! $k['ikon'] !!}</svg>
            </span>
          </div>
          <div class="num text-2xl font-bold tracking-tight text-tinta sm:text-3xl">{{ $k['jumlah'] }}</div>
          <p class="truncate text-xs text-kabut-600">{{ $k['ket'] }}</p>
        </div>
      </div>
    @endforeach
  </div>
</section>

{{-- Grid Utama 2 Kolom (8/12 Kiri: Permohonan Terbaru, 4/12 Kanan: Grafik Status & Alur) --}}
<div class="mt-5 grid grid-cols-1 items-start gap-5 lg:grid-cols-12">

  {{-- Latest submissions table --}}
  <section class="d-card border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)] lg:col-span-8" aria-label="Permohonan terbaru">
    <div class="d-card-body p-0">
      <div class="flex items-center justify-between gap-3 border-b border-kabut-300 bg-white px-5 py-4">
        <div>
          <h2 class="text-base font-bold text-tinta">Permohonan Terbaru</h2>
          @if ($rows->isNotEmpty())
            <p class="mt-0.5 text-xs text-kabut-600">{{ $rows->count() }} pengajuan terakhir Anda</p>
          @else
            <p class="mt-0.5 text-xs text-kabut-600">Daftar 5 Riwayat Pengujian Terbaru</p>
          @endif
        </div>
        @if ($rows->isNotEmpty())
          <a href="{{ route('permohonan.index') }}"
             class="inline-flex min-h-[40px] shrink-0 items-center rounded-lg px-3 text-xs font-semibold text-laut-700 no-underline transition-colors duration-150 hover:bg-laut-50 hover:no-underline">
            Semua Permohonan
          </a>
        @endif
      </div>

      @if ($rows->isEmpty())
        <div class="px-6 py-12 text-center sm:py-14">
          <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-full border border-kabut-200 bg-kabut-50 text-laut-700" aria-hidden="true">
            <x-ikon n="berkas" class="h-5 w-5" />
          </div>
          <h3 class="mt-3 text-base font-bold text-tinta">Belum ada permohonan</h3>
          <p class="mx-auto mt-1.5 max-w-[42ch] text-sm text-kabut-600">
            Mulai ajukan permohonan, tunggu verifikasi, bayar billing SIMPONI, serahkan sampel, dan tunggu LHP Selesai
          </p>
        </div>
      @else
        {{-- Tampilan Layar Kecil (< 640px): kartu vertikal tanpa scrollbar horizontal --}}
        <ul class="divide-y divide-kabut-200 sm:hidden">
          @foreach ($rows as $r)
            <li class="space-y-3 px-5 py-4">
              <div class="flex items-start justify-between gap-2">
                <span class="kode text-sm font-bold text-laut-700">{{ $r->kodeTampil() }}</span>
                <span class="d-badge d-badge-sm whitespace-nowrap border border-lamun-200 bg-lamun-50 font-medium text-lamun-700">
                  {{ $r->jenis_bayar->label() }}
                </span>
              </div>

              <dl class="space-y-1.5 text-xs">
                <div class="flex items-baseline justify-between gap-4">
                  <dt class="shrink-0 text-kabut-600">Sampel</dt>
                  <dd class="min-w-0 break-words text-right font-medium text-tinta">{{ $r->nama_sampel }} ({{ $r->jumlah_sampel }})</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                  <dt class="shrink-0 text-kabut-600">Total</dt>
                  <dd class="num text-right font-semibold text-tinta">{{ $r->tagihan > 0 ? rupiah($r->tagihan) : 'Rp 0' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4">
                  <dt class="shrink-0 text-kabut-600">Status</dt>
                  <dd class="min-w-0"><x-status :p="$r" :solid="true" /></dd>
                </div>
                <div class="flex items-baseline justify-between gap-4">
                  <dt class="shrink-0 text-kabut-600">Diperbarui</dt>
                  <dd class="num text-right text-kabut-600">{{ $r->updated_at?->format('d/m/Y') }}</dd>
                </div>
              </dl>

              <a href="{{ route('permohonan.show', $r) }}"
                 class="d-btn d-btn-outline d-btn-sm min-h-[44px] w-full gap-1.5 border-kabut-300 text-tinta normal-case no-underline hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
                <x-ikon n="mata" class="h-4 w-4" />
                Periksa
              </a>
            </li>
          @endforeach
        </ul>

        {{-- Tampilan Desktop (>= 640px): tabel dengan tautan detail hanya pada ikon mata --}}
        <div class="hidden overflow-x-auto sm:block">
          <table class="d-table d-table-sm">
            <thead>
              <tr class="border-b border-kabut-300 bg-kabut-100 text-xs font-semibold text-tinta">
                <th>Kode Permohonan</th>
                <th>Sampel</th>
                <th>Total</th>
                <th>Jenis Layanan</th>
                <th>Status</th>
                <th>Diperbarui</th>
                <th class="text-center">Detail</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-kabut-200">
              @foreach ($rows as $r)
                <tr class="bg-white transition-colors duration-150 hover:bg-kabut-50">
                  <td class="whitespace-nowrap">
                    <span class="kode font-bold text-laut-700">{{ $r->kodeTampil() }}</span>
                  </td>
                  <td class="min-w-[170px]">
                    <span class="text-sm font-medium text-tinta">{{ $r->nama_sampel }}</span>
                    <span class="block text-xs text-kabut-600">{{ $r->jenis_komoditas }}, {{ $r->jumlah_sampel }} sampel</span>
                  </td>
                  <td class="num whitespace-nowrap text-sm font-semibold text-tinta">
                    {{ $r->tagihan > 0 ? rupiah($r->tagihan) : 'Rp 0' }}
                  </td>
                  <td>
                    <span class="d-badge d-badge-sm whitespace-nowrap border border-lamun-200 bg-lamun-50 font-medium text-lamun-700">
                      {{ $r->jenis_bayar->label() }}
                    </span>
                  </td>
                  <td><x-status :p="$r" :solid="true" /></td>
                  <td class="num whitespace-nowrap text-xs text-kabut-600" title="{{ tanggal($r->updated_at) }}">
                    {{ $r->updated_at?->format('d/m/Y') }}
                  </td>
                  <td class="text-center">
                    <a href="{{ route('permohonan.show', $r) }}"
                       aria-label="Periksa permohonan {{ $r->kodeTampil() }}"
                       title="Periksa permohonan"
                       class="d-btn d-btn-ghost d-btn-sm min-h-[44px] w-11 px-0 text-kabut-600 no-underline transition-colors duration-150 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
                      <x-ikon n="mata" class="h-4 w-4" />
                    </a>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </section>

  {{-- Kolom Kanan (4/12): Proporsi status real-time dan alur singkat layanan --}}
  <aside class="space-y-5 lg:col-span-4" aria-label="Ringkasan dan alur layanan">

    {{-- Kartu Grafik Batang Vertikal 3 Status --}}
    <section class="d-card border border-kabut-200 bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.08)]" aria-label="Proporsi status permohonan">
      <div class="d-card-body p-5">
        <div class="flex items-start justify-between gap-2">
          <div>
            <h2 class="text-base font-bold text-tinta">Proporsi Status</h2>
            <p class="text-xs text-kabut-600">Total <span class="num font-semibold text-tinta">{{ $totalPengajuan }}</span> pengajuan</p>
          </div>
          <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-kabut-200 bg-kabut-50 text-laut-700" aria-hidden="true">
            <x-ikon n="grafik" class="h-4 w-4" />
          </span>
        </div>

        <div class="mt-5 grid grid-cols-3 items-end gap-4">
          @foreach ($batangStatus as $b)
            @php $tinggiPct = $b['jumlah'] > 0 ? max(16, (int) round(($b['jumlah'] / $maxBatang) * 100)) : 6; @endphp
            <div class="flex flex-col items-center gap-2 text-center">
              <span class="num text-xs font-bold {{ $b['jumlah'] > 0 ? 'text-tinta' : 'text-kabut-600' }}">{{ $b['jumlah'] }}</span>
              <div class="flex h-24 w-full max-w-[40px] items-end rounded-lg bg-kabut-100 p-1">
                <div class="w-full rounded-md {{ $b['jumlah'] > 0 ? $b['warna'] : 'bg-kabut-300' }}" style="height: {{ $tinggiPct }}%"></div>
              </div>
              <span class="text-xs font-medium text-kabut-600">{{ $b['label'] }}</span>
            </div>
          @endforeach
        </div>
      </div>
    </section>

    {{-- 5-step submission workflow card --}}
    <section class="d-card border border-kabut-200 bg-base-100 shadow-[0_4px_14px_rgba(19,35,43,0.08)]" aria-label="Alur pengajuan LHP">
      <div class="d-card-body p-5">
        <div class="flex items-center justify-between gap-2">
          <h2 class="text-base font-bold text-tinta">Alur Pengajuan</h2>
          <a href="{{ route('panduan') }}"
             class="d-btn d-btn-outline d-btn-sm min-h-[36px] rounded-lg border-kabut-300 bg-white px-3 text-xs font-semibold text-laut-700 normal-case no-underline shadow-sm transition-colors duration-150 hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
            Panduan
          </a>
        </div>

        <ol class="mt-4 space-y-3 border-t border-kabut-100 pt-4 text-xs text-tinta">
          <li class="flex items-center gap-3">
            <span class="num flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-laut-50 font-bold text-laut-700">1</span>
            <span class="font-medium">Ajukan online</span>
          </li>
          <li class="flex items-center gap-3">
            <span class="num flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-laut-50 font-bold text-laut-700">2</span>
            <span class="font-medium">Bayar lewat SIMPONI</span>
          </li>
          <li class="flex items-center gap-3">
            <span class="num flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-laut-50 font-bold text-laut-700">3</span>
            <span class="font-medium">Serahkan sampel ke loket</span>
          </li>
          <li class="flex items-center gap-3">
            <span class="num flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-laut-50 font-bold text-laut-700">4</span>
            <span class="font-medium">Sampel diproses di lab</span>
          </li>
          <li class="flex items-center gap-3">
            <span class="num flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-laut-50 font-bold text-laut-700">5</span>
            <span class="font-medium">Ambil LHP selesai</span>
          </li>
        </ol>
      </div>
    </section>

  </aside>
</div>

{{-- Tombol CTA khusus layar kecil agar mudah dijangkau ibu jari --}}
<div class="mt-5 sm:hidden">
  <a href="{{ route('permohonan.create') }}"
     class="d-btn d-btn-primary min-h-[44px] w-full items-center justify-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] hover:bg-laut-700 hover:no-underline">
    <x-ikon n="tambah" class="h-4 w-4" />
    <span>Ajukan Uji Baru</span>
  </a>
</div>
@endsection
