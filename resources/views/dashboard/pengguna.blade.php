@extends('layouts.app')
@section('title', 'Beranda')
@section('content')
@php
  /**
   * Beranda khusus peran Pengguna Jasa.
   * Menampilkan pengingat tagihan mendesak (jika ada), 4 kartu ringkasan status pengajuan,
   * serta daftar 5 permohonan terbaru dengan gaya tabel dan kartu yang seragam dengan beranda staf.
   */
  $kartuStat = [
    [
      'nama' => 'Total Pengajuan',
      'jumlah' => $counts['total'] ?? 0,
      'ket' => 'Seluruh permohonan Anda',
      'aksen' => 'border-t-laut-600',
      'ikon' => '<path d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />',
    ],
    [
      'nama' => 'Menunggu Tindakan',
      'jumlah' => $counts['pending'] ?? 0,
      'ket' => 'Verifikasi & pembayaran',
      'aksen' => 'border-t-surya-500',
      'ikon' => '<path d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
    ],
    [
      'nama' => 'Sedang Diproses',
      'jumlah' => $counts['diproses'] ?? 0,
      'ket' => 'Pengujian & validasi lab',
      'aksen' => 'border-t-laut-400',
      'ikon' => '<path d="M9.75 3.104v5.714a2.25 2.25 0 0 1-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 0 1 4.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0 1 12 15a9.065 9.065 0 0 0-6.23-.693L5 14.5" />',
    ],
    [
      'nama' => 'Selesai',
      'jumlah' => $counts['selesai'] ?? 0,
      'ket' => 'LHP terbit & disahkan',
      'aksen' => 'border-t-lamun-600',
      'ikon' => '<path d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />',
    ],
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
     class="d-btn d-btn-primary hidden min-h-[44px] shrink-0 items-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] transition-all duration-200 hover:bg-laut-700 hover:no-underline hover:shadow-[0_6px_16px_rgba(14,77,100,0.28)] sm:inline-flex">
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

{{-- Baris 4 Kartu Statistik (2 kolom di mobile agar ringkas, 4 kolom di desktop) --}}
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

{{-- Kartu Tabel 5 Permohonan Terbaru --}}
<section class="d-card mt-6 border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]" aria-label="Permohonan terbaru">
  <div class="d-card-body p-0">
    <div class="border-b border-kabut-300 bg-white px-5 py-4">
      <h2 class="text-base font-bold text-tinta">Permohonan Terbaru</h2>
      <p class="mt-0.5 text-xs text-kabut-600">Menampilkan 5 aktivitas pengujian terkini Anda.</p>
    </div>

    @if ($rows->isEmpty())
      <div class="px-6 py-12 text-center sm:py-16">
        <h3 class="text-base font-bold text-tinta">Belum ada permohonan</h3>
        <p class="mx-auto mt-2 max-w-[46ch] text-sm text-kabut-600">
          Ajukan permohonan uji, lalu bawa sampel ke loket Balai. Status sampel Anda akan tampil di sini dan diperbarui otomatis.
        </p>
        <div class="mt-5 flex flex-wrap justify-center gap-3">
          <a href="{{ route('permohonan.create') }}"
             class="d-btn d-btn-primary min-h-[44px] border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline hover:bg-laut-700 hover:no-underline">
            Mulai Pengajuan
          </a>
          <a href="{{ route('panduan') }}"
             class="d-btn d-btn-outline min-h-[44px] border-kabut-300 px-4 text-sm font-semibold text-tinta normal-case no-underline hover:border-laut-600 hover:bg-laut-50 hover:text-laut-700 hover:no-underline">
            Lihat Panduan
          </a>
        </div>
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

      {{-- Tampilan Desktop (>= 640px): tabel seragam dengan tautan hanya pada ikon detail --}}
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
                <td class="min-w-[180px]">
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

      {{-- Footer CTA menuju daftar lengkap --}}
      <div class="border-t border-kabut-200 bg-white px-5 py-3 text-right">
        <a href="{{ route('permohonan.index') }}"
           class="inline-flex min-h-[40px] items-center rounded-lg px-3 text-xs font-semibold text-laut-700 no-underline transition-colors duration-150 hover:bg-laut-50 hover:no-underline">
          Lihat Selengkapnya
        </a>
      </div>
    @endif
  </div>
</section>

{{-- Tombol CTA khusus layar kecil agar mudah dijangkau ibu jari --}}
<div class="mt-5 sm:hidden">
  <a href="{{ route('permohonan.create') }}"
     class="d-btn d-btn-primary min-h-[44px] w-full items-center justify-center gap-2 rounded-lg border-0 bg-laut-600 px-4 text-sm font-semibold text-white normal-case no-underline shadow-[0_4px_12px_rgba(14,77,100,0.20)] hover:bg-laut-700 hover:no-underline">
    <x-ikon n="tambah" class="h-4 w-4" />
    <span>Ajukan Uji Baru</span>
  </a>
</div>
@endsection
